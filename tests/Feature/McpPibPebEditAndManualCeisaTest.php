<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\HsCode;
use App\Models\McpCredential;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class McpPibPebEditAndManualCeisaTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->adminToken = McpCredential::generateToken($this->admin, 'Full MCP Audit', ['*'])['token'];

        HsCode::updateOrCreate(['code' => '8430.69.00'], [
            'description' => 'Hydraulic breaker rock hammer machinery',
            'duty_bm' => 5.0,
            'duty_ppn' => 11.0,
            'duty_pph' => 2.5,
            'satuan' => 'SET',
            'is_active' => true,
        ]);
    }

    public function test_mcp_can_edit_pib_and_peb_and_sync_updates_to_do_and_traffic(): void
    {
        $client = Client::create([
            'code' => 'CL-MCP-SYNC',
            'name' => 'PT MITRA EKSPOR IMPOR MCP',
            'npwp' => '0123456789012345',
            'client_type' => 'IMPORTIR_UMUM',
        ]);

        // 1. Linked Shipment + PIB (BC 2.0) Draft
        $shipmentPib = Shipment::create([
            'project_no' => 'SHP-MCP-PIB-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-OLD-PIB',
            'nama_kapal' => 'MV OLD VESSEL',
            'voyage_no' => '001',
            'pelabuhan_muat' => 'CNYTN',
            'pelabuhan_bongkar' => 'IDTPP',
            'status_tahap' => 'DRAFT',
        ]);

        $createPib = $this->withToken($this->adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => [
                    'action' => 'create',
                    'shipment_id' => $shipmentPib->id,
                    'data' => [
                        'kode_kantor' => '040300',
                        'kode_valuta' => 'USD',
                        'ndbm_kurs' => 16000,
                        'importir_nama' => $client->name,
                        'importir_npwp' => $client->npwp,
                        'supplier_nama' => 'SHANGHAI HEAVY CO LTD',
                        'supplier_negara' => 'CN',
                        'pelabuhan_muat' => 'CNYTN',
                        'pelabuhan_bongkar' => 'IDTPP',
                        'bl_no' => 'BL-OLD-PIB',
                        'barang' => [[
                            'hs_code' => '84306900',
                            'uraian' => 'HYDRAULIC BREAKER UNIT',
                            'jumlah' => 2,
                            'satuan' => 'SET',
                            'netto' => 500,
                            'bruto' => 550,
                            'fob' => 10000,
                        ]],
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $pibId = (string) $createPib->json('result.structured_data.document_id');

        // Edit PIB via MCP (action=edit + upsert_item) & verify Shipment sync for /core/do & /core/traffic
        $this->withToken($this->adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'manage_pib',
                'arguments' => [
                    'action' => 'edit',
                    'document_id' => $pibId,
                    'reason' => 'Koreksi BL, kapal, TPS, dan kurs via MCP',
                    'data' => [
                        'bl_no' => 'BL-MCP-EDITED-99',
                        'bl_date' => '2026-12-10',
                        'nama_sarana_pengangkut' => 'MV GENIE CARRIER',
                        'nomor_voyage' => 'V.909E',
                        'kode_tps' => 'KOJA',
                        'tanggal_tiba' => '2026-12-18',
                        'kurs' => 16250,
                        'nomor_bc11' => '001234',
                        'pos_bc11' => '0015',
                    ],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.ndbm_kurs', 16250);

        $this->withToken($this->adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => [
                    'action' => 'upsert_item',
                    'document_id' => $pibId,
                    'seri_barang' => 1,
                    'item' => [
                        'uraian' => 'HYDRAULIC BREAKER PRO REVISED',
                        'jumlah' => 4,
                        'fob' => 20000,
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $shipmentPib->refresh();
        $this->assertSame('BL-MCP-EDITED-99', $shipmentPib->nomor_bl_awb);
        $this->assertSame('MV GENIE CARRIER', $shipmentPib->nama_kapal);
        $this->assertSame('V.909E', $shipmentPib->voyage_no);
        $this->assertSame('KOJA', $shipmentPib->tps_location);
        $this->assertSame('2026-12-18', $shipmentPib->eta_date?->format('Y-m-d'));

        // 2. Linked Shipment + PEB (BC 3.0) Draft using camelCase & snake_case aliases
        $shipmentPeb = Shipment::create([
            'project_no' => 'SHP-MCP-PEB-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'EKSPORT_BC30',
            'nomor_bl_awb' => 'BL-OLD-PEB',
            'nama_kapal' => 'MV EXPORT OLD',
            'voyage_no' => 'E01',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'status_tahap' => 'DRAFT',
        ]);

        $createPeb = $this->withToken($this->adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => [
                'name' => 'manage_peb',
                'arguments' => [
                    'action' => 'create',
                    'shipment_id' => $shipmentPeb->id,
                    'data' => [
                        'kode_kantor' => '040300',
                        'kode_valuta' => 'USD',
                        'eksportir_nama' => $client->name,
                        'eksportir_npwp' => $client->npwp,
                        'buyer_nama' => 'SINGAPORE MARINE PTE LTD',
                        'buyer_negara' => 'SG',
                        'pelabuhan_muat' => 'IDTPP',
                        'pelabuhan_bongkar' => 'SGSIN',
                        'barang' => [[
                            'hs_code' => '84306900',
                            'uraian' => 'MINING ATTACHMENT SET',
                            'jumlah' => 3,
                            'satuan' => 'SET',
                            'netto' => 900,
                            'bruto' => 950,
                            'fob' => 15000,
                            'negara_asal' => 'ID',
                        ]],
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $pebId = (string) $createPeb->json('result.structured_data.document_id');

        $this->withToken($this->adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc30',
                'arguments' => [
                    'action' => 'update',
                    'document_id' => $pebId,
                    'data' => [
                        'bl_no' => 'BL-PEB-MCP-777',
                        'namaSaranaPengangkut' => 'MV NUSANTARA EXPRESS',
                        'nomorVoyFlight' => 'EXP-88',
                        'kodePelBongkar' => 'MYPKG',
                        'lokasi_siap_periksa' => 'GUDANG MARUNDA',
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $shipmentPeb->refresh();
        $this->assertSame('BL-PEB-MCP-777', $shipmentPeb->nomor_bl_awb);
        $this->assertSame('MV NUSANTARA EXPRESS', $shipmentPeb->nama_kapal);
        $this->assertSame('EXP-88', $shipmentPeb->voyage_no);
        $this->assertSame('MYPKG', $shipmentPeb->pelabuhan_bongkar);
    }

    public function test_mcp_is_strictly_blocked_from_sending_to_ceisa_while_manual_web_submit_remains_available(): void
    {
        // Even with CEISA read_only = false and mock_mode = false, MCP MUST NEVER transmit to CEISA.
        config([
            'ceisa.api.read_only' => false,
            'ceisa.api.mock_mode' => false,
            'ceisa.api.base_url' => 'https://apis-gw.beacukai.go.id',
        ]);
        Http::fake();

        $rawBc20 = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'importir_nama' => 'PT AGUNG TRANS SOLUSINDO',
            'importir_npwp' => '0123456789012345',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 500,
            'asuransi' => 50,
            'bruto' => 500,
            'netto' => 450,
            'supplier_nama' => 'CHINA SUPPLIER CO LTD',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-1',
            'invoice_date' => '2026-12-01',
            'bl_no' => 'BL-1',
            'bl_date' => '2026-12-01',
            'pl_no' => 'PL-1',
            'pl_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'MV TEST',
            'nomor_voyage' => 'V.01',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '001122',
            'tanggal_bc11' => '2026-12-10',
            'pos_bc11' => '0001',
            'nama_ttd' => 'Budi Operator',
            'barang' => [[
                'hs_code' => '84306900',
                'uraian' => 'HYDRAULIC BREAKER',
                'jumlah' => 1,
                'satuan' => 'SET',
                'netto' => 450,
                'fob' => 10000,
            ]],
        ]);

        $pibDoc = CeisaDocument::create([
            'nomor_aju' => $rawBc20['nomorAju'],
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 10550,
            'total_nilai_idr' => 168800000,
            'total_bruto' => 500,
            'total_netto' => 450,
            'total_kemasan' => 1,
            'total_kontainer' => 0,
            'total_barang' => 1,
            'nama_perusahaan_lokal' => 'PT AGUNG TRANS SOLUSINDO',
            'npwp_perusahaan_lokal' => '0123456789012345',
            'raw_payload' => $rawBc20,
        ]);

        $rawBc30 = DocumentBC30Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 12000,
            'bruto' => 600,
            'netto' => 550,
            'eksportir_npwp' => '0123456789012345',
            'eksportir_nama' => 'PT EKSPOR INDONESIA',
            'buyer_nama' => 'OVERSEAS BUYER',
            'buyer_negara' => 'SG',
            'nama_sarana_pengangkut' => 'MV EXPORT',
            'nomor_voyage' => 'E.02',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'pic_pembuat' => 'Siti Operator',
            'telepon_pembuat' => '0812345678',
            'lokasi_siap_periksa' => 'TPS Koja',
            'tanggal_periksa' => '2026-12-10',
            'dokumen' => [
                ['kodeDokumen' => '380', 'nomorDokumen' => 'INV-30-01', 'tanggalDokumen' => '2026-12-01'],
                ['kodeDokumen' => '217', 'nomorDokumen' => 'PL-30-01', 'tanggalDokumen' => '2026-12-01'],
            ],
            'barang' => [[
                'posTarif' => '84306900',
                'uraian' => 'MINING PART',
                'jumlahSatuan' => 2,
                'kodeSatuanBarang' => 'SET',
                'netto' => 550,
                'fob' => 12000,
            ]],
        ]);

        $pebDoc = CeisaDocument::create([
            'nomor_aju' => $rawBc30['nomorAju'],
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 12000,
            'total_nilai_idr' => 192000000,
            'total_bruto' => 600,
            'total_netto' => 550,
            'total_kemasan' => 1,
            'total_kontainer' => 0,
            'total_barang' => 1,
            'nama_perusahaan_lokal' => 'PT EKSPOR INDONESIA',
            'npwp_perusahaan_lokal' => '0123456789012345',
            'raw_payload' => $rawBc30,
        ]);

        // 1. Check advertised MCP tools schema & instructions: 'submit' must NOT be listed
        $initRes = $this->withToken($this->adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'initialize',
        ])->assertOk();
        $this->assertStringContainsString('manual', strtolower((string) $initRes->json('result.instructions')));

        $toolsRes = $this->withToken($this->adminToken)->getJson('/api/mcp/tools')->assertOk();
        $toolsByName = collect($toolsRes->json('tools'))->keyBy('name');
        $this->assertNotContains('submit', $toolsByName['customs_manage_bc20']['inputSchema']['properties']['action']['enum'] ?? []);
        $this->assertNotContains('submit', $toolsByName['customs_manage_bc30']['inputSchema']['properties']['action']['enum'] ?? []);

        // 2. Attempt submit & aliases via MCP on PIB (BC 2.0) -> strictly blocked
        foreach (['submit', 'send', 'submit_ceisa', 'kirim'] as $idx => $blockedAction) {
            $res = $this->withToken($this->adminToken)->postJson('/api/mcp/execute', [
                'jsonrpc' => '2.0',
                'id' => 20 + $idx,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'customs_manage_bc20',
                    'arguments' => ['action' => $blockedAction, 'document_id' => $pibDoc->id, 'is_final' => true],
                ],
            ])->assertOk();

            $res->assertJsonPath('result.isError', true)
                ->assertJsonPath('result.structured_data.success', false)
                ->assertJsonPath('result.structured_data.blocked', true)
                ->assertJsonPath('result.structured_data.manual_only', true)
                ->assertJsonPath('result.structured_data.manual_url', route('bc20.show', $pibDoc->id));
        }

        // 3. Attempt submit via MCP on PEB (BC 3.0) -> strictly blocked
        $pebSubmitRes = $this->withToken($this->adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 30,
            'method' => 'tools/call',
            'params' => [
                'name' => 'manage_peb',
                'arguments' => ['action' => 'submit', 'document_id' => $pebDoc->id],
            ],
        ])->assertOk();

        $pebSubmitRes->assertJsonPath('result.isError', true)
            ->assertJsonPath('result.structured_data.success', false)
            ->assertJsonPath('result.structured_data.blocked', true)
            ->assertJsonPath('result.structured_data.manual_only', true)
            ->assertJsonPath('result.structured_data.manual_url', route('bc30.show', $pebDoc->id));

        // 4. Attempt validate with remote_check=true via MCP -> strictly blocked (no outbound payload to CEISA)
        $this->withToken($this->adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 31,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'validate', 'document_id' => $pibDoc->id, 'remote_check' => true],
            ],
        ])->assertOk()
            ->assertJsonPath('result.isError', true)
            ->assertJsonPath('result.structured_data.success', false)
            ->assertJsonPath('result.structured_data.blocked', true)
            ->assertJsonPath('result.structured_data.manual_only', true);

        // Local validate still works offline
        $this->withToken($this->adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 32,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'validate', 'document_id' => $pibDoc->id],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        Http::assertNothingSent();
        $this->assertSame('DRAFT', $pibDoc->fresh()->status);
        $this->assertSame('DRAFT', $pebDoc->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'MCP_SUBMIT_BLOCKED_BC20')->exists());
        $this->assertTrue(AuditLog::where('action', 'MCP_SUBMIT_BLOCKED_BC30')->exists());

        // 5. Manual web submission by human operator still functions via bc20.submit & bc30.submit when mock_mode=true
        config(['ceisa.api.mock_mode' => true]);
        $this->actingAs($this->admin)
            ->post(route('bc20.submit', $pibDoc->id))
            ->assertRedirect();
        $this->assertNotSame('DRAFT', $pibDoc->fresh()->status);

        $this->actingAs($this->admin)
            ->post(route('bc30.submit', $pebDoc->id))
            ->assertRedirect();
        $this->assertNotSame('DRAFT', $pebDoc->fresh()->status);
    }
}
