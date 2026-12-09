<?php

namespace Tests\Feature;

use App\Mail\DemurrageAlertMail;
use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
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

    public function test_openwaters_free_ais_detects_vessel_flag_position_and_eta_on_bc20_and_bc30(): void
    {
        Config::set('services.radar.ais_provider', 'openwaters');
        Config::set('services.radar.ais_api_key', '');

        Http::fake([
            'ais.openwaters.io/v1/vessels*' => Http::response([
                'type' => 'FeatureCollection',
                'attribution' => [
                    'aishub' => 'Open Waters AIS (https://openwaters.io/ais/). AISHub (https://www.aishub.net)',
                ],
                'features' => [
                    [
                        'type' => 'Feature',
                        'id' => 416036000,
                        'geometry' => [
                            'type' => 'Point',
                            'coordinates' => [106.9196, -6.0914],
                        ],
                        'properties' => [
                            'mmsi' => 416036000,
                            'imo' => 9784128,
                            'name' => 'EVER BEFIT',
                            'callsign' => 'BKLN',
                            'flag' => 'TW',
                            'destination' => 'ID TPP > MY TPP',
                            'eta' => '12-09 10:00',
                            'nav_status' => 5,
                            'sog' => 0,
                            'cog' => 112.9,
                            'kind' => 'vessel',
                            'type' => 74,
                            'seen' => '2026-12-06T12:08:44Z',
                        ],
                    ],
                ],
            ], 200),
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '-6.1038', 'lon' => '106.8825', 'address' => ['city' => 'Jakarta', 'country' => 'Indonesia']],
            ], 200),
            'www.marineregions.org/*' => Http::response([
                ['placeType' => 'Sea', 'preferredGazetteerName' => 'Java Sea'],
            ], 200),
        ]);

        // 1. ITU MMSI MID fallback flag check
        $radar = app(LiveRadarTrackingService::class);
        $this->assertSame('TW', $radar->resolveFlagFromMmsi('416036000')['iso'] ?? null);
        $this->assertSame('ID', $radar->resolveFlagFromMmsi('525019201')['iso'] ?? null);
        $this->assertSame('SG', $radar->resolveFlagFromMmsi('563012345')['iso'] ?? null);

        // 2. Unauthenticated rejected & user without document permission gets 403
        $this->postJson(route('bc20.detect-carrier'), [
            'nama_sarana_pengangkut' => 'EVER BEFIT',
        ])->assertStatus(401);

        $noDocUser = $this->makeRoleUser('R-NO-DOC', ['dashboard.view'], ['email' => 'nodoc@m4.test']);
        $this->actingAs($noDocUser)->postJson(route('bc20.detect-carrier'), [
            'nama_sarana_pengangkut' => 'EVER BEFIT',
        ])->assertStatus(403);

        // 3. Authorized Document Editor calls POST /bc-20/detect-carrier -> returns TW flag + real coordinates + ETA
        $docEditor = $this->makeRoleUser('R-DOC-EDIT', ['document.view', 'document.edit'], ['email' => 'docedit@m4.test']);

        $client = $this->makeClient();
        $shipment = Shipment::create([
            'project_no' => 'SHP-OW-2026',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-EVER-BEFIT',
            'nama_kapal' => 'EVER BEFIT',
            'voyage_no' => '1219-083A',
            'pelabuhan_muat' => 'CNNSA',
            'pelabuhan_bongkar' => 'IDTPP',
            'status_tahap' => 'DRAFT_REVIEW',
        ]);

        $resp20 = $this->actingAs($docEditor)->postJson(route('bc20.detect-carrier'), [
            'cara_angkut' => '1',
            'nama_sarana_pengangkut' => 'EVER BEFIT',
            'nomor_voyage' => '1219-083A',
            'pelabuhan_muat' => 'CNNSA',
            'pelabuhan_bongkar' => 'IDTPP',
            'shipment_id' => $shipment->id,
        ]);

        $resp20->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('flag', 'TW')
            ->assertJsonPath('flag_name', 'Taiwan')
            ->assertJsonPath('data.is_estimated', false)
            ->assertJsonPath('data.imo', '9784128')
            ->assertJsonPath('data.mmsi', '416036000')
            ->assertJsonPath('data.callsign', 'BKLN')
            ->assertJsonPath('data.is_arrived', true)
            ->assertJsonPath('data.eta_date_ymd', '2026-12-09');

        $this->assertStringContainsString('Open Waters AIS', (string) $resp20->json('data.source'));
        $this->assertDatabaseHas('ceisa_references', [
            'category' => 'negara',
            'code' => 'TW',
        ]);
        $this->assertNotNull($shipment->fresh()->eta_date);

        // 4. BC 3.0 detect-carrier shares the same endpoint logic
        $resp30 = $this->actingAs($docEditor)->postJson(route('bc30.detect-carrier'), [
            'cara_angkut' => '1',
            'nama_sarana_pengangkut' => 'EVER BEFIT',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'MYTPP',
        ]);

        $resp30->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('flag', 'TW');
    }

    public function test_openwaters_sync_eta_repeat_calls_with_database_cache_never_throw_incomplete_class_error(): void
    {
        Config::set('cache.default', 'database');
        Cache::setDefaultDriver('database');
        Config::set('services.radar.ais_provider', 'openwaters');
        Config::set('services.radar.ais_api_key', '');

        Http::fake([
            'ais.openwaters.io/v1/vessels*' => Http::response([
                'type' => 'FeatureCollection',
                'attribution' => ['Open Waters AIS'],
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [106.9196, -6.0913]],
                    'properties' => [
                        'mmsi' => 416036000,
                        'imo' => 9784128,
                        'name' => 'EVER BEFIT',
                        'flag' => 'TW',
                        'eta' => '12-05 16:00',
                        'nav_status' => 5,
                        'sog' => 0,
                        'seen' => '2026-12-06T12:20:00Z',
                        'kind' => 'vessel',
                        'type' => 70,
                    ],
                ]],
            ], 200),
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '-6.1038', 'lon' => '106.8825', 'address' => ['city' => 'Jakarta', 'country' => 'Indonesia']],
            ], 200),
            'www.marineregions.org/*' => Http::response([
                ['placeType' => 'Sea', 'preferredGazetteerName' => 'Java Sea'],
            ], 200),
        ]);

        $docEditor = $this->makeRoleUser('R-DOC-CACHE', ['document.view', 'document.edit'], ['email' => 'doccache@m4.test']);
        $client = $this->makeClient();
        $shipment = Shipment::create([
            'project_no' => 'SHP-OW-CACHE-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-EVER-BEFIT-CACHE',
            'nama_kapal' => 'EVER BEFIT',
            'voyage_no' => '1219-083A',
            'pelabuhan_muat' => 'CNNSH',
            'pelabuhan_bongkar' => 'IDTPP',
            'status_tahap' => 'DRAFT_REVIEW',
        ]);

        // Simulasikan stale cache lama yang menyimpan objek Carbon (__PHP_Incomplete_Class saat unserialize)
        $cacheKey = 'openwaters_ais_' . md5('|EVER BEFIT|-6.1');
        Cache::store('database')->put($cacheKey, [
            'lat' => -6.0913,
            'lon' => 106.9196,
            'eta' => now(),
            'seen_at_carbon' => now(),
            'flag' => 'TW',
        ], 120);

        $payload = [
            'cara_angkut' => '1',
            'nama_sarana_pengangkut' => 'EVER BEFIT',
            'nomor_voyage' => '1219-083A',
            'pelabuhan_muat' => 'CNNSH',
            'pelabuhan_bongkar' => 'IDTPP',
            'shipment_id' => $shipment->id,
        ];

        // Call 1: auto-heals stale cache entry & writes scalar-only cache
        $this->actingAs($docEditor)
            ->postJson(route('bc20.detect-carrier'), $payload)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('flag', 'TW')
            ->assertJsonPath('eta_date_ymd', '2026-12-05')
            ->assertJsonPath('actual_arrival_date_ymd', '2026-12-06')
            ->assertJsonPath('arrival_date_ymd', '2026-12-06')
            ->assertJsonPath('data.eta_date_ymd', '2026-12-05')
            ->assertJsonPath('data.actual_arrival_date_ymd', '2026-12-06')
            ->assertJsonPath('data.arrival_date_ymd', '2026-12-06');

        // Call 2: Sync ETA Live ulang dari database cache -> tidak boleh melempar TypeError / 500
        $this->actingAs($docEditor)
            ->postJson(route('bc20.detect-carrier'), $payload)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('flag', 'TW')
            ->assertJsonPath('eta_date_ymd', '2026-12-05')
            ->assertJsonPath('actual_arrival_date_ymd', '2026-12-06')
            ->assertJsonPath('arrival_date_ymd', '2026-12-06')
            ->assertJsonPath('data.eta_date_ymd', '2026-12-05')
            ->assertJsonPath('data.actual_arrival_date_ymd', '2026-12-06')
            ->assertJsonPath('data.arrival_date_ymd', '2026-12-06');

        $this->assertNotNull($shipment->fresh()->actual_arrival_date);
    }

    public function test_daily_0700_cron_auto_syncs_and_updates_eta_for_released_pib_and_peb_only(): void
    {
        Cache::flush();
        Config::set('services.radar.ais_provider', 'openwaters');
        Config::set('services.radar.ais_api_key', '');

        // 1. Pastikan jadwal cron harian 07:00 WIB terdaftar di scheduler
        Artisan::call('schedule:list');
        $scheduleOutput = preg_replace('/\s+/', ' ', (string) Artisan::output());
        $this->assertStringContainsString('ceisa:sync-released-eta', $scheduleOutput);
        $this->assertMatchesRegularExpression('/0\s+7\s+\*\s+\*\s+\*.*ceisa:sync-released-eta/', $scheduleOutput);

        Http::fake([
            'ais.openwaters.io/v1/vessels*' => Http::response([
                'type' => 'FeatureCollection',
                'attribution' => ['Open Waters AIS'],
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [106.9196, -6.0913]],
                    'properties' => [
                        'mmsi' => 416036000,
                        'imo' => 9784128,
                        'name' => 'EVER BEFIT',
                        'flag' => 'TW',
                        'eta' => '12-05 16:00',
                        'nav_status' => 5,
                        'sog' => 0,
                        'seen' => '2026-12-06T12:20:00Z',
                        'kind' => 'vessel',
                        'type' => 70,
                    ],
                ]],
            ], 200),
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '-6.1038', 'lon' => '106.8825', 'address' => ['city' => 'Jakarta', 'country' => 'Indonesia']],
            ], 200),
            'www.marineregions.org/*' => Http::response([
                ['placeType' => 'Sea', 'preferredGazetteerName' => 'Java Sea'],
            ], 200),
        ]);

        $client = $this->makeClient();

        // Dokumen 1: PIB Rilis (SPPB) aktif -> WAJIB tersinkron
        $releasedPib = CeisaDocument::create([
            'nomor_aju' => '00002004030020261206000101',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BC Tanjung Priok',
            'status' => 'SPPB',
            'nomor_daftar' => '001122',
            'nomor_sppb_npe' => 'SPPB-001122',
            'tanggal_tiba' => '2026-12-01',
            'raw_payload' => [
                'kodePelMuat' => 'CNNSH',
                'kodePelTujuan' => 'IDTPP',
                'tanggalTiba' => '2026-12-01',
                'pengangkut' => [[
                    'seriPengangkut' => 1,
                    'kodeCaraAngkut' => '1',
                    'namaPengangkut' => 'EVER BEFIT',
                    'nomorPengangkut' => '1219-083A',
                    'kodeBendera' => '',
                ]],
            ],
        ]);
        $pibShipment = Shipment::create([
            'project_no' => 'SHP-CRON-PIB-01',
            'client_id' => $client->id,
            'ceisa_document_id' => $releasedPib->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-CRON-PIB-01',
            'nama_kapal' => 'EVER BEFIT',
            'voyage_no' => '1219-083A',
            'pelabuhan_muat' => 'CNNSH',
            'pelabuhan_bongkar' => 'IDTPP',
            'status_tahap' => 'DO_PROCESSING',
        ]);

        // Dokumen 2: PEB Rilis (NPE) aktif -> WAJIB tersinkron, tanggalEkspor tetap terjaga
        $releasedPeb = CeisaDocument::create([
            'nomor_aju' => '00003004030020261206000201',
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BC Tanjung Priok',
            'status' => 'NPE',
            'nomor_daftar' => '003344',
            'nomor_sppb_npe' => 'NPE-003344',
            'tanggal_tiba' => null,
            'raw_payload' => [
                'kodePelMuat' => 'IDTPP',
                'kodePelTujuan' => 'CNNSH',
                'tanggalEkspor' => '2026-12-04',
                'pengangkut' => [[
                    'seriPengangkut' => 1,
                    'kodeCaraAngkut' => '1',
                    'namaPengangkut' => 'EVER BEFIT',
                    'nomorPengangkut' => '1219-083A',
                    'kodeBendera' => '',
                ]],
            ],
        ]);
        $pebShipment = Shipment::create([
            'project_no' => 'SHP-CRON-PEB-01',
            'client_id' => $client->id,
            'ceisa_document_id' => $releasedPeb->id,
            'jenis_layanan' => 'EKSPORT_BC30',
            'nomor_bl_awb' => 'BL-CRON-PEB-01',
            'nama_kapal' => 'EVER BEFIT',
            'voyage_no' => '1219-083A',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'CNNSH',
            'status_tahap' => 'CEISA_SUBMITTED',
        ]);

        // Dokumen 3: PIB masih DRAFT -> TIDAK boleh ikut cron rilis
        $draftPib = CeisaDocument::create([
            'nomor_aju' => '00002004030020261206000301',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BC Tanjung Priok',
            'status' => 'DRAFT',
            'tanggal_tiba' => '2026-12-01',
            'raw_payload' => [
                'pengangkut' => [[
                    'kodeCaraAngkut' => '1',
                    'namaPengangkut' => 'EVER BEFIT',
                ]],
            ],
        ]);
        Shipment::create([
            'project_no' => 'SHP-CRON-DRAFT-01',
            'client_id' => $client->id,
            'ceisa_document_id' => $draftPib->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-CRON-DRAFT-01',
            'nama_kapal' => 'EVER BEFIT',
            'pelabuhan_muat' => 'CNNSH',
            'pelabuhan_bongkar' => 'IDTPP',
            'status_tahap' => 'DRAFT_REVIEW',
        ]);

        // Dokumen 4: PIB Rilis tapi shipment sudah COMPLETED -> TIDAK boleh tersinkron
        $completedPib = CeisaDocument::create([
            'nomor_aju' => '00002004030020261206000401',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BC Tanjung Priok',
            'status' => 'SPPB',
            'nomor_daftar' => '009988',
            'tanggal_tiba' => '2026-01-15',
            'raw_payload' => [
                'pengangkut' => [[
                    'kodeCaraAngkut' => '1',
                    'namaPengangkut' => 'EVER BEFIT',
                ]],
            ],
        ]);
        Shipment::create([
            'project_no' => 'SHP-CRON-DONE-01',
            'client_id' => $client->id,
            'ceisa_document_id' => $completedPib->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-CRON-DONE-01',
            'nama_kapal' => 'EVER BEFIT',
            'pelabuhan_muat' => 'CNNSH',
            'pelabuhan_bongkar' => 'IDTPP',
            'status_tahap' => 'COMPLETED',
        ]);

        // Dry-run tidak boleh mengubah DB
        $this->artisan('ceisa:sync-released-eta --dry-run')->assertExitCode(0);
        $this->assertSame('2026-12-01', $releasedPib->fresh()->tanggal_tiba?->format('Y-m-d'));
        $this->assertNull($releasedPeb->fresh()->tanggal_tiba);

        // Eksekusi riil cron jam 07:00
        $this->artisan('ceisa:sync-released-eta')->assertExitCode(0);

        $releasedPib->refresh();
        $pibPayload = $releasedPib->raw_payload;
        $this->assertSame('2026-12-06', $releasedPib->tanggal_tiba?->format('Y-m-d'));
        $this->assertSame('2026-12-06', $pibPayload['tanggalTiba'] ?? null);
        $this->assertSame('TW', $pibPayload['pengangkut'][0]['kodeBendera'] ?? null);
        $this->assertFalse((bool) ($pibPayload['live_tracking']['is_estimated'] ?? true));
        $this->assertNotNull($pibShipment->fresh()->eta_date);
        $this->assertNotNull($pibShipment->fresh()->actual_arrival_date);

        $releasedPeb->refresh();
        $pebPayload = $releasedPeb->raw_payload;
        $this->assertSame('2026-12-06', $releasedPeb->tanggal_tiba?->format('Y-m-d'));
        $this->assertSame('2026-12-04', $pebPayload['tanggalEkspor'] ?? null);
        $this->assertSame('TW', $pebPayload['pengangkut'][0]['kodeBendera'] ?? null);
        $this->assertNotNull($pebShipment->fresh()->eta_date);

        // Draft & Completed tetap tidak tersentuh
        $this->assertSame('2026-12-01', $draftPib->fresh()->tanggal_tiba?->format('Y-m-d'));
        $this->assertSame('2026-01-15', $completedPib->fresh()->tanggal_tiba?->format('Y-m-d'));
    }

    public function test_daily_0700_cron_does_not_overwrite_real_eta_with_estimated_fallback(): void
    {
        Cache::flush();
        Config::set('services.radar.ais_provider', 'openwaters');
        Config::set('services.radar.ais_api_key', '');

        Http::fake([
            'ais.openwaters.io/*' => Http::response(['message' => 'Service Unavailable'], 503),
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '-6.1038', 'lon' => '106.8825', 'address' => ['city' => 'Jakarta', 'country' => 'Indonesia']],
            ], 200),
            'www.marineregions.org/*' => Http::response([], 503),
        ]);

        $client = $this->makeClient();
        $doc = CeisaDocument::create([
            'nomor_aju' => '00002004030020261206000501',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BC Tanjung Priok',
            'status' => 'SPPB',
            'nomor_daftar' => '007777',
            'tanggal_tiba' => '2026-12-06',
            'raw_payload' => [
                'kodePelMuat' => 'CNNSH',
                'kodePelTujuan' => 'IDTPP',
                'tanggalTiba' => '2026-12-06',
                'pengangkut' => [[
                    'seriPengangkut' => 1,
                    'kodeCaraAngkut' => '1',
                    'namaPengangkut' => 'EVER BEFIT',
                ]],
            ],
        ]);
        $shipment = Shipment::create([
            'project_no' => 'SHP-CRON-REAL-KEEP-01',
            'client_id' => $client->id,
            'ceisa_document_id' => $doc->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-CRON-REAL-KEEP-01',
            'nama_kapal' => 'EVER BEFIT',
            'pelabuhan_muat' => 'CNNSH',
            'pelabuhan_bongkar' => 'IDTPP',
            'eta_date' => '2026-12-06 19:23:00',
            'status_tahap' => 'DO_PROCESSING',
        ]);

        $this->artisan('ceisa:sync-released-eta')->assertExitCode(0);

        $doc->refresh();
        $shipment->refresh();
        $this->assertSame('2026-12-06', $doc->tanggal_tiba?->format('Y-m-d'));
        $this->assertSame('2026-12-06', $doc->raw_payload['tanggalTiba'] ?? null);
        $this->assertSame('2026-12-06', $shipment->eta_date?->format('Y-m-d'));
    }

    public function test_traffic_can_request_expense_to_finance_and_full_recording_without_pnl_double_count(): void
    {
        Storage::fake('private');
        Mail::fake();
        app(\App\Services\Email\EmailAccountService::class)->ensureDefaultAccounts();

        $trafficUser = $this->makeRoleUser('R-TRF', ['traffic.view', 'traffic.process'], ['name' => 'Staff Traffic Lapangan']);
        $financeUser = $this->makeRoleUser('R-FIN', ['finance.view', 'finance.manage', 'finance.pay', 'finance.ap_approve'], ['name' => 'Staff Finance Approver']);
        $financeAuditor = $this->makeRoleUser('R-ADM', ['finance.view', 'document.view'], ['name' => 'Finance PnL Manager']);

        $client = $this->makeClient();
        $shipment = Shipment::create([
            'project_no' => 'SHP-TRF-EXP-001',
            'shipment_number' => 'SHP-TRF-EXP-001',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-TRF-EXP-001',
            'status_tahap' => 'DO_RELEASED',
            'do_is_released' => true,
            'created_by_user_id' => $trafficUser->id,
        ]);

        $bank = \App\Models\CashBankAccount::create([
            'name' => 'Bank BCA Operasional Traffic',
            'bank' => 'BCA',
            'account_no' => '7778889990',
            'is_active' => true,
        ]);
        \App\Models\CashBankTransaction::create([
            'account_id' => $bank->id,
            'trx_date' => now()->toDateString(),
            'amount' => 5000000,
            'description' => 'Saldo Awal Operasional',
        ]);

        // 1. Dashboard /core/traffic menampilkan baris proyek, tombol & modal Request Biaya ke Finance
        $this->actingAs($trafficUser)
            ->get(route('core.traffic.index'))
            ->assertStatus(200)
            ->assertSee('SHP-TRF-EXP-001')
            ->assertSee('modal-traffic-expense-request', false)
            ->assertSee('Req Biaya');

        // 2. Traffic mengajukan biaya operasional ke Finance + lampiran bon
        $this->actingAs($trafficUser)
            ->post(route('core.traffic.expense-request.store', $shipment->id), [
                'category' => 'LOLO',
                'amount_idr' => 850000,
                'description' => 'Biaya Lift Off Container Priok',
                'payee_name' => 'PT Depo Nusantara',
                'payee_account' => 'BCA 8889990001',
                'attachment' => UploadedFile::fake()->createWithContent('kwitansi_lolo.pdf', '%PDF-1.4 Kwitansi LOLO Priok'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $exp = \App\Models\ExpenseRequest::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertSame('TRAFFIC', $exp->requester_division);
        $this->assertSame('LOLO', $exp->category);
        $this->assertSame('PENDING', $exp->status);
        $this->assertEquals(850000.0, (float) $exp->amount_idr);
        $this->assertNotEmpty($exp->attachment_path);
        Storage::disk('private')->assertExists($exp->attachment_path);

        $this->assertDatabaseHas('shipment_events', [
            'shipment_id' => $shipment->id,
            'process_code' => 'TRAFFIC_EXPENSE_REQUESTED',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'TRAFFIC_EXPENSE_REQUESTED',
            'object_type' => 'ExpenseRequest',
            'object_id' => $exp->id,
        ]);
        $this->assertDatabaseHas('erp_notifications', [
            'user_id' => $financeUser->id,
            'kind' => 'TRAFFIC_EXPENSE_REQUESTED',
            'shipment_id' => $shipment->id,
        ]);
        $sentEmail = \App\Models\EmailMessage::where('direction', 'OUTBOUND')
            ->where('subject', 'like', "%{$exp->request_no}%")
            ->firstOrFail();
        $this->assertGreaterThanOrEqual(1, $sentEmail->attachments()->count());

        // 3. Finance melihat pengajuan di /finance/approvals & dapat mengunduh lampiran
        $this->actingAs($financeUser)
            ->get(route('finance.approvals'))
            ->assertStatus(200)
            ->assertSee($exp->request_no)
            ->assertSee('PT Depo Nusantara')
            ->assertSee('BCA 8889990001')
            ->assertSee('Lampiran');

        $this->actingAs($financeUser)
            ->get(route('finance.expenses.file', ['id' => $exp->id, 'type' => 'attachment']))
            ->assertStatus(200);

        // 4. Finance menyetujui & mencairkan pengajuan biaya
        $this->actingAs($financeUser)
            ->post(route('finance.expenses.approve', $exp->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('shipment_events', [
            'shipment_id' => $shipment->id,
            'process_code' => 'EXPENSE_APPROVED',
        ]);
        $this->assertDatabaseHas('erp_notifications', [
            'user_id' => $trafficUser->id,
            'kind' => 'EXPENSE_APPROVED',
            'shipment_id' => $shipment->id,
        ]);

        $this->actingAs($financeUser)
            ->post(route('finance.expenses.pay', $exp->id), [
                'account_id' => $bank->id,
                'proof_file' => UploadedFile::fake()->createWithContent('bukti_bayar_lolo.pdf', '%PDF-1.4 Bukti Transfer LOLO Priok'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $exp->refresh();
        $this->assertSame('PAID', $exp->status);
        Storage::disk('private')->assertExists($exp->payment_proof_path);

        $this->actingAs($financeUser)
            ->get(route('finance.expenses.file', ['id' => $exp->id, 'type' => 'proof']))
            ->assertStatus(200);

        $this->assertDatabaseHas('cash_bank_transactions', [
            'account_id' => $bank->id,
            'ref_type' => 'EXPENSE_REQUEST',
            'ref_id' => $exp->id,
            'amount' => -850000,
        ]);
        $this->assertDatabaseHas('shipment_operation_costs', [
            'shipment_id' => $shipment->id,
            'cost_category' => 'LOLO',
            'invoice_number' => $exp->request_no,
            'amount' => 850000,
            'status' => 'PAID',
        ]);
        $this->assertDatabaseHas('shipment_events', [
            'shipment_id' => $shipment->id,
            'process_code' => 'EXPENSE_PAID',
        ]);
        $this->assertDatabaseHas('erp_notifications', [
            'user_id' => $trafficUser->id,
            'kind' => 'EXPENSE_PAID',
            'shipment_id' => $shipment->id,
        ]);

        // 5. Tidak terjadi double counting di PnL maupun Project Expense Collector
        $pnlRes = $this->actingAs($financeAuditor)->get(route('finance.pnl'));
        $pnlRes->assertStatus(200);
        $this->assertEquals(850000.0, (float) $pnlRes->viewData('totalCost'));

        $collectorRes = $this->actingAs($financeAuditor)
            ->getJson(route('finance.invoices.project-expenses', $shipment->id))
            ->assertStatus(200)
            ->assertJsonPath('success', true);
        $this->assertCount(1, $collectorRes->json('expenses'));
        $this->assertEquals(850000.0, (float) $collectorRes->json('summary.total_amount_idr'));

        // 6. Status PAID terlihat kembali di /core/traffic
        $this->actingAs($trafficUser)
            ->get(route('core.traffic.index'))
            ->assertStatus(200)
            ->assertSee($exp->request_no)
            ->assertSee('PAID');
    }
}
