<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Shipment\DocumentExtractionService;
use App\Services\Shipment\ShipmentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class R2CoreHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_pib_and_portal_track_do_not_render_dummy_company_or_vessel_fallbacks(): void
    {
        $shipment = new Shipment([
            'project_no' => 'SHP-TEST-0001',
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-NODUMMY-001',
            'status_tahap' => 'DOC_COLLECTING',
            'status_do' => 'PENDING_REQUEST',
            'portal_token' => 'test-portal-token',
        ]);
        $shipment->id = (string) \Illuminate\Support\Str::uuid();
        $shipment->setRelation('client', null);
        $shipment->setRelation('shippingVendor', null);
        $shipment->setRelation('ceisaDocument', null);
        $shipment->setRelation('items', collect());

        $pibHtml = view('pdf.pib', ['shipment' => $shipment])->render();
        $this->assertStringNotContainsString('PT. JINDI MATERIAL INDONESIA', $pibHtml);
        $this->assertStringNotContainsString('752967141041000', $pibHtml);
        $this->assertStringNotContainsString('8120007862149', $pibHtml);

        $shipment->setRelation('documents', collect());
        $shipment->setRelation('events', collect());
        $trackHtml = view('portal.track', [
            'shipment' => $shipment,
            'client' => null,
            'activePhase' => 0,
            'remainingHuman' => '7 hari',
            'diffHours' => 168,
            'diffDays' => 7,
        ])->render();
        $this->assertStringNotContainsString('MV WAN HAI 315', $trackHtml);
        $this->assertStringNotContainsString('V.042N', $trackHtml);
    }

    public function test_bc20_edit_does_not_inject_dummy_container_when_shipment_has_no_container(): void
    {
        $pView = Permission::firstOrCreate(['code' => 'document.view'], ['name' => 'View Document', 'module' => 'core']);
        $pEdit = Permission::firstOrCreate(['code' => 'document.edit'], ['name' => 'Edit Document', 'module' => 'core']);
        $role = Role::firstOrCreate(['code' => 'R-DOC'], ['name' => 'Document Staff']);
        $role->permissions()->syncWithoutDetaching([$pView->id, $pEdit->id]);

        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach($role->id);

        Client::create([
            'code' => 'CL-NODUMMY',
            'name' => 'PT Klien Nyata',
            'npwp' => '012345678901000',
            'nib' => '1234567890123',
            'surat_kuasa_expired_at' => now()->addDays(60),
            'is_active' => true,
        ]);

        $payload = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'fob' => 1000,
            'barang' => [['hs_code' => '84713020', 'uraian' => 'LAPTOP', 'fob' => 1000]],
        ]);
        unset($payload['kontainer']);

        $ceisaDoc = CeisaDocument::create([
            'nomor_aju' => $payload['nomorAju'],
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 1000,
            'raw_payload' => $payload,
        ]);

        $res = $this->actingAs($user)->get(route('bc20.edit', $ceisaDoc->id));
        $res->assertOk();
        $this->assertStringNotContainsString('TEMU1234567', $res->getContent());
    }

    public function test_ensure_shipment_for_ceisa_document_does_not_inject_dummy_hs_code(): void
    {
        Client::create([
            'code' => 'CL-CEISA-01',
            'name' => 'PT Importir Terdaftar',
            'npwp' => '012345678901000',
            'is_active' => true,
        ]);

        $ceisaDoc = CeisaDocument::create([
            'nomor_aju' => '04030001234520261130000001',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'nama_perusahaan_lokal' => 'PT Importir Terdaftar',
            'raw_payload' => [
                'barang' => [
                    ['uraian' => 'UNCLASSIFIED PART'],
                ],
            ],
        ]);

        $shipment = app(ShipmentWorkflowService::class)->ensureShipmentForCeisaDocument($ceisaDoc);
        $item = $shipment->items()->first();

        $this->assertNotNull($item);
        $this->assertNull($item->kode_hs);
    }

    public function test_parse_packing_list_text_fails_closed_without_fallback_rules_on_ai_error(): void
    {
        config([
            'ai.endpoint' => 'https://ai.example.test/v1',
            'ai.api_key' => 'test-ai-key',
        ]);

        Http::fake([
            'https://ai.example.test/*' => Http::response(['error' => 'upstream down'], 500),
        ]);

        $service = app(DocumentExtractionService::class);
        $result = $service->parsePackingListText('HYDRAULIC BREAKER 10 SET NW 500 KG', 'IMPORT_BC20');

        $this->assertFalse($result['success']);
        $this->assertNotEquals('FALLBACK_RULES', $result['model_requested'] ?? null);
    }

    public function test_ceisa_document_submit_preserves_draft_on_missing_credentials_and_retries_on_5xx(): void
    {
        Http::fake([
            'https://apis-gw.beacukai.go.id/*' => function ($request) {
                if (str_contains($request->url(), '/user/login')) {
                    return Http::response(['item' => ['access_token' => 'live-token']], 200);
                }
                if (str_contains($request->url(), '/document')) {
                    return Http::response(['error' => 'gateway timeout'], 502);
                }
                return Http::response([], 404);
            },
        ]);

        $compliantPayload = \App\Services\Ceisa\DocumentBC20Service::buildPayload([
            'nomor_aju' => '04030001234520261130000002',
            'kode_kantor' => '040300',
            'importir_npwp' => '012345678901000',
            'ndbm_kurs' => 16100,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 500,
            'asuransi' => 50,
            'bruto' => 2000,
            'netto' => 1800,
            'supplier_nama' => 'SHANGHAI CHEM CO',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-HARDEN-02',
            'invoice_date' => '2026-11-20',
            'bl_no' => 'BL-HARDEN-02',
            'nama_sarana_pengangkut' => 'MV OCEAN HARDEN',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '001122',
            'tanggal_bc11' => '2026-11-25',
            'pos_bc11' => '0001',
            'barang' => [
                ['hs_code' => '38244000', 'uraian' => 'PCE ADMIXTURE', 'fob' => 10000, 'netto' => 1800],
            ],
        ]);

        $doc = CeisaDocument::create([
            'nomor_aju' => '04030001234520261130000002',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'raw_payload' => $compliantPayload,
        ]);

        // 1. Live mode with empty credentials -> fail closed, nothing sent, DRAFT preserved
        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.read_only' => false,
            'ceisa.api.api_key' => '',
            'ceisa.api.username' => '',
            'ceisa.api.password' => '',
        ]);

        $submitService = app(CeisaDocumentService::class);
        $resMissing = $submitService->submit($doc);
        $this->assertFalse($resMissing['success']);
        $this->assertSame('DRAFT', $doc->fresh()->status);
        Http::assertNothingSent();

        // 2. Live mode with credentials and 502 from CEISA -> SUBMISSION_PENDING_RETRY
        config([
            'ceisa.api.api_key' => 'live-key',
            'ceisa.api.username' => 'live-user',
            'ceisa.api.password' => 'live-pass',
        ]);

        $res5xx = $submitService->submit($doc->fresh());
        $this->assertFalse($res5xx['success']);
        $this->assertSame('SUBMISSION_PENDING_RETRY', $doc->fresh()->status);
    }
}
