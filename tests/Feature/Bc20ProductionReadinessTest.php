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
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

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

    public function test_hs_placeholder_upgrades_from_live_ceisa_api_with_actual_ppn_and_pph(): void
    {
        // Buat row placeholder seperti hasil import CSV BTKI 2022 (tanpa BM, default PPN 11 / PPh 2.5)
        \App\Models\HsCode::updateOrCreate(
            ['code' => '4421.91.70'],
            [
                'description' => 'Joss paper',
                'duty_bm' => null,
                'duty_ppn' => 11.0,
                'duty_pph' => 2.5,
                'duty_bk' => 0.0,
                'satuan' => 'PCE',
                'has_lartas' => false,
                'source' => 'DJBC_BTKI_2022_OFFICIAL',
            ]
        );

        // Mode Mock: tidak boleh menimpa row dengan mock 84713020
        $mockRes = app(\App\Services\Ceisa\CeisaHsCodeService::class)->getTariffAndLartas('4421.91.70');
        $this->assertTrue($mockRes['is_placeholder_rate']);
        $this->assertNull(app(\App\Services\Ceisa\CeisaBtkiTariffSyncService::class)->syncFromCeisaApi('4421.91.70'));

        // Mode Live: placeholder otomatis upgrade ke tarif CEISA OpenAPI (misal BM 15%, PPN 11%, PPh 7.5%)
        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.api_key' => 'test-key',
            'ceisa.api.username' => 'test-user',
            'ceisa.api.password' => 'test-pass',
            'ceisa.api.auth_url' => 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login',
            'ceisa.api.base_url' => 'https://apis-gw.beacukai.go.id/v2/openapi',
        ]);
        app(\App\Services\Ceisa\CeisaAuthService::class)->clearToken();

        \Illuminate\Support\Facades\Http::fake([
            'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login' => \Illuminate\Support\Facades\Http::response([
                'access_token' => 'live-fake-jwt-token',
            ], 200),
            'https://apis-gw.beacukai.go.id/v2/openapi/tarif-hs*' => \Illuminate\Support\Facades\Http::response([
                'data' => [
                    'posTarif' => '44219170',
                    'uraian' => 'Kertas sembahyang / Joss paper',
                    'bm' => ['persen' => 15.0],
                    'pajak' => [
                        'ppn' => ['persen' => 11.0],
                        'pphImpor' => ['denganApi' => 7.5],
                    ],
                    'satuan' => 'KGM',
                    'lartas' => ['flagLartas' => false, 'keterangan' => 'Bebas Lartas (Non-Lartas)'],
                ],
            ], 200),
        ]);

        $liveRes = app(\App\Services\Ceisa\CeisaHsCodeService::class)->getTariffAndLartas('4421.91.70');
        $this->assertTrue($liveRes['success']);
        $this->assertFalse($liveRes['is_placeholder_rate']);
        $this->assertSame('CEISA_OPENAPI', $liveRes['source']);
        $this->assertEquals(15.0, (float) $liveRes['bm']);
        $this->assertEquals(11.0, (float) $liveRes['ppn']);
        $this->assertEquals(7.5, (float) $liveRes['pph']);
        $this->assertSame('KGM', $liveRes['satuan']);

        $persisted = \App\Models\HsCode::where('code', '4421.91.70')->firstOrFail();
        $this->assertEquals(7.5, (float) $persisted->duty_pph);
        $this->assertSame('CEISA_OPENAPI', $persisted->source);
    }

    public function test_import_hs_tariffs_spreadsheet_updates_ppn_pph_and_reports_description_only_file(): void
    {
        $perm = Permission::firstOrCreate(['code' => 'setting.manage'], ['name' => 'setting.manage', 'module' => 'config']);
        $role = Role::where('code', 'R-SUPER-ADMIN')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$perm->id]);
        $this->user->refresh();
        $this->actingAs($this->user);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        // 1. File tanpa kolom tarif (seperti BTKI 2022 uraian saja)
        $descOnlyCsv = UploadedFile::fake()->createWithContent(
            'btki_uraian_only.csv',
            "No.,Pos Tarif / HS Code,Uraian Barang,Description of Goods\n1,3406.00.00,- Lilin,- Candles\n"
        );
        $this->post(route('config.import-hs-tariffs'), ['hs_file' => $descOnlyCsv])
            ->assertRedirect()
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'tidak memiliki kolom tarif BM/PPN/PPh'));

        // 2. File lengkap berisi BM, PPN, PPh, dan Lartas (misal dari INSW INTR)
        $withTariffCsv = UploadedFile::fake()->createWithContent(
            'insw_tariffs.csv',
            "Pos Tarif / HS Code,Uraian Barang,Bea Masuk,PPN,PPh,Satuan,Lartas\n3406.00.00,Lilin dan barang sejenis,20,11,10,KGM,Bebas Lartas\n"
        );
        $this->post(route('config.import-hs-tariffs'), ['hs_file' => $withTariffCsv])
            ->assertRedirect()
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'diperbarui nilai BM/PPN/PPh aktualnya'));

        $row = \App\Models\HsCode::where('code', '3406.00.00')->firstOrFail();
        $this->assertEquals(20.0, (float) $row->duty_bm);
        $this->assertEquals(11.0, (float) $row->duty_ppn);
        $this->assertEquals(10.0, (float) $row->duty_pph);
        $this->assertSame('KGM', $row->satuan);
        $this->assertSame('INSW_CEISA_IMPORT', $row->source);
    }

    public function test_bc20_index_survives_malformed_payloads_null_totals_and_skips_remote_api(): void
    {
        $client = \App\Models\Client::create([
            'code' => 'CLI-IDX-SAFE',
            'name' => 'PT Safe Index Test',
            'npwp' => '01.234.567.8-999.000',
            'address' => 'Jakarta',
            'is_active' => true,
        ]);

        // Dokumen dengan raw_payload malformasi (string pada 'barang'), serta HS belum ada di tabel hs_codes
        $doc1 = \App\Models\CeisaDocument::create([
            'nomor_aju' => '04032001234520261204008801',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'total_nilai' => 0,
            'total_nilai_idr' => 0,
            'raw_payload' => [
                'barang' => 'malformed_string_instead_of_array',
            ],
        ]);

        $this->actingAs($this->user);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        // Verifikasi view bc20.index aman walau objek memiliki atribut total_nilai = null
        $docNullView = clone $doc1;
        $docNullView->total_nilai = null;
        $docNullView->total_nilai_idr = null;
        $rendered = view('bc20.index', [
            'documents' => new \Illuminate\Pagination\LengthAwarePaginator([$docNullView], 1, 10),
            'stats' => ['total' => 1, 'draft' => 1, 'billing' => 0, 'sppb' => 0, 'lartas_docs' => 0, 'lartas_products' => 0, 'non_lartas_docs' => 1],
            'clients' => collect(),
            'vendors' => collect(),
        ])->render();
        $this->assertStringContainsString('04032001234520261204008801', $rendered);

        $doc2 = \App\Models\CeisaDocument::create([
            'nomor_aju' => '04032001234520261204008802',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'raw_payload' => [
                'barang' => [
                    ['posTarif' => '99999999', 'uraian' => 'UNKNOWN HS ITEM'],
                ],
            ],
        ]);

        \App\Models\Shipment::create([
            'project_no' => 'SHP-IDX-SAFE-01',
            'nomor_bl_awb' => 'BL-SAFE-01',
            'client_id' => $client->id,
            'ceisa_document_id' => $doc2->id,
            'type' => 'IMPORT',
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'DRAFT',
            'portal_token' => 'bad token with spaces',
        ]);

        // Pastikan halaman index tidak memanggil remote CEISA API walau mode live aktif
        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.base_url' => 'https://apis-gw.beacukai.go.id/v2/openapi',
        ]);
        \Illuminate\Support\Facades\Http::fake();

        $response = $this->actingAs($this->user)->get(route('bc20.index'));
        $response->assertOk();
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_missing_lartas_does_not_default_to_bebas_lartas_and_config_ui_distinguishes_unverified(): void
    {
        // 1. normalizeCeisaTarifPayload tanpa field lartas -> has_lartas = null (bukan Bebas Lartas)
        $noLartasPayload = \App\Services\Ceisa\CeisaBtkiTariffSyncService::normalizeCeisaTarifPayload([
            'data' => [
                'posTarif' => '01012100',
                'uraian' => 'Kuda bibit murni',
                'bm' => 0,
                'ppn' => 11,
                'pph' => 2.5,
            ],
        ], '01012100');
        $this->assertNotNull($noLartasPayload);
        $this->assertNull($noLartasPayload['has_lartas']);
        $this->assertNull($noLartasPayload['lartas_desc']);

        // 2. normalizeCeisaTarifPayload dengan flagLartas = 'T' -> false, 'Bebas Lartas (Non-Lartas)'
        $explicitNonLartas = \App\Services\Ceisa\CeisaBtkiTariffSyncService::normalizeCeisaTarifPayload([
            'data' => [
                'posTarif' => '84306900',
                'bm' => 0,
                'lartas' => ['flagLartas' => 'T'],
            ],
        ], '84306900');
        $this->assertFalse($explicitNonLartas['has_lartas']);
        $this->assertSame('Bebas Lartas (Non-Lartas)', $explicitNonLartas['lartas_desc']);

        // 3. Import CSV tanpa kolom Lartas tidak menandai Bebas Lartas
        $perm = Permission::firstOrCreate(['code' => 'setting.manage'], ['name' => 'setting.manage', 'module' => 'config']);
        $docPerm = Permission::firstOrCreate(['code' => 'document.view'], ['name' => 'document.view', 'module' => 'document']);
        $role = Role::where('code', 'R-SUPER-ADMIN')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$perm->id, $docPerm->id]);
        $this->user->refresh();
        $this->actingAs($this->user);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        $noLartasColCsv = UploadedFile::fake()->createWithContent(
            'tariffs_no_lartas.csv',
            "Pos Tarif / HS Code,Uraian Barang,Bea Masuk,PPN,PPh\n0102.21.00,Sapi bibit murni,0,11,2.5\n"
        );
        $this->post(route('config.import-hs-tariffs'), ['hs_file' => $noLartasColCsv])->assertRedirect();

        $unverified = \App\Models\HsCode::where('code', '0102.21.00')->firstOrFail();
        $this->assertFalse((bool) $unverified->has_lartas);
        $this->assertNull($unverified->lartas_desc);

        // 4. Import CSV dengan "Bebas Lartas" -> has_lartas = false & lartas_desc terisi
        $explicitNonLartasCsv = UploadedFile::fake()->createWithContent(
            'tariffs_explicit_non_lartas.csv',
            "Pos Tarif / HS Code,Uraian Barang,Bea Masuk,PPN,PPh,Lartas\n0102.29.00,Sapi lainnya,5,11,2.5,Bebas Lartas\n"
        );
        $this->post(route('config.import-hs-tariffs'), ['hs_file' => $explicitNonLartasCsv])->assertRedirect();

        $verifiedNonLartas = \App\Models\HsCode::where('code', '0102.29.00')->firstOrFail();
        $this->assertFalse((bool) $verifiedNonLartas->has_lartas);
        $this->assertSame('Bebas Lartas (Non-Lartas)', $verifiedNonLartas->lartas_desc);

        // 5. CeisaHsCodeService menandai unverified dengan keterangan belum terverifikasi
        $hsServiceRes = app(\App\Services\Ceisa\CeisaHsCodeService::class)->getTariffAndLartas('0102.21.00', false);
        $this->assertFalse($hsServiceRes['lartas_verified']);
        $this->assertStringContainsString('Belum Terverifikasi', $hsServiceRes['lartas']);

        // 6. Halaman /config dengan filter unverified menampilkan BELUM VERIFIKASI
        $this->get(route('config.index', ['lartas_filter' => 'unverified']))
            ->assertOk()
            ->assertSee('0102.21.00')
            ->assertSee('BELUM VERIFIKASI')
            ->assertDontSee('0102.29.00');
    }

    public function test_official_ceisa_v2_tarif_hs_schema_reverify_and_insw_json_import(): void
    {
        $perm = Permission::firstOrCreate(['code' => 'setting.manage'], ['name' => 'setting.manage', 'module' => 'config']);
        $docPerm = Permission::firstOrCreate(['code' => 'document.view'], ['name' => 'document.view', 'module' => 'document']);
        $role = Role::where('code', 'R-SUPER-ADMIN')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$perm->id, $docPerm->id]);
        $this->user->refresh();
        $this->actingAs($this->user);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        // 1. Seed 1 legacy curated BTKI 2022 code (DJBC_BTKI_2022) and verify reverifyAll hits official CEISA v2 endpoint with kodeHs + tanggal
        $legacy = \App\Models\HsCode::updateOrCreate(
            ['code' => '8427.90.00'],
            [
                'description' => 'Hand Pallet Truck Manual',
                'duty_bm' => 0.0,
                'duty_ppn' => 11.0,
                'duty_pph' => 2.5,
                'duty_bk' => 0.0,
                'satuan' => 'UNT',
                'has_lartas' => false,
                'lartas_desc' => 'Bebas Lartas (Non-Lartas)',
                'source' => 'DJBC_BTKI_2022',
            ]
        );
        \Illuminate\Support\Facades\DB::table('hs_codes')
            ->where('id', $legacy->id)
            ->update(['updated_at' => now()->subDays(30)]);

        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.api_key' => 'test-key',
            'ceisa.api.username' => 'test-user',
            'ceisa.api.password' => 'test-pass',
            'ceisa.api.auth_url' => 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login',
            'ceisa.api.base_url' => 'https://apis-gw.beacukai.go.id/v2/openapi',
        ]);
        app(\App\Services\Ceisa\CeisaAuthService::class)->clearToken();

        \Illuminate\Support\Facades\Http::fake([
            'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login' => \Illuminate\Support\Facades\Http::response([
                'access_token' => 'live-fake-jwt-token',
            ], 200),
            'https://apis-gw.beacukai.go.id/v2/openapi/tarif-hs*' => \Illuminate\Support\Facades\Http::response([
                'status' => 'OK',
                'message' => 'success',
                'posTarif' => [
                    ['kodeHs' => '84279000', 'kodeFasilitas' => '00', 'kodeSatuan' => 'UNT', 'kodeJenisTarif' => '1', 'kodeJenisPungutan' => 'BM', 'tarif' => 5],
                    ['kodeHs' => '84279000', 'kodeFasilitas' => '00', 'kodeSatuan' => 'UNT', 'kodeJenisTarif' => '1', 'kodeJenisPungutan' => 'PPN', 'tarif' => 12],
                    ['kodeHs' => '84279000', 'kodeFasilitas' => 'API', 'kodeSatuan' => 'UNT', 'kodeJenisTarif' => '1', 'kodeJenisPungutan' => 'PPH', 'tarif' => 2.5],
                ],
            ], 200),
        ]);

        $syncRes = app(\App\Services\Ceisa\CeisaBtkiTariffSyncService::class)->syncPendingFromCeisaApi(10, [], true);
        $this->assertTrue($syncRes['success']);
        $this->assertSame(1, $syncRes['synced']);
        // Pastikan posTarif kodeHs 84279000 tidak menimpa kode HS lain
        $this->assertNull(\App\Services\Ceisa\CeisaBtkiTariffSyncService::normalizeCeisaTarifPayload([
            'posTarif' => [
                ['kodeHs' => '84279000', 'kodeJenisPungutan' => 'BM', 'tarif' => 5],
            ],
        ], '01012100'));

        \Illuminate\Support\Facades\Http::assertSent(function ($request) {
            $url = $request->url();
            return str_contains($url, '/tarif-hs')
                && str_contains($url, 'kodeHs=84279000')
                && str_contains($url, 'tanggal=' . now()->format('Y-m-d'));
        });

        $legacy->refresh();
        $this->assertEquals(5.0, (float) $legacy->duty_bm);
        $this->assertEquals(12.0, (float) $legacy->duty_ppn);
        $this->assertSame('CEISA_OPENAPI', $legacy->source);
        // Existing lartas_desc is preserved since CEISA /tarif-hs does not return Lartas
        $this->assertSame('Bebas Lartas (Non-Lartas)', $legacy->lartas_desc);

        // 2. Import INSW detail-komoditas JSON (Non-Lartas 98104020 + Lartas 01012100) via POST /config/import-insw-json
        $inswPayload = json_encode([
            [
                'code' => '01',
                'message' => 'Sukses',
                'data' => [
                    'uraianBarang' => [
                        'id' => [
                            ['label' => 'BAB 98', 'value' => 'Ketentuan Khusus untuk Kepentingan Nasional'],
                            ['label' => '9810', 'value' => 'Komponen kapal dari Bab 90.'],
                            ['label' => '98104020', 'value' => '- - Sistem pendeteksi gas otomatis di kapal'],
                        ],
                        'en' => [
                            ['label' => '98104020', 'value' => '- - Gas detection system operated automatically in vessel'],
                        ],
                    ],
                    'informasiTarif' => [
                        ['label' => 'BM MFN (Most Favoured Nation)', 'value' => '0.00%  '],
                        ['label' => 'PPN', 'value' => '12.00%  '],
                        ['label' => 'PPH', 'value' => '2.50%  (API)'],
                        ['label' => 'PPH', 'value' => '7.50%  (NON-API)'],
                        ['label' => 'BK', 'value' => 'N/A'],
                    ],
                    'regulasiImporBorder' => new \stdClass(),
                    'regulasiImporPostborder' => new \stdClass(),
                    'regulasiEkspor' => new \stdClass(),
                    'satuanBarang' => new \stdClass(),
                ],
            ],
            [
                'code' => '01',
                'message' => 'Sukses',
                'data' => [
                    'uraianBarang' => [
                        'id' => [
                            ['label' => 'BAB 01', 'value' => 'Binatang hidup'],
                            ['label' => '0101', 'value' => 'Kuda hidup'],
                            ['label' => '01012100', 'value' => '- - Bibit'],
                        ],
                        'en' => [
                            ['label' => '01012100', 'value' => '- - Pure-bred breeding animals'],
                        ],
                    ],
                    'informasiTarif' => [
                        ['label' => 'BM MFN (Most Favoured Nation)', 'value' => '0.00%  '],
                        ['label' => 'PPN', 'value' => '0.00%  '],
                        ['label' => 'PPH', 'value' => '2.50%  (API)'],
                        ['label' => 'BK', 'value' => 'N/A'],
                    ],
                    'regulasiImporBorder' => [
                        '20' => [
                            ['kd_ijin' => '943', 'nm_ijin' => 'Karantina Hewan (KH.5, KH.7)', 'no_peraturan' => 'PP 82 Tahun 2000'],
                        ],
                    ],
                    'regulasiImporPostborder' => [
                        '20' => [
                            ['kd_ijin' => '959', 'nm_ijin' => 'PI Hewan dan Produk Hewan', 'no_peraturan' => 'Permendag Nomor 16 Tahun 2025 jo. 18 Tahun 2026'],
                        ],
                    ],
                    'regulasiEkspor' => new \stdClass(),
                    'satuanBarang' => ['I' => [['kd_satuan' => 'PCE']]],
                ],
            ],
        ]);

        $this->post(route('config.import-insw-json'), ['insw_json' => $inswPayload])
            ->assertRedirect()
            ->assertSessionHas('success');

        $hs9810 = \App\Models\HsCode::where('code', '9810.40.20')->firstOrFail();
        $this->assertFalse((bool) $hs9810->has_lartas);
        $this->assertEquals(12.0, (float) $hs9810->duty_ppn);
        $this->assertSame('INSW_INTR_VERIFIED', $hs9810->source);

        $hs0101 = \App\Models\HsCode::where('code', '0101.21.00')->firstOrFail();
        $this->assertTrue((bool) $hs0101->has_lartas);
        $this->assertEquals(0.0, (float) $hs0101->duty_ppn);
        $this->assertSame('INSW_INTR_VERIFIED', $hs0101->source);
        $this->assertSame(2, \App\Models\HsRegulation::where('hs_from', '01012100')->count());

        // 3. Manual verification endpoint PUT /config/hs-codes/{id}/verify & filter verified_insw
        $this->put(route('config.hs-codes.verify', $legacy->id), [
            'duty_bm' => 5,
            'duty_ppn' => 12,
            'duty_pph' => 2.5,
            'duty_bk' => 0,
            'satuan' => 'UNT',
            'has_lartas' => 0,
            'lartas_desc' => 'Bebas Lartas (Non-Lartas) — Terverifikasi INSW INTR',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('INSW_INTR_VERIFIED', $legacy->fresh()->source);

        $this->get(route('config.index', ['lartas_filter' => 'verified_insw']))
            ->assertOk()
            ->assertSee('9810.40.20')
            ->assertSee('0101.21.00');
    }

    public function test_bc20_wizard_auto_lartas_checklist_and_2026_permit_codes_compliance(): void
    {
        $perm = Permission::firstOrCreate(['code' => 'document.edit'], ['name' => 'document.edit', 'module' => 'document']);
        $viewPerm = Permission::firstOrCreate(['code' => 'document.view'], ['name' => 'document.view', 'module' => 'document']);
        $role = Role::where('code', 'R-SUPER-ADMIN')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$perm->id, $viewPerm->id]);
        $this->user->refresh();
        $this->actingAs($this->user);

        // 1. validateCompliance membersihkan LARTAS_DOC_MISSING saat kode izin 2026 (959 / 958 / 956 / 800) dilampirkan
        $basePayload = \App\Services\Ceisa\DocumentBC20Service::buildPayload([
            'nomor_aju' => '04032001234520261213009901',
            'kode_kantor' => '040300',
            'cif' => 1000,
            'bruto' => 10,
            'netto' => 8,
            'ndbm_kurs' => 16000,
            'importir_nama' => 'PT Test Impor',
            'importir_npwp' => '012345678012000',
            'supplier_nama' => 'Shenzhen Mobile Co',
            'supplier_negara' => 'CN',
            'nama_sarana_pengangkut' => 'MV TEST',
            'nomor_voy' => 'V1',
            'kode_pel_muat' => 'CNYTN',
            'kode_pel_tujuan' => 'IDTPP',
            'kode_tps' => 'TPS1',
            'barang' => [
                [
                    'hs_code' => '85171300',
                    'uraian' => 'Smartphone 5G',
                    'jumlah_satuan' => 10,
                    'satuan' => 'NIU',
                    'jumlah_kemasan' => 1,
                    'kemasan' => 'CT',
                    'netto' => 8,
                    'cif' => 1000,
                    'tarif_bm' => 0,
                    'tarif_ppn' => 12,
                    'tarif_pph' => 10,
                    'pernyataan_lartas' => 'Y',
                ],
            ],
            'dokumen' => [
                ['kodeDokumen' => '380', 'nomorDokumen' => 'INV-01', 'tanggalDokumen' => '2026-12-13'],
                ['kodeDokumen' => '705', 'nomorDokumen' => 'BL-01', 'tanggalDokumen' => '2026-12-13'],
                ['kodeDokumen' => '959', 'nomorDokumen' => 'PI-HKT-2026', 'tanggalDokumen' => '2026-12-13'],
            ],
        ]);
        $comp = \App\Services\Ceisa\DocumentBC20Service::validateCompliance($basePayload);
        $this->assertFalse(collect($comp['warnings'] ?? [])->contains(fn ($w) => ($w['code'] ?? '') === 'LARTAS_DOC_MISSING'));

        // 2. Halaman edit BC 2.0 memuat lartasRequirementsMap untuk 85171300 (956, 959, 958, 800) + panel auto-checklist
        $doc = \App\Models\CeisaDocument::create([
            'nomor_aju' => '04032001234520261213009902',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'raw_payload' => $basePayload,
        ]);

        $res = $this->get(route('bc20.edit', $doc->id));
        $res->assertOk()
            ->assertViewHas('lartasRequirementsMap', function ($map) {
                $codes = collect($map['85171300']['required_documents'] ?? [])->pluck('kode_dokumen')->all();
                return !empty($map['85171300']['has_lartas'])
                    && in_array('959', $codes, true)
                    && in_array('958', $codes, true)
                    && in_array('956', $codes, true)
                    && in_array('800', $codes, true);
            })
            ->assertSee('Persyaratan Dokumen Izin Lartas (Otomatis dari HS Code)', false)
            ->assertSee('openLartasUploadModal', false);
    }
}
