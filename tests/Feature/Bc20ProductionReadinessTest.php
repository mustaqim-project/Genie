<?php

namespace Tests\Feature;

use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\McpCredential;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Bc20ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        Storage::fake('public');
        Storage::fake('private');

        config([
            'ceisa.api.read_only' => false,
            'ceisa.api.mock_mode' => true,
            'ceisa.api.webhook_secret' => 'prod-webhook-secret',
        ]);

        $perms = [
            'document.view',
            'document.create',
            'document.edit',
            'document.edit_after_ceisa',
            'document.verify',
            'document.submit',
            'ceisa.submit',
            'ceisa.view',
        ];
        $permIds = [];
        foreach ($perms as $code) {
            $permIds[] = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'core'])->id;
        }

        $role = Role::firstOrCreate(['code' => 'R-SUPER-ADMIN'], ['name' => 'Super Admin']);
        $role->permissions()->syncWithoutDetaching($permIds);

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->sync([$role->id]);

        $this->client = Client::firstOrCreate(
            ['code' => 'CL-PROD-BC20'],
            ['name' => 'PT PROD BC20 IMPOR', 'npwp' => '012345678901000', 'nib' => '9120001234567', 'address' => 'Jakarta Utara']
        );
    }

    public function test_all_bc20_web_urls_and_ceisa_helpers_succeed_without_500(): void
    {
        $this->actingAs($this->user);

        // 1. Index & Create
        $this->get(route('bc20.index'))->assertOk();
        $this->get(route('bc20.create', ['hs_code' => '38244000', 'uraian' => 'PCE ADMIXTURE']))->assertOk()
            ->assertSee('38244000')
            ->assertSee('PCE ADMIXTURE');

        // 2. CEISA Helper Endpoints (UI AJAX)
        $this->getJson(route('ceisa.kurs', 'USD'))->assertOk()->assertJsonStructure(['nilai_kurs']);
        $this->getJson(route('ceisa.tarif-hs', '38244000'))->assertOk()->assertJsonPath('success', true);
        $this->getJson(route('ceisa.hs-search', ['q' => '3824']))->assertOk()->assertJsonPath('success', true);
        $this->postJson(route('ceisa.hs-recommend'), ['keyword' => 'PCE Aditif Beton', 'direction' => 'IMPORT'])
            ->assertOk()->assertJsonPath('success', true);
        $this->postJson(route('bc20.recommend-hs'), ['keyword' => 'Hydraulic Breaker', 'direction' => 'IMPORT'])
            ->assertOk()->assertJsonPath('success', true);

        // 3. Store valid BC 2.0
        $storeRes = $this->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16100,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 500,
            'asuransi' => 50,
            'bruto' => 2500,
            'netto' => 2200,
            'supplier_nama' => 'NINGBO EXPORT LTD',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-PROD-001',
            'invoice_date' => '2026-11-20',
            'bl_no' => 'COSU99887766',
            'nama_sarana_pengangkut' => 'COSCO HOPE',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '005511',
            'tanggal_bc11' => '2026-11-28',
            'pos_bc11' => '0002',
            'subpos_bc11' => '0000',
            'kode_tps' => 'KOJA',
            'nomor_kontainer' => 'CSQU3054383',
            'ukuran_kontainer' => '40',
            'jumlah_kemasan' => 50,
            'barang' => [
                ['hs_code' => '38244000', 'uraian' => 'PCE ADMIXTURE', 'fob' => 10000, 'netto' => 2200, 'tarif_bm' => 0, 'tarif_ppn' => 11, 'tarif_pph' => 2.5],
            ],
        ]);
        $storeRes->assertRedirect();

        $doc = CeisaDocument::where('jenis_dokumen', '20')
            ->where('nama_mitra_luar_negeri', 'NINGBO EXPORT LTD')
            ->latest('created_at')
            ->firstOrFail();

        // 4. Show, Edit, Export JSON, PDF PIB
        $this->get(route('bc20.show', $doc->id))->assertOk()->assertSee($doc->nomor_aju);
        $this->get(route('bc20.edit', $doc->id))->assertOk()->assertSee($doc->nomor_aju);
        $this->get(route('bc20.export-json', $doc->id))->assertOk()->assertHeader('Content-Type', 'application/json; charset=utf-8');
        $this->get(route('pdf.pib', $doc->shipment->id))->assertOk();

        // 5. Upload single doc, bundle ZIP/PDF, resync extraction, compliance check, update wizard
        $pdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";
        $this->postJson(route('bc20.upload-wizard-document', $doc->id), [
            'file' => UploadedFile::fake()->createWithContent('INV-PROD-001.pdf', $pdfBytes),
            'kode_dokumen' => '380',
            'nomor_dokumen' => 'INV-PROD-001',
        ])->assertOk()->assertJsonPath('success', true);

        $this->postJson(route('bc20.upload-wizard-bundle', $doc->id), [
            'bundle_files' => [UploadedFile::fake()->createWithContent('PACKING_LIST.pdf', $pdfBytes)],
        ])->assertOk()->assertJsonPath('success', true);

        $this->postJson(route('bc20.resync-extraction', $doc->id))->assertOk()->assertJsonPath('success', true);
        $this->postJson(route('bc20.compliance-check', $doc->id))->assertOk()->assertJsonPath('success', true);

        // 6. Check Schema, Submit, Check Status, Reopen Draft (before billing), Fetch Response (SPPB)
        $this->post(route('bc20.check-schema', $doc->id))->assertRedirect();
        $this->assertTrue((bool) $doc->fresh()->is_schema_valid);

        $this->post(route('bc20.submit', $doc->id))->assertRedirect()->assertSessionHas('success');
        $this->assertSame('SUBMITTED', $doc->fresh()->status);

        $this->post(route('bc20.reopen-draft', $doc->id))->assertRedirect()->assertSessionHas('success');
        $this->assertSame('DRAFT', $doc->fresh()->status);

        $this->post(route('bc20.submit', $doc->id))->assertRedirect()->assertSessionHas('success');
        $this->post(route('bc20.check-status', $doc->id))->assertRedirect()->assertSessionHas('success');
        $this->post(route('bc20.fetch-response', $doc->id))->assertRedirect()->assertSessionHas('success');
        $this->assertNotEmpty($doc->fresh()->nomor_sppb_npe);

        // 7. Clone & Delete Draft
        $cloneRes = $this->post(route('bc20.clone', $doc->id));
        $cloneRes->assertRedirect();
        $cloned = CeisaDocument::where('id', '!=', $doc->id)
            ->where('jenis_dokumen', '20')
            ->where('status_description', 'like', "%{$doc->nomor_aju}%")
            ->latest('created_at')
            ->firstOrFail();
        $this->delete(route('bc20.destroy', $cloned->id))->assertRedirect();
        $this->assertSoftDeleted('ceisa_documents', ['id' => $cloned->id]);
    }

    public function test_api_ceisa_bc20_h2h_validates_redacts_headers_and_propagates_status(): void
    {
        $token = 'ceisa_h2h_' . Str::random(36);
        McpCredential::create([
            'user_id' => $this->user->id,
            'name' => 'CEISA H2H Token',
            'provider_hint' => 'h2h',
            'scope_roles' => ['*'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        // 1. Invalid netto > bruto returns 422
        $this->withToken($token)->postJson('/api/v1/ceisa/bc-20/submit', [
            'fob' => 1000,
            'freight' => 100,
            'asuransi' => 10,
            'bruto' => 100,
            'netto' => 200,
            'supplier_nama' => 'BAD WEIGHT LTD',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-H2H-BAD',
            'invoice_date' => '2026-11-20',
            'nama_sarana_pengangkut' => 'MV TEST',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [['hs_code' => '38244000', 'uraian' => 'CHEM', 'fob' => 1000]],
        ])->assertStatus(422);

        // 2. Valid submit returns 200 & logs redacted Authorization header
        $okRes = $this->withToken($token)->postJson('/api/v1/ceisa/bc-20/submit', [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 5000,
            'freight' => 250,
            'asuransi' => 25,
            'bruto' => 900,
            'netto' => 800,
            'supplier_nama' => 'VALID EXPORT CO',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-H2H-01',
            'invoice_date' => '2026-11-20',
            'nama_sarana_pengangkut' => 'MV VALID',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [['hs_code' => '38244000', 'uraian' => 'PCE', 'fob' => 5000, 'netto' => 800]],
        ]);
        $okRes->assertOk()->assertJsonPath('success', true);
        $nomorAju = $okRes->json('nomor_aju');

        $log = CeisaApiLog::where('nomor_aju', $nomorAju)->latest()->firstOrFail();
        $this->assertSame('[REDACTED]', $log->request_header['Authorization'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_header['beacukai-api-key'] ?? null);

        // 3. When read_only is enabled (CEISA blocks mutation), endpoint propagates 403 success:false
        config(['ceisa.api.read_only' => true]);
        // Direct call note: CeisaApiController@submitBC20 also checks read_only=true and returns 403
        $this->withToken($token)->postJson('/api/v1/ceisa/bc-20/submit', [
            'fob' => 1000,
            'freight' => 50,
            'asuransi' => 5,
            'bruto' => 100,
            'netto' => 90,
            'supplier_nama' => 'X',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV',
            'invoice_date' => '2026-11-20',
            'nama_sarana_pengangkut' => 'MV',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [['hs_code' => '38244000', 'uraian' => 'X', 'fob' => 1000]],
        ])->assertStatus(403)->assertJsonPath('success', false);
        config(['ceisa.api.read_only' => false]);

        // 4. H2H Status Check
        $this->withToken($token)->getJson("/api/v1/ceisa/dokumen/{$nomorAju}/status")
            ->assertOk()->assertJsonPath('success', true);
    }

    public function test_mobile_api_v1_and_mcp_tools_expose_real_bc20_data(): void
    {
        $doc = CeisaDocument::create([
            'nomor_aju' => '04032001234520261130000111',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Tanjung Priok',
            'status' => 'BILLING',
            'jalur' => 'HIJAU',
            'kode_billing' => '820261130999999',
            'total_billing' => 12500000,
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 4500,
            'total_nilai_idr' => 72000000,
            'total_bruto' => 1000,
            'total_netto' => 950,
            'raw_payload' => [
                'nomorAju' => '04032001234520261130000111',
                'kodeKantor' => '040300',
                'kodeValuta' => 'USD',
                'ndpbm' => 16000,
                'cif' => 4500,
                'bruto' => 1000,
                'netto' => 950,
                'entitas' => [
                    ['kodeEntitas' => '1', 'namaEntitas' => 'PT PROD BC20 IMPOR', 'nomorIdentitas' => '012345678901000'],
                    ['kodeEntitas' => '9', 'namaEntitas' => 'SUPPLIER SG', 'kodeNegara' => 'SG'],
                ],
                'pengangkut' => [['namaPengangkut' => 'MV OCEAN']],
                'kodePelMuat' => 'SGSIN',
                'kodePelTujuan' => 'IDTPP',
                'barang' => [['seriBarang' => 1, 'posTarif' => '38244000', 'uraian' => 'PCE', 'jumlahSatuan' => 100, 'cif' => 4500, 'netto' => 950]],
            ],
        ]);
        $shipment = $doc->ensureShipment();

        // 1. Mobile API Auth & BC 2.0 Endpoints
        $loginRes = $this->postJson('/api/v1/mobile/auth/login', [
            'email' => $this->user->email,
            'password' => 'password',
            'device_name' => 'iPhone 16 Pro',
        ])->assertOk();
        $mobToken = $loginRes->json('access_token');

        $this->withToken($mobToken)->getJson('/api/v1/mobile/bc-20')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertSee($doc->nomor_aju);

        $this->withToken($mobToken)->getJson("/api/v1/mobile/bc-20/{$doc->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.document.kode_billing', '820261130999999')
            ->assertJsonPath('data.compliance.valid', true);

        $this->withToken($mobToken)->getJson("/api/v1/mobile/shipments/{$shipment->id}")
            ->assertOk()
            ->assertJsonPath('data.shipment.ceisa_document.nomor_aju', $doc->nomor_aju);

        $this->withToken($mobToken)->postJson("/api/v1/mobile/bc-20/{$doc->id}/sync-status")
            ->assertOk()
            ->assertJsonPath('success', true);

        // 2. MCP Tools Check (Real status & Audit tool, NO hardcoded dummy billing)
        $mcpToken = 'mcp_prod_' . Str::random(36);
        McpCredential::create([
            'user_id' => $this->user->id,
            'name' => 'MCP Prod Agent',
            'provider_hint' => 'antigravity',
            'scope_roles' => ['*'],
            'token_hash' => hash('sha256', $mcpToken),
            'expires_at' => now()->addDay(),
        ]);

        $this->withToken($mcpToken)->getJson('/api/mcp/tools')
            ->assertOk()
            ->assertSee('customs_audit_bc20');

        $statusToolRes = $this->withToken($mcpToken)->postJson('/api/mcp/execute', [
            'tool' => 'customs_check_ceisa_status',
            'arguments' => ['shipment_id' => $shipment->id],
        ])->assertOk();

        // Must reflect real billing (updated after fetchResponse/checkStatus or initial), NEVER hardcoded 82024102088912
        $structuredStatus = $statusToolRes->json('result.structured_data');
        $this->assertTrue($structuredStatus['success']);
        $this->assertSame($doc->nomor_aju, $structuredStatus['ceisa_status']['nomor_aju']);
        $this->assertNotSame('82024102088912', $structuredStatus['ceisa_status']['nomor_billing']);

        $auditToolRes = $this->withToken($mcpToken)->postJson('/api/mcp/execute', [
            'tool' => 'customs_audit_bc20',
            'arguments' => ['nomor_aju' => $doc->nomor_aju],
        ])->assertOk();
        $this->assertTrue($auditToolRes->json('result.structured_data.success'));
        $this->assertTrue($auditToolRes->json('result.structured_data.compliance.valid'));
    }
}
