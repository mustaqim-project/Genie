<?php

namespace Tests\Feature;

use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\McpCredential;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\DocumentBC30Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Bc30ProductionReadinessTest extends TestCase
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
            'ceisa.api.webhook_secret' => 'prod-webhook-secret-bc30',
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
            ['code' => 'CL-PROD-BC30'],
            ['name' => 'PT PROD EKSPOR NUSANTARA', 'npwp' => '012345678901000', 'nib' => '9120001234567', 'address' => 'Jakarta Utara']
        );
    }

    public function test_all_bc30_web_urls_wizard_pdf_and_cross_doc_guard_succeed(): void
    {
        $this->actingAs($this->user);

        // 1. Index & Create with prefill (no hardcoded coffee dummy)
        $this->get(route('bc30.index'))->assertOk();
        $this->get(route('bc30.index', ['integration' => 'attention']))->assertOk();
        $this->get(route('bc30.create', ['hs_code' => '15111000', 'uraian' => 'CRUDE PALM OIL']))
            ->assertOk()
            ->assertSee('15111000')
            ->assertSee('CRUDE PALM OIL')
            ->assertDontSee('ROBUSTA COFFEE BEANS');

        // 2. Store valid BC 3.0 PEB (LCL / 0 container initially allowed)
        $storeRes = $this->post(route('bc30.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16200,
            'kode_valuta' => 'USD',
            'fob' => 25000,
            'freight' => 1200,
            'asuransi' => 150,
            'bruto' => 10500,
            'netto' => 10000,
            'buyer_nama' => 'ROTTERDAM COMMODITIES BV',
            'buyer_negara' => 'NL',
            'buyer_alamat' => 'Maasvlakte Plaza 10, Rotterdam',
            'invoice_no' => 'INV-EXP-30-001',
            'invoice_date' => '2026-11-20',
            'nama_sarana_pengangkut' => 'MV MAERSK JAVA',
            'nomor_voyage' => 'V.2611E',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'NLRTM',
            'pic_pembuat' => 'Budi Santoso',
            'telepon_pembuat' => '081234567890',
            'lokasi_siap_periksa' => 'Gudang Marunda Blok C',
            'tanggal_periksa' => '2026-11-25',
            'bank_kode' => 'BMRI',
            'bank_nama' => 'PT BANK MANDIRI (PERSERO) TBK',
            'barang' => [
                [
                    'hs_code' => '15111000',
                    'uraian' => 'CRUDE PALM OIL IN BULK',
                    'jumlah_kemasan' => 50,
                    'jenis_kemasan' => 'DR',
                    'fob' => 25000,
                    'netto' => 10000,
                    'tarif_bk' => 5,
                    'nilai_dana_sawit' => 2500000,
                ],
            ],
        ]);
        $storeRes->assertRedirect();

        $doc = CeisaDocument::where('jenis_dokumen', '30')
            ->where('nama_mitra_luar_negeri', 'ROTTERDAM COMMODITIES BV')
            ->latest('created_at')
            ->firstOrFail();
        $this->assertGreaterThan(0, (float) $doc->total_billing);

        // 3. Cross-doc guard: BC 2.0 ID must return 404 on BC 3.0 routes
        $bc20Doc = CeisaDocument::create([
            'nomor_aju' => '04032001234520261130999888',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'raw_payload' => ['kodeDokumen' => '20'],
        ]);
        $this->get(route('bc30.show', $bc20Doc->id))->assertNotFound();
        $this->get(route('bc30.edit', $bc20Doc->id))->assertNotFound();

        // 4. Show, Edit, Export JSON, PDF PEB
        $this->get(route('bc30.show', $doc->id))->assertOk()->assertSee($doc->nomor_aju);
        $this->get(route('bc30.edit', $doc->id))->assertOk()
            ->assertSee($doc->nomor_aju)
            ->assertSee('wizard-pdf-highlighter.js', false)
            ->assertSee('bc30PdfHighlightLayer', false)
            ->assertSee('togglePdfHighlight()', false);
        $this->get(route('bc30.export-json', $doc->id))->assertOk()->assertHeader('Content-Type', 'application/json; charset=utf-8');
        $this->get(route('pdf.peb', $doc->shipment->id))->assertOk();

        // 5. Upload wizard doc WITHOUT nomor_dokumen & tanggal_dokumen (regression check) + bundle + resync
        $pdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";
        $this->postJson(route('bc30.upload-wizard-document', $doc->id), [
            'file' => UploadedFile::fake()->createWithContent('PEB-PACKING.pdf', $pdfBytes),
            'kode_dokumen' => '217',
        ])->assertOk()->assertJsonPath('success', true);

        $this->postJson(route('bc30.upload-wizard-bundle', $doc->id), [
            'bundle_files' => [UploadedFile::fake()->createWithContent('INV-EXP-30-001.pdf', $pdfBytes)],
        ])->assertOk()->assertJsonPath('success', true);

        $this->postJson(route('bc30.resync-extraction', $doc->id))->assertOk()->assertJsonPath('success', true);

        // 6. Full 9-Stage Wizard Roundtrip Persistence (multi-row kemasan, 20ft+40ft kontainer, PKB, DHE, Barang-Dokumen, BK + Sawit)
        $wizardPayload = [
            'header' => [
                'kode_kantor' => '040300',
                'kode_jenis_ekspor' => '1',
                'kode_kategori_ekspor' => '1',
                'kode_cara_dagang' => '1',
                'kode_cara_bayar' => '1',
                'flag_curah' => '2',
                'flag_migas' => '2',
                'flag_barkir' => 'T',
                'pelabuhan_muat' => 'IDTPP',
                'pelabuhan_ekspor' => 'IDTPP',
                'pelabuhan_bongkar' => 'NLRTM',
            ],
            'entitas' => [
                'eksportir_jenis_identitas' => '6',
                'eksportir_status' => 'UMUM',
                'eksportir_nama' => 'PT PROD EKSPOR NUSANTARA',
                'eksportir_npwp' => '012345678901000',
                'eksportir_nib' => '9120001234567',
                'eksportir_alamat' => 'Jakarta Utara',
                'buyer_nama' => 'ROTTERDAM COMMODITIES BV',
                'buyer_negara' => 'NL',
                'buyer_alamat' => 'Rotterdam Port',
                'ppjk_npwp' => '022233344455000',
                'ppjk_nama' => 'PT AGUNG TRANS LOGISTICS',
                'ppjk_alamat' => 'Tanjung Priok',
            ],
            'dokumen' => [
                ['kodeDokumen' => '380', 'nomorDokumen' => 'INV-EXP-30-001', 'tanggalDokumen' => '2026-11-20'],
                ['kodeDokumen' => '217', 'nomorDokumen' => 'PL-EXP-30-001', 'tanggalDokumen' => '2026-11-20'],
            ],
            'pengangkut' => [
                'cara_angkut' => '1',
                'nama_sarana_pengangkut' => 'MV MAERSK JAVA',
                'voyage_no' => 'V.2611E',
                'bendera_sarana_pengangkut' => 'ID',
                'tanggal_ekspor' => '2026-11-28',
                'kode_tps' => 'KOJA',
            ],
            'kemasan' => [
                'bruto' => 11200,
                'netto' => 10000,
                'rows' => [
                    ['seri' => 1, 'jumlah' => 40, 'jenis' => 'DR', 'merk' => 'CPO-A'],
                    ['seri' => 2, 'jumlah' => 10, 'jenis' => 'IB', 'merk' => 'CPO-B'],
                ],
                'kontainer_rows' => [
                    ['seri' => 1, 'nomor' => 'MSKU1234567', 'ukuran' => '20', 'jenis' => '8', 'tipe' => '1'],
                    ['seri' => 2, 'nomor' => 'MSKU7654321', 'ukuran' => '40', 'jenis' => '8', 'tipe' => '1'],
                ],
            ],
            'kesiapan' => [
                'kode_jenis_gudang' => '2',
                'pic_pembuat' => 'Budi Santoso',
                'telepon_pembuat' => '081234567890',
                'lokasi_siap_periksa' => 'Gudang Marunda Blok C',
                'alamat_kesiapan' => 'Jl. Marunda No 8',
                'tanggal_periksa' => '2026-11-25',
            ],
            'transaksi' => [
                'kode_valuta' => 'USD',
                'ndbm_kurs' => 16200,
                'kode_incoterm' => 'FOB',
                'fob' => 25000,
                'freight' => 1200,
                'asuransi' => 150,
                'nilai_maklon' => 0,
                'bank_kode' => 'BBCA',
                'bank_nama' => 'PT BANK CENTRAL ASIA TBK',
            ],
            'barang' => [
                [
                    'hs_code' => '15111000',
                    'uraian' => 'CRUDE PALM OIL GRADE A',
                    'jumlah' => 10,
                    'satuan' => 'TNE',
                    'jumlah_kemasan' => 50,
                    'kemasan' => 'DR',
                    'netto' => 10000,
                    'fob' => 25000,
                    'tarif_bk' => 5,
                    'nilai_dana_sawit' => 2500000,
                    'daerah_asal' => '3171',
                    'pernyataan_lartas' => 'T',
                    'barang_dokumen' => [1, 2],
                ],
            ],
            'pernyataan' => [
                'nama_ttd' => 'Hendra Wijaya',
                'tanggal_ttd' => '2026-11-21',
                'kota_ttd' => 'Jakarta',
                'jabatan_ttd' => 'Kuasa Ekspor / PPJK',
            ],
        ];

        $this->putJson(route('bc30.update', $doc->id), ['wizard_payload' => $wizardPayload])
            ->assertOk()
            ->assertJsonPath('success', true);

        $fresh = $doc->fresh();
        $p = $fresh->raw_payload;
        $this->assertCount(2, $p['kemasan']);
        $this->assertCount(2, $p['kontainer']);
        $this->assertSame(1, $p['kesiapanBarang'][0]['jumlahContainer20'] ?? null);
        $this->assertSame(1, $p['kesiapanBarang'][0]['jumlahContainer40'] ?? null);
        $this->assertSame('BBCA', $p['bankDevisa'][0]['kodeBank'] ?? null);
        $this->assertCount(2, $p['barang'][0]['barangDokumen'] ?? []);
        $this->assertEquals(20250000, $p['header']['totalBkIdr'] ?? 0);
        $this->assertEquals(2500000, $p['header']['totalDanaSawitIdr'] ?? 0);
        $bkRow = collect($p['pungutan'] ?? [])->firstWhere('kodeJenisPungutan', 'BK');
        $this->assertEquals(20250000, $bkRow['dibayar'] ?? 0);
        $this->assertEquals(22750000, $fresh->total_billing);

        // 7. Compliance Check (GET & POST) + Schema Check + Submit + Reopen + Fetch NPE + Clone + Destroy
        $this->getJson(route('bc30.compliance-check', $fresh->id))->assertOk()->assertJsonPath('compliance.valid', true);
        $compPost = $this->postJson(route('bc30.compliance-check', $fresh->id))->assertOk()->assertJsonPath('compliance.valid', true);
        $this->assertGreaterThanOrEqual(90, $compPost->json('compliance.score'));
        $this->post(route('bc30.check-schema', $fresh->id))->assertRedirect();
        $this->assertTrue((bool) $fresh->fresh()->is_schema_valid);

        $this->post(route('bc30.submit', $fresh->id))->assertRedirect()->assertSessionHas('success');
        $this->assertSame('SUBMITTED', $fresh->fresh()->status);

        $this->post(route('bc30.reopen-draft', $fresh->id))->assertRedirect()->assertSessionHas('success');
        $this->assertSame('DRAFT', $fresh->fresh()->status);

        $this->post(route('bc30.submit', $fresh->id))->assertRedirect()->assertSessionHas('success');
        $this->post(route('bc30.check-status', $fresh->id))->assertRedirect()->assertSessionHas('success');
        $this->post(route('bc30.fetch-response', $fresh->id))->assertRedirect()->assertSessionHas('success');
        $this->assertSame('NPE', $fresh->fresh()->status);
        $this->assertNotEmpty($fresh->fresh()->nomor_sppb_npe);

        $this->post(route('bc30.clone', $fresh->id))->assertRedirect();
        $cloned = CeisaDocument::where('id', '!=', $fresh->id)
            ->where('jenis_dokumen', '30')
            ->where('status_description', 'like', "%{$fresh->nomor_aju}%")
            ->latest('created_at')
            ->firstOrFail();
        $this->delete(route('bc30.destroy', $cloned->id))->assertRedirect();
        $this->assertSoftDeleted('ceisa_documents', ['id' => $cloned->id]);
    }

    public function test_ceisa_bc30_integration_validation_idempotency_retry_timeout_auth_and_webhook(): void
    {
        $this->actingAs($this->user);

        // 1. Validation & Compliance Gate blocks invalid payload before hitting CEISA
        $badPayload = DocumentBC30Service::buildPayload([
            'nomor_aju' => '04033001234520261130000011',
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'fob' => 1000,
            'bruto' => 100,
            'netto' => 250, // invalid: netto > bruto
            'buyer_nama' => '',
            'buyer_negara' => '',
            'nama_sarana_pengangkut' => '',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'NLRTM',
            'barang' => [['posTarif' => '15111000', 'uraian' => 'CPO', 'fob' => 2000, 'netto' => 250]],
        ]);
        $badCompliance = DocumentBC30Service::validateCompliance($badPayload);
        $this->assertFalse($badCompliance['valid']);
        $this->assertLessThan(100, $badCompliance['score']);

        $doc = CeisaDocument::create([
            'nomor_aju' => '04033001234520261130000022',
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 5000,
            'total_bruto' => 1100,
            'total_netto' => 1000,
            'raw_payload' => DocumentBC30Service::buildPayload([
                'nomor_aju' => '04033001234520261130000022',
                'kode_kantor' => '040300',
                'ndbm_kurs' => 16000,
                'kode_valuta' => 'USD',
                'fob' => 5000,
                'bruto' => 1100,
                'netto' => 1000,
                'buyer_nama' => 'SINGAPORE TRADING PTE LTD',
                'buyer_negara' => 'SG',
                'eksportir_nama' => 'PT PROD EKSPOR NUSANTARA',
                'eksportir_npwp' => '012345678901000',
                'nama_sarana_pengangkut' => 'MV SINAR',
                'pelabuhan_muat' => 'IDTPP',
                'pelabuhan_bongkar' => 'SGSIN',
                'pic_pembuat' => 'Andi',
                'telepon_pembuat' => '081111111',
                'lokasi_siap_periksa' => 'TPS Koja',
                'tanggal_periksa' => '2026-11-28',
                'dokumen' => [
                    ['kodeDokumen' => '380', 'nomorDokumen' => 'INV-SG-01', 'tanggalDokumen' => '2026-11-20'],
                ],
                'barang' => [
                    ['posTarif' => '39076100', 'uraian' => 'PET RESIN', 'fob' => 5000, 'netto' => 1000, 'jumlahSatuan' => 1000, 'kodeSatuanBarang' => 'KGM'],
                ],
            ]),
        ]);
        $shipment = $doc->ensureShipment();

        // 2. Live HTTP simulation with Http::fake(): Timeout (504/Exception) -> SUBMISSION_PENDING_RETRY -> Safe Retry w/ 401 token refresh -> SUBMITTED
        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.base_url' => 'https://ceisa-fake.local',
            'ceisa.api.username' => 'ceisa_user',
            'ceisa.api.password' => 'ceisa_pass',
            'ceisa.api.api_key' => 'secret-api-key',
        ]);
        app(\App\Services\Ceisa\CeisaAuthService::class)->clearToken();

        $docSubmitAttempt = 0;
        Http::fake(function ($request) use (&$docSubmitAttempt) {
            $url = $request->url();
            if (str_contains($url, 'openapi-auth/user/login') || str_contains($url, 'openapi-auth/user/update-token') || str_contains($url, '/nle/oauth/token')) {
                return Http::response([
                    'status' => 'success',
                    'item' => ['access_token' => 'fresh-token-xyz', 'refresh_token' => 'rt-1', 'expires_in' => 3600],
                ], 200);
            }
            if (str_contains($url, '/document')) {
                $docSubmitAttempt++;
                if ($docSubmitAttempt === 1) {
                    return Http::response(['status' => 'error', 'message' => 'Gateway Timeout'], 504);
                }
                if ($docSubmitAttempt === 2) {
                    return Http::response(['status' => 'error', 'message' => 'Token Expired'], 401);
                }
                return Http::response([
                    'status' => 'OK',
                    'message' => 'Dokumen PEB Diterima',
                    'idHeader' => 'HDR-30-999',
                    'nomorDaftar' => '456789',
                    'tanggalDaftar' => '2026-11-30',
                ], 200);
            }
            return Http::response(['status' => 'OK'], 200);
        });

        /** @var CeisaDocumentService $docService */
        $docService = app(CeisaDocumentService::class);

        // Attempt 1 hits 504 -> marks SUBMISSION_PENDING_RETRY
        $res1 = $docService->submit($doc);
        $this->assertFalse($res1['success']);
        $this->assertSame('SUBMISSION_PENDING_RETRY', $doc->fresh()->status);

        // Retry via bc30.retry-submit -> attempt 2 returns 401, triggers refresh + attempt 3 returns 200!
        $this->post(route('bc30.retry-submit', $doc->id))->assertRedirect()->assertSessionHas('success');
        $doc->refresh();
        $this->assertSame('SUBMITTED', $doc->status);
        $this->assertSame('456789', $doc->nomor_daftar);

        // Idempotency guard blocks duplicate submission (409)
        $dupRes = $docService->submit($doc);
        $this->assertFalse($dupRes['success']);
        $this->assertSame(409, $dupRes['status_code']);
        $this->assertTrue((bool) ($dupRes['duplicate_blocked'] ?? false));

        // Reset back to mock mode for webhook + API H2H tests
        config(['ceisa.api.mock_mode' => true]);

        // 3. Signed NPE Webhook updates status=NPE and export shipment stage=NPE_ISSUED
        $this->postJson('/api/v1/ceisa/webhook', [
            'nomorAju' => $doc->nomor_aju,
            'status' => 'NPE',
            'jalur' => 'HIJAU',
            'dataRespon' => [
                [
                    'kodeRespon' => 'NPE',
                    'nomorRespon' => '00123/NPE/KPU.01/2026',
                    'tanggalRespon' => '2026-11-30',
                ],
            ],
        ], ['X-CEISA-Webhook-Secret' => 'prod-webhook-secret-bc30'])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('NPE', $doc->fresh()->status);
        $this->assertSame('NPE_ISSUED', $shipment->fresh()->status_tahap);

        // 4. CEISA H2H Submit BC 3.0 endpoint checks
        $h2hToken = 'ceisa_h2h_bc30_' . Str::random(32);
        McpCredential::create([
            'user_id' => $this->user->id,
            'name' => 'CEISA H2H BC30 Token',
            'provider_hint' => 'h2h',
            'scope_roles' => ['*'],
            'token_hash' => hash('sha256', $h2hToken),
            'expires_at' => now()->addDay(),
        ]);

        // Invalid netto > bruto returns 422
        $this->withToken($h2hToken)->postJson('/api/v1/ceisa/bc-30/submit', [
            'fob' => 1000,
            'bruto' => 100,
            'netto' => 300,
            'buyer_nama' => 'BAD WEIGHT',
            'buyer_negara' => 'SG',
            'invoice_no' => 'INV-BAD',
            'invoice_date' => '2026-11-20',
            'nama_sarana_pengangkut' => 'MV X',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'barang' => [['hs_code' => '39076100', 'uraian' => 'RESIN', 'fob' => 1000]],
        ])->assertStatus(422);

        // Valid H2H submit returns 200
        $h2hOk = $this->withToken($h2hToken)->postJson('/api/v1/ceisa/bc-30/submit', [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 8000,
            'bruto' => 1500,
            'netto' => 1400,
            'buyer_nama' => 'VALID BUYER SG',
            'buyer_negara' => 'SG',
            'invoice_no' => 'INV-H2H-BC30',
            'invoice_date' => '2026-11-20',
            'nama_sarana_pengangkut' => 'MV EXPORT',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'pic_pembuat' => 'Andi',
            'telepon_pembuat' => '08123456',
            'lokasi_siap_periksa' => 'TPS Priok',
            'tanggal_periksa' => '2026-11-28',
            'barang' => [['hs_code' => '39076100', 'uraian' => 'PET RESIN', 'fob' => 8000, 'netto' => 1400]],
        ])->assertOk()->assertJsonPath('success', true);

        $h2hAju = $h2hOk->json('nomor_aju');
        $log = CeisaApiLog::where('nomor_aju', $h2hAju)->latest()->firstOrFail();
        $this->assertSame('[REDACTED]', $log->request_header['Authorization'] ?? null);

        // Read-only mode propagates 403 success:false
        config(['ceisa.api.read_only' => true]);
        $this->withToken($h2hToken)->postJson('/api/v1/ceisa/bc-30/submit', [
            'fob' => 1000,
            'bruto' => 100,
            'netto' => 90,
            'buyer_nama' => 'X',
            'buyer_negara' => 'SG',
            'invoice_no' => 'INV',
            'invoice_date' => '2026-11-20',
            'nama_sarana_pengangkut' => 'MV',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'barang' => [['hs_code' => '39076100', 'uraian' => 'X', 'fob' => 1000]],
        ])->assertStatus(403)->assertJsonPath('success', false);
    }

    public function test_mobile_api_v1_and_mcp_tools_expose_real_bc30_data(): void
    {
        $payload = DocumentBC30Service::buildPayload([
            'nomor_aju' => '04033001234520261130000222',
            'kode_kantor' => '040300',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'fob' => 12000,
            'bruto' => 4500,
            'netto' => 4000,
            'buyer_nama' => 'BUYER JAPAN KK',
            'buyer_negara' => 'JP',
            'eksportir_nama' => 'PT PROD EKSPOR NUSANTARA',
            'eksportir_npwp' => '012345678901000',
            'nama_sarana_pengangkut' => 'MV TOKYO',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'JPYOK',
            'pic_pembuat' => 'Andi',
            'telepon_pembuat' => '08123456',
            'lokasi_siap_periksa' => 'TPS Priok',
            'tanggal_periksa' => '2026-11-28',
            'bank_kode' => 'BMRI',
            'bank_nama' => 'PT BANK MANDIRI (PERSERO) TBK',
            'dokumen' => [
                ['kodeDokumen' => '380', 'nomorDokumen' => 'INV-JP-222', 'tanggalDokumen' => '2026-11-20'],
            ],
            'kontainer' => [
                ['seriKontainer' => 1, 'nomorKontainer' => 'NYKU1234567', 'kodeUkuranKontainer' => '40', 'kodeJenisKontainer' => '8', 'kodeTipeKontainer' => '1'],
            ],
            'barang' => [
                ['posTarif' => '15111000', 'uraian' => 'CRUDE PALM OIL', 'fob' => 12000, 'netto' => 4000, 'tarifBk' => 5, 'nilaiDanaSawit' => 1200000],
            ],
        ]);

        $doc = CeisaDocument::create([
            'nomor_aju' => '04033001234520261130000222',
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Tanjung Priok',
            'status' => 'SUBMITTED',
            'nama_perusahaan_lokal' => 'PT PROD EKSPOR NUSANTARA',
            'nama_mitra_luar_negeri' => 'BUYER JAPAN KK',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 12000,
            'total_nilai_idr' => 192000000,
            'total_billing' => 10800000,
            'total_bruto' => 4500,
            'total_netto' => 4000,
            'raw_payload' => $payload,
        ]);
        $shipment = $doc->ensureShipment();

        // 1. Mobile API Auth & BC 3.0 Endpoints
        $loginRes = $this->postJson('/api/v1/mobile/auth/login', [
            'email' => $this->user->email,
            'password' => 'password',
            'device_name' => 'Android Pixel 9',
        ])->assertOk();
        $mobToken = $loginRes->json('access_token');

        $this->withToken($mobToken)->getJson('/api/v1/mobile/bc-30')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertSee($doc->nomor_aju)
            ->assertSee('BUYER JAPAN KK');

        $this->withToken($mobToken)->getJson("/api/v1/mobile/bc-30/{$doc->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.compliance.valid', true)
            ->assertJsonPath('data.bank_devisa.0.kodeBank', 'BMRI')
            ->assertJsonPath('data.kesiapan_barang.0.jumlahContainer40', 1);

        $this->withToken($mobToken)->getJson("/api/v1/mobile/shipments/{$shipment->id}")
            ->assertOk()
            ->assertJsonPath('data.bc30_compliance.valid', true);

        $this->withToken($mobToken)->postJson("/api/v1/mobile/bc-30/{$doc->id}/sync-status")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'NPE');

        // 2. MCP Tools Check
        $mcpToken = 'mcp_prod_bc30_' . Str::random(32);
        McpCredential::create([
            'user_id' => $this->user->id,
            'name' => 'MCP Prod BC30 Agent',
            'provider_hint' => 'antigravity',
            'scope_roles' => ['*'],
            'token_hash' => hash('sha256', $mcpToken),
            'expires_at' => now()->addDay(),
        ]);

        $this->withToken($mcpToken)->getJson('/api/mcp/tools')
            ->assertOk()
            ->assertSee('customs_audit_bc30');

        $auditToolRes = $this->withToken($mcpToken)->postJson('/api/mcp/execute', [
            'tool' => 'customs_audit_bc30',
            'arguments' => ['nomor_aju' => $doc->nomor_aju],
        ])->assertOk();

        $this->assertTrue($auditToolRes->json('result.structured_data.success'));
        $this->assertTrue($auditToolRes->json('result.structured_data.compliance.valid'));
        $sawitRow = collect($auditToolRes->json('result.structured_data.pungutan') ?? [])->firstWhere('kodeJenisPungutan', 'DANA_SAWIT');
        $this->assertEquals(1200000, $sawitRow['dibayar'] ?? 0);
    }

    public function test_bc30_wizard_auto_lartas_checklist_and_820_export_permit_compliance(): void
    {
        $perm = Permission::firstOrCreate(['code' => 'document.edit'], ['name' => 'document.edit', 'module' => 'document']);
        $viewPerm = Permission::firstOrCreate(['code' => 'document.view'], ['name' => 'document.view', 'module' => 'document']);
        $role = Role::where('code', 'R-SUPER-ADMIN')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$perm->id, $viewPerm->id]);
        $this->user->refresh();
        $this->actingAs($this->user);

        $payload = DocumentBC30Service::buildPayload([
            'nomor_aju' => '04033001234520261213009901',
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'fob' => 5000,
            'bruto' => 500,
            'netto' => 450,
            'buyer_nama' => 'Global Livestock Ltd',
            'buyer_negara' => 'SG',
            'nama_sarana_pengangkut' => 'MV EXPORT',
            'nomor_voy' => 'E1',
            'kode_pel_muat' => 'IDTPP',
            'kode_pel_tujuan' => 'SGSIN',
            'barang' => [
                [
                    'hs_code' => '01012100',
                    'uraian' => 'Kuda Bibit Murni',
                    'jumlah' => 2,
                    'satuan' => 'PCE',
                    'jumlah_kemasan' => 2,
                    'kemasan' => 'PK',
                    'netto' => 450,
                    'fob' => 5000,
                    'tarif_bk' => 0,
                    'pernyataan_lartas' => 'Y',
                ],
            ],
            'dokumen' => [
                ['kodeDokumen' => '380', 'nomorDokumen' => 'INV-E01', 'tanggalDokumen' => '2026-12-13'],
                ['kodeDokumen' => '705', 'nomorDokumen' => 'BL-E01', 'tanggalDokumen' => '2026-12-13'],
                ['kodeDokumen' => '820', 'nomorDokumen' => 'PE-HEWAN-2026', 'tanggalDokumen' => '2026-12-13'],
            ],
        ]);

        $comp = DocumentBC30Service::validateCompliance($payload);
        $this->assertFalse(collect($comp['warnings'] ?? [])->contains(fn ($w) => ($w['code'] ?? '') === 'LARTAS_DOC_MISSING'));

        $doc = CeisaDocument::create([
            'nomor_aju' => '04033001234520261213009902',
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'raw_payload' => $payload,
        ]);

        $res = $this->get(route('bc30.edit', $doc->id));
        $res->assertOk()
            ->assertViewHas('lartasRequirementsMap', function ($map) {
                $codes = collect($map['01012100']['required_documents'] ?? [])->pluck('kode_dokumen')->all();
                return !empty($map['01012100']['has_lartas']) && in_array('820', $codes, true);
            })
            ->assertSee('Persyaratan Dokumen Izin Lartas Ekspor (Otomatis dari HS Code)', false)
            ->assertSee('openLartasUploadModal', false);
    }
}
