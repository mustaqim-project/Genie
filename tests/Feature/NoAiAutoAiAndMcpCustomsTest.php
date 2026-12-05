<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Mcp\Support\McpAuthorizationAndRpcService;
use App\Domain\Mcp\Tools\McpToolRegistry;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientHsCode;
use App\Models\HsCode;
use App\Models\ImportBatch;
use App\Models\ImportDocument;
use App\Models\ImportField;
use App\Models\ImportFile;
use App\Models\ImportItem;
use App\Models\McpCredential;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Ai\OpenAiCustomsService;
use App\Services\Shipment\BatchImportService;
use App\Services\Shipment\DocumentExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NoAiAutoAiAndMcpCustomsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();

        HsCode::updateOrCreate(['code' => '8430.69.00'], [
            'description' => 'Hydraulic breaker rock hammer earth moving machinery',
            'duty_bm' => 5.0,
            'duty_ppn' => 11.0,
            'duty_pph' => 2.5,
            'satuan' => 'SET',
            'is_active' => true,
        ]);

        HsCode::updateOrCreate(['code' => '8413.60.90'], [
            'description' => 'Hydraulic rotary positive displacement gear pump unit',
            'duty_bm' => 5.0,
            'duty_ppn' => 11.0,
            'duty_pph' => 2.5,
            'satuan' => 'UNIT',
            'is_active' => true,
        ]);
    }

    public function test_no_ai_image_preprocessing_and_wrapped_unnumbered_multispace_extraction(): void
    {
        $service = app(DocumentExtractionService::class);

        // 1. Verifikasi preprocessImageForOcr memperbesar gambar resolusi rendah menjadi PNG grayscale >= 1600px
        if (extension_loaded('gd')) {
            $tmpImg = tempnam(sys_get_temp_dir(), 'genie_pre_') . '.png';
            $im = imagecreatetruecolor(800, 500);
            $white = imagecolorallocate($im, 255, 255, 255);
            $black = imagecolorallocate($im, 15, 15, 15);
            imagefilledrectangle($im, 0, 0, 799, 499, $white);
            imagestring($im, 5, 40, 40, 'INVOICE NO INV-OCR-2026', $black);
            imagepng($im, $tmpImg);
            imagedestroy($im);

            $ref = new \ReflectionMethod($service, 'preprocessImageForOcr');
            $ref->setAccessible(true);
            $processedPath = $ref->invoke($service, $tmpImg);

            try {
                $this->assertNotNull($processedPath);
                $this->assertFileExists($processedPath);
                $info = getimagesize($processedPath);
                $this->assertIsArray($info);
                $this->assertGreaterThanOrEqual(1600, $info[0]);
                $this->assertSame('image/png', $info['mime']);
            } finally {
                @unlink($tmpImg);
                if ($processedPath && is_file($processedPath)) {
                    @unlink($processedPath);
                }
            }
        }

        // 2. Wrapped 4 baris + HS Code baris bawah + baris Invoice tanpa nomor + tabel pdftotext multi-spasi
        $invoiceText = implode("\n", [
            'BILL OF LADING',
            'B/L NO: OOLU99887766',
            'CONTAINER NO: MSKU1234567',
            'PORT OF LOADING: CNYTN',
            'PORT OF DISCHARGE: IDTPP',
            'COMMERCIAL INVOICE',
            'INVOICE NO: INV-NOAI-2026',
            'DATE: 2026-12-01',
            'HYDRAULIC BREAKER DYB800',
            'HEAVY DUTY EXCAVATOR ATTACHMENT',
            'WITH NITROGEN CHARGING KIT',
            'HS CODE: 8430.69.00   4 SET   USD 8,000.00   USD 32,000.00',
            'HYDRAULIC PUMP ASSEMBLY HIGH PRESSURE    2 UNIT    USD 1,500.00    USD 3,000.00',
            'TOTAL AMOUNT: USD 35,000.00',
            'PACKING LIST',
            'HYDRAULIC BREAKER DYB800 4 SET 1200.00 1350.00 4.50',
            'HYDRAULIC PUMP ASSEMBLY HIGH PRESSURE 2 UNIT 180.00 200.00 0.80',
            'TOTAL PACKAGES: 6 SET',
            'GROSS WEIGHT: 1,550.00 KGS',
            'NET WEIGHT: 1,380.00 KGS',
        ]);

        $file = UploadedFile::fake()->createWithContent('bundle_no_ai.txt', $invoiceText);
        $res = $service->extractFromDocumentsAuto([$file], null, null, false, 'IMPORT');

        $this->assertSame('RULE_ENGINE_NO_AI', $res['extraction_mode'] ?? null);
        $this->assertSame('OOLU99887766', $res['bl_number'] ?? null);
        $this->assertSame('INV-NOAI-2026', $res['invoice_number'] ?? null);
        $this->assertSame('CNYTN', $res['port_of_loading'] ?? null);
        $this->assertSame('IDTPP', $res['port_of_discharge'] ?? null);
        $this->assertGreaterThanOrEqual(2, count($res['items'] ?? []));
        $this->assertSame('8430.69.00', $res['items'][0]['kode_hs'] ?? null);
        $this->assertEquals(32000.0, (float) ($res['items'][0]['nilai_fob'] ?? 0));

        // 3. Offline parsePackingListText() tanpa API Key
        config(['ai.endpoint' => '', 'ai.api_key' => '']);
        $plResult = $service->parsePackingListText(
            "1. HYDRAULIC BREAKER DYB800 4 SET NW 1200 KGS GW 1350 KGS USD 32000\n2. HYDRAULIC PUMP ASSEMBLY 2 UNIT NW 180 KGS GW 200 KGS USD 3000",
            'IMPORT_BC20',
            null,
            false
        );

        $this->assertTrue($plResult['success'] ?? false);
        $this->assertSame('RULE_ENGINE_NO_AI', $plResult['extraction_mode'] ?? null);
        $this->assertCount(2, $plResult['items'] ?? []);
        $this->assertSame('8412.21.00', $plResult['items'][0]['kode_hs'] ?? null);

        // 4. BatchImportService offline extractDocumentFields menggunakan Rule Engine penuh
        $batch = ImportBatch::create([
            'batch_no' => 'B-NOAI-001',
            'uploaded_by_id' => $this->admin->id,
            'type' => 'IMPORT',
            'status' => 'PROCESSING',
            'total_files' => 1,
        ]);
        $importFile = ImportFile::create([
            'batch_id' => $batch->id,
            'original_name' => 'ci_pl.txt',
            'file_path' => 'imports/ci_pl.txt',
            'file_hash' => hash('sha256', $invoiceText),
            'mime_type' => 'text/plain',
            'file_size_kb' => max(1, (int) ceil(strlen($invoiceText) / 1024)),
            'status' => 'EXTRACTED',
        ]);
        $importDoc = ImportDocument::create([
            'file_id' => $importFile->id,
            'batch_id' => $batch->id,
            'document_type' => 'COMMERCIAL_INVOICE',
            'language' => 'EN',
            'review_status' => 'NEEDS_REVIEW',
        ]);

        $batchService = app(BatchImportService::class);
        $extractRef = new \ReflectionMethod($batchService, 'extractDocumentFields');
        $extractRef->setAccessible(true);
        $extractRef->invoke($batchService, $importDoc, $invoiceText, 'COMMERCIAL_INVOICE');

        $fieldKeys = ImportField::where('document_id', $importDoc->id)->pluck('original_value', 'field_key')->all();
        $this->assertSame('OOLU99887766', $fieldKeys['nomor_bl_awb'] ?? null);
        $this->assertSame('INV-NOAI-2026', $fieldKeys['nomor_invoice'] ?? null);
        $this->assertSame('MSKU1234567', $fieldKeys['nomor_kontainer'] ?? null);
        $this->assertSame('CNYTN', $fieldKeys['pol'] ?? null);
        $this->assertSame('IDTPP', $fieldKeys['pod'] ?? null);
        $this->assertGreaterThanOrEqual(2, ImportItem::where('document_id', $importDoc->id)->count());
    }

    public function test_smart_auto_ai_availability_activation_fallback_and_fail_closed_preservation(): void
    {
        // 1. Belum ada API key => tidak tersedia
        config(['ai.endpoint' => 'https://api.openai.com/v1', 'ai.api_key' => '', 'ai.enabled' => true]);
        $this->assertFalse(app(OpenAiCustomsService::class)->isAvailable());

        $service = app(DocumentExtractionService::class);
        $offlineAuto = $service->parsePackingListText('1. HYDRAULIC BREAKER 4 SET USD 32000', 'IMPORT_BC20', null, 'auto');
        $this->assertTrue($offlineAuto['success'] ?? false);
        $this->assertSame('RULE_ENGINE_NO_AI', $offlineAuto['extraction_mode'] ?? null);

        // 2. Endpoint SSRF diblokir meski ada key
        config(['ai.endpoint' => 'http://127.0.0.1:8080/v1', 'ai.api_key' => 'sk-test-key', 'ai.enabled' => true]);
        $this->assertFalse(app(OpenAiCustomsService::class)->isAvailable());

        // 3. Dinonaktifkan via SystemSetting ai_enabled=0
        config(['ai.endpoint' => 'https://api.openai.com/v1', 'ai.api_key' => 'sk-test-key', 'ai.enabled' => true]);
        SystemSetting::set('ai_enabled', '0', 'ai');
        SystemSetting::loadIntoConfig();
        $this->assertFalse(app(OpenAiCustomsService::class)->isAvailable());

        // 4. Diaktifkan kembali => available = true; HTTP 200 => pakai AI; HTTP 500 => fallback ke Rule Engine jika mode auto
        SystemSetting::set('ai_enabled', '1', 'ai');
        SystemSetting::set('ai_auto_enable', '1', 'ai');
        SystemSetting::loadIntoConfig();
        $this->assertTrue(app(OpenAiCustomsService::class)->isAvailable());

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'recommendation' => 'PIB',
                                'detected_type' => 'IMPORT',
                                'direction' => 'IMPORT_BC20',
                                'items' => [[
                                    'nomor_urut' => 1,
                                    'uraian_barang' => 'HYDRAULIC BREAKER DYB800',
                                    'kode_hs' => '8430.69.00',
                                    'jumlah_kemasan' => 4,
                                    'jenis_kemasan' => 'SET',
                                    'jumlah_satuan' => 4,
                                    'satuan_barang' => 'SET',
                                    'berat_bruto' => 1350,
                                    'berat_netto' => 1200,
                                    'nilai_fob' => 32000,
                                ]],
                            ]),
                        ],
                    ]],
                ], 200)
                ->push(['error' => ['message' => 'Upstream gateway overloaded']], 500)
                ->push(['error' => ['message' => 'Upstream gateway overloaded']], 500),
        ]);

        // Auto mode + AI 200 => AI_HYBRID
        $aiOk = $service->parsePackingListText('1. HYDRAULIC BREAKER 4 SET USD 32000', 'IMPORT_BC20', null, 'auto');
        $this->assertTrue($aiOk['success'] ?? false);
        $this->assertSame('AI_HYBRID', $aiOk['extraction_mode'] ?? null);

        // Auto mode + AI 500 => Fallback aman ke RULE_ENGINE_NO_AI + ai_warning
        $autoFallback = $service->parsePackingListText('1. HYDRAULIC BREAKER 4 SET USD 32000', 'IMPORT_BC20', null, 'auto');
        $this->assertTrue($autoFallback['success'] ?? false);
        $this->assertSame('RULE_ENGINE_NO_AI', $autoFallback['extraction_mode'] ?? null);
        $this->assertNotEmpty($autoFallback['ai_warning'] ?? null);

        // Forced mode (useAi=true) + AI 500 => Tetap fail-closed
        $forcedFail = $service->parsePackingListText('1. HYDRAULIC BREAKER 4 SET USD 32000', 'IMPORT_BC20', null, true);
        $this->assertFalse($forcedFail['success'] ?? true);

        // 5. SystemSettingsManageTool action=ai_status via MCP
        $token = McpCredential::generateToken($this->admin, 'AI Status MCP', ['*'])['token'];
        $this->withToken($token)
            ->postJson('/api/mcp/execute', [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'system_settings_manage',
                    'arguments' => ['action' => 'ai_status'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.ai_status.available', true);
    }

    public function test_mcp_full_pib_bc20_and_peb_bc30_lifecycle_dual_gate_and_stdio_rpc(): void
    {
        config(['ai.endpoint' => '', 'ai.api_key' => '', 'ceisa.api.read_only' => true]);

        $registry = app(McpToolRegistry::class);
        $this->assertTrue($registry->hasTool('customs_manage_bc20'));
        $this->assertTrue($registry->hasTool('customs_manage_bc30'));
        $this->assertTrue($registry->hasTool('manage_pib'));
        $this->assertTrue($registry->hasTool('manage_peb'));

        $adminToken = McpCredential::generateToken($this->admin, 'Full Customs MCP', ['*'])['token'];
        $readOnlyToken = McpCredential::generateToken($this->admin, 'ReadOnly Customs MCP', ['customs:read'])['token'];

        // 1. Buat PIB (BC 2.0) dari raw_text secara offline (use_ai = false) lewat alias manage_pib
        $createPibRes = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => [
                'name' => 'manage_pib',
                'arguments' => [
                    'action' => 'create',
                    'use_ai' => 'false',
                    'raw_text' => "INVOICE NO: INV-MCP-2026\nPOL: CNYTN | POD: IDTPP\n1. HYDRAULIC BREAKER DYB800 4 SET HS 84306900 NW 1200 KGS GW 1350 KGS FOB USD 32000",
                    'data' => [
                        'kode_kantor' => '040300',
                        'kode_valuta' => 'USD',
                        'importir_nama' => 'PT AGUNG TRANSINA RAYA',
                        'importir_npwp' => '0123456789012345',
                        'supplier_nama' => 'HEBEI MACHINERY CO LTD',
                        'supplier_negara' => 'CN',
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $pibDocId = $createPibRes->json('result.structured_data.document_id');
        $pibNomorAju = $createPibRes->json('result.structured_data.nomor_aju');
        $this->assertNotEmpty($pibDocId);
        $this->assertSame('RULE_ENGINE_NO_AI', $createPibRes->json('result.structured_data.extraction_mode'));

        // 2. List & Get & Validate PIB memakai token read-only (customs:read)
        $this->withToken($readOnlyToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'list', 'search' => $pibNomorAju],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.returned_count', 1);

        $this->withToken($readOnlyToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 12,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'get', 'document_id' => $pibDocId],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.document.nomor_aju', $pibNomorAju);

        $this->withToken($readOnlyToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 13,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'validate', 'document_id' => $pibDocId],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        // Dual-Gate: Token read-only ditolak 403 untuk create / update / submit / delete_draft
        foreach (['create', 'update', 'submit', 'delete_draft'] as $writeAction) {
            $this->withToken($readOnlyToken)->postJson('/api/mcp/execute', [
                'jsonrpc' => '2.0',
                'id' => 14,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'customs_manage_bc20',
                    'arguments' => ['action' => $writeAction, 'document_id' => $pibDocId],
                ],
            ])->assertStatus(403)->assertJsonPath('error.code', -32003);
        }

        // 3. Update PIB: naikkan versi & hitung ulang total nilai
        $updateRes = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 15,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => [
                    'action' => 'update',
                    'document_id' => $pibDocId,
                    'reason' => 'Revisi nilai freight & quantity via MCP',
                    'data' => [
                        'freight' => 1200,
                        'asuransi' => 150,
                        'barang' => [[
                            'hs_code' => '84306900',
                            'uraian' => 'HYDRAULIC BREAKER DYB800 REVISED',
                            'jumlah' => 5,
                            'satuan' => 'SET',
                            'netto' => 1500,
                            'bruto' => 1650,
                            'fob' => 40000,
                        ]],
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $this->assertGreaterThan(1, (int) $updateRes->json('result.structured_data.version_number'));
        $this->assertGreaterThan(32000, (float) $updateRes->json('result.structured_data.total_nilai'));

        // 4. Submit diblokir aman saat ceisa.api.read_only=true
        $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 16,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'submit', 'document_id' => $pibDocId],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', false);

        // 5. Reopen draft ditolak jika sudah ada kode_billing, diizinkan jika non-billing SUBMITTED
        $pibDoc = CeisaDocument::findOrFail($pibDocId);
        $pibDoc->update(['status' => 'SUBMITTED', 'kode_billing' => null]);

        $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 17,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'reopen_draft', 'document_id' => $pibDocId, 'reason' => 'Perbaikan sebelum billing'],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.status', 'DRAFT');

        $pibDoc->update(['status' => 'BILLING', 'kode_billing' => '920260000123456']);
        $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 18,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'reopen_draft', 'document_id' => $pibDocId],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', false);

        // 6. Clone & Delete Draft
        $cloneRes = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 19,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'clone_draft', 'document_id' => $pibDocId],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $clonedId = $cloneRes->json('result.structured_data.document_id');
        $this->assertNotSame($pibDocId, $clonedId);

        // Check CEISA status langsung lewat nomor_aju
        $this->withToken($readOnlyToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 20,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_check_ceisa_status',
                'arguments' => ['nomor_aju' => $pibNomorAju],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.ceisa_status.nomor_billing', '920260000123456');

        // Delete billing-locked PIB harus gagal; delete cloned draft harus sukses
        $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 21,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'delete_draft', 'document_id' => $pibDocId],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', false);

        $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 22,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'delete_draft', 'document_id' => $clonedId],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);
        $this->assertSoftDeleted('ceisa_documents', ['id' => $clonedId]);

        // 7. Buat & kelola PEB (BC 3.0) via customs_manage_bc30 / manage_peb
        $createPebRes = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 23,
            'method' => 'tools/call',
            'params' => [
                'name' => 'manage_peb',
                'arguments' => [
                    'action' => 'create',
                    'data' => [
                        'kode_kantor' => '040300',
                        'kode_valuta' => 'USD',
                        'eksportir_nama' => 'PT AGUNG TRANSINA RAYA',
                        'eksportir_npwp' => '0123456789012345',
                        'buyer_nama' => 'SINGAPORE MARINE PTE LTD',
                        'buyer_negara' => 'SG',
                        'pelabuhan_muat' => 'IDTPP',
                        'pelabuhan_bongkar' => 'SGSIN',
                        'barang' => [[
                            'hs_code' => '84136090',
                            'uraian' => 'HYDRAULIC ROTARY GEAR PUMP',
                            'jumlah' => 10,
                            'satuan' => 'UNIT',
                            'netto' => 500,
                            'bruto' => 560,
                            'fob' => 18000,
                            'negara_asal' => 'ID',
                        ]],
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $pebId = $createPebRes->json('result.structured_data.document_id');
        $this->assertSame('30', CeisaDocument::findOrFail($pebId)->jenis_dokumen);

        // Dual-Gate RBAC: User dengan token wildcard tapi tanpa permission ceisa.submit / document.submit ditolak saat submit
        $limitedRole = Role::firstOrCreate(['code' => 'R-MCP-VIEW'], ['name' => 'MCP Viewer']);
        $viewPerm = Permission::firstOrCreate(['code' => 'document.view'], ['name' => 'document.view', 'module' => 'Customs']);
        $limitedRole->permissions()->sync([$viewPerm->id]);
        $limitedUser = User::factory()->create(['is_active' => true]);
        $limitedUser->roles()->sync([$limitedRole->id]);

        $this->withToken(McpCredential::generateToken($limitedUser, 'Wildcard 2', ['*'])['token'])
            ->postJson('/api/mcp/execute', [
                'jsonrpc' => '2.0',
                'id' => 24,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'customs_manage_bc30',
                    'arguments' => ['action' => 'submit', 'document_id' => $pebId],
                ],
            ])->assertStatus(403);

        // 8. STDIO shared JSON-RPC dispatcher (digunakan oleh `php artisan mcp:serve`) + parse_packing_list MCP tool offline
        $rpcService = app(McpAuthorizationAndRpcService::class);
        $adminCred = McpCredential::where('user_id', $this->admin->id)->firstOrFail();

        $initRpc = $rpcService->handleJsonRpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'], $adminCred, $this->admin, '', 'stdio-mcp');
        $this->assertSame(200, $initRpc['status']);
        $this->assertSame('genie-customs-mcp', $initRpc['body']['result']['serverInfo']['name'] ?? null);

        $pebRpcList = $rpcService->handleJsonRpc([
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc30',
                'arguments' => ['action' => 'list'],
            ],
        ], $adminCred, $this->admin, '', 'stdio-mcp');
        $this->assertSame(200, $pebRpcList['status']);
        $this->assertGreaterThanOrEqual(1, $pebRpcList['body']['result']['structured_data']['returned_count'] ?? 0);

        $plOfflineRpc = $rpcService->handleJsonRpc([
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_parse_packing_list',
                'arguments' => [
                    'raw_text' => '1. HYDRAULIC BREAKER DYB800 2 SET NW 600 KGS GW 650 KGS USD 16000',
                    'direction' => 'IMPORT_BC20',
                    'use_ai' => 'false',
                ],
            ],
        ], $adminCred, $this->admin, '', 'stdio-mcp');
        $this->assertSame('RULE_ENGINE_NO_AI', $plOfflineRpc['body']['result']['structured_data']['extraction_mode'] ?? null);
    }

    public function test_mcp_lossless_full_pib_peb_edit_upsert_and_remove_items(): void
    {
        config(['ai.endpoint' => '', 'ai.api_key' => '', 'ceisa.api.read_only' => true]);
        $adminToken = McpCredential::generateToken($this->admin, 'Lossless PIB/PEB MCP', ['*'])['token'];

        // 1. Create PIB dengan data lengkap (pemilik, seller, PPJK, BC 1.1, biaya tambahan, dokumen, kontainer)
        $pibCreate = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 30,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => [
                    'action' => 'create',
                    'data' => [
                        'kode_kantor' => '040300',
                        'kode_valuta' => 'USD',
                        'freight' => 500,
                        'asuransi' => 100,
                        'biaya_tambahan' => 250,
                        'importir_nama' => 'PT AGUNG TRANSINA RAYA',
                        'importir_npwp' => '0123456789012345',
                        'pemilik_nama' => 'PT PEMILIK BARANG UTAMA',
                        'pemilik_npwp' => '0987654321098765',
                        'supplier_nama' => 'HEBEI MACHINERY CO LTD',
                        'supplier_negara' => 'CN',
                        'seller_nama' => 'HEBEI INTERNATIONAL TRADING',
                        'ppjk_nama' => 'PT PPJK NUSANTARA',
                        'ppjk_npwp' => '0555555555555555',
                        'nomor_bc11' => '001234',
                        'tanggal_bc11' => '2026-12-01',
                        'pos_bc11' => '0012',
                        'invoice_no' => 'INV-ORIG-01',
                        'bl_no' => 'BL-ORIG-01',
                        'nomor_kontainer' => 'MSKU1234567',
                        'barang' => [[
                            'hs_code' => '84122100',
                            'uraian' => 'HYDRAULIC BREAKER DYB800',
                            'jumlah' => 2,
                            'satuan' => 'SET',
                            'netto' => 800,
                            'bruto' => 900,
                            'fob' => 10000,
                        ]],
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $pibId = $pibCreate->json('result.structured_data.document_id');
        $this->assertEquals(10850.0, (float) $pibCreate->json('result.structured_data.total_nilai'));

        // 2. Edit hanya freight + shorthand invoice_no + nomor_kontainer via action='edit' -> data lain harus utuh (lossless)
        $pibEdit = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 31,
            'method' => 'tools/call',
            'params' => [
                'name' => 'manage_pib',
                'arguments' => [
                    'action' => 'edit',
                    'document_id' => $pibId,
                    'data' => [
                        'freight' => 1000,
                        'invoice_no' => 'INV-EDITED-99',
                        'nomor_kontainer' => 'OOLU7654321',
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        // 10000 + 1000 + 100 + 250 = 11350
        $this->assertEquals(11350.0, (float) $pibEdit->json('result.structured_data.total_nilai'));

        $pibGet = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 32,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'get', 'document_id' => $pibId],
            ],
        ])->assertOk();

        $payload = $pibGet->json('result.structured_data.document.payload');
        $this->assertSame('001234', $payload['root_fields']['nomorBc11'] ?? null);
        $this->assertSame('250', (string) ($payload['root_fields']['biayaTambahan'] ?? ''));
        $entitas = collect($payload['entitas'] ?? []);
        $this->assertSame('PT PEMILIK BARANG UTAMA', $entitas->firstWhere('kodeEntitas', '7')['namaEntitas'] ?? null);
        $this->assertSame('PT PPJK NUSANTARA', $entitas->firstWhere('kodeEntitas', '4')['namaEntitas'] ?? null);
        $this->assertSame('HEBEI INTERNATIONAL TRADING', $entitas->firstWhere('kodeEntitas', '10')['namaEntitas'] ?? null);
        $dokumen = collect($payload['dokumen'] ?? []);
        $this->assertSame('INV-EDITED-99', $dokumen->firstWhere('kodeDokumen', '380')['nomorDokumen'] ?? null);
        $this->assertSame('OOLU7654321', $payload['kontainer'][0]['nomorKontainer'] ?? null);
        $this->assertGreaterThanOrEqual(2, count($pibGet->json('result.structured_data.document.versions') ?? []));

        // 3. upsert_item (tambah produk ke-2 tanpa HS => auto-match) lalu ubah seri 1
        $upsertAdd = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 33,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => [
                    'action' => 'upsert_item',
                    'document_id' => $pibId,
                    'use_ai' => 'false',
                    'item' => [
                        'uraian' => 'HYDRAULIC BREAKER SPAREPART CHISEL SB40',
                        'jumlah' => 5,
                        'satuan' => 'PCE',
                        'netto' => 100,
                        'bruto' => 120,
                        'fob' => 1500,
                    ],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.operation', 'ADDED')
            ->assertJsonPath('result.structured_data.seri_barang', 2)
            ->assertJsonPath('result.structured_data.total_barang', 2);

        $this->assertSame('84314990', $upsertAdd->json('result.structured_data.item.posTarif'));

        $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 34,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => [
                    'action' => 'upsert_item',
                    'document_id' => $pibId,
                    'seri_barang' => 1,
                    'item' => ['jumlah' => 4, 'fob' => 12000],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.operation', 'UPDATED')
            ->assertJsonPath('result.structured_data.item.jumlahSatuan', 4);

        // 4. remove_item seri 2; menghapus item terakhir harus ditolak
        $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 35,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'remove_item', 'document_id' => $pibId, 'seri_barang' => 2],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.total_barang', 1);

        $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 36,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => ['action' => 'remove_item', 'document_id' => $pibId, 'seri_barang' => 1],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', false);

        // 5. Full lossless PEB (BC 3.0): create lengkap (PKB, Bank, Consignee, PPJK) -> edit FOB -> cek kesiapanBarang/bankDevisa tetap utuh
        $pebCreate = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 37,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc30',
                'arguments' => [
                    'action' => 'create',
                    'data' => [
                        'kode_kantor' => '040300',
                        'kode_kantor_ekspor' => '040300',
                        'kode_valuta' => 'USD',
                        'eksportir_nama' => 'PT EKSPOR NUSANTARA',
                        'eksportir_npwp' => '0111222333444555',
                        'consignee_nama' => 'TO ORDER SG BUYER',
                        'buyer_nama' => 'SINGAPORE BUYER PTE LTD',
                        'buyer_negara' => 'SG',
                        'ppjk_nama' => 'PT PPJK EKSPOR',
                        'ppjk_npwp' => '0777777777777777',
                        'pic_pembuat' => 'BUDI SANTOSO',
                        'telepon_pembuat' => '081234567890',
                        'lokasi_siap_periksa' => 'GUDANG KBN MARUNDA',
                        'bank_kode' => 'BBCA',
                        'bank_nama' => 'PT BANK CENTRAL ASIA TBK',
                        'pelabuhan_muat' => 'IDTPP',
                        'pelabuhan_bongkar' => 'SGSIN',
                        'barang' => [[
                            'hs_code' => '84136090',
                            'uraian' => 'HYDRAULIC ROTARY GEAR PUMP',
                            'jumlah' => 5,
                            'satuan' => 'UNIT',
                            'netto' => 250,
                            'fob' => 9000,
                            'negara_asal' => 'ID',
                        ]],
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $pebId = $pebCreate->json('result.structured_data.document_id');

        $pebEdit = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 38,
            'method' => 'tools/call',
            'params' => [
                'name' => 'manage_peb',
                'arguments' => [
                    'action' => 'edit',
                    'document_id' => $pebId,
                    'data' => ['lokasi_siap_periksa' => 'TPS PELABUHAN TANJUNG PRIOK'],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $pebGet = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 39,
            'method' => 'tools/call',
            'params' => ['name' => 'customs_manage_bc30', 'arguments' => ['action' => 'get', 'document_id' => $pebId]],
        ])->assertOk();

        $pebPayload = $pebGet->json('result.structured_data.document.payload');
        $this->assertSame('TPS PELABUHAN TANJUNG PRIOK', $pebPayload['kesiapanBarang'][0]['lokasiSiapPeriksa'] ?? null);
        $this->assertSame('BUDI SANTOSO', $pebPayload['kesiapanBarang'][0]['namaPic'] ?? null);
        $this->assertSame('BBCA', $pebPayload['bankDevisa'][0]['kodeBank'] ?? null);
        $this->assertSame('PT PPJK EKSPOR', collect($pebPayload['entitas'] ?? [])->firstWhere('kodeEntitas', '4')['namaEntitas'] ?? null);
    }

    public function test_mcp_product_hs_matching_on_pib_peb_client_dictionary_and_dual_gate(): void
    {
        config(['ai.endpoint' => '', 'ai.api_key' => '']);

        $client = Client::create([
            'code' => 'CL-HS-MCP',
            'name' => 'PT KLIEN KAMUS KHUSUS',
            'npwp' => '0999888777666555',
            'client_type' => 'IMPORTIR_UMUM',
        ]);

        $specialHs = HsCode::updateOrCreate(['code' => '8504.40.90'], [
            'description' => 'Static converters industrial inverter',
            'duty_bm' => 7.5,
            'duty_ppn' => 11.0,
            'duty_pph' => 2.5,
            'has_lartas' => true,
            'lartas_desc' => 'Lartas SNI Wajib',
            'is_active' => true,
        ]);

        ClientHsCode::create([
            'client_id' => $client->id,
            'hs_code_id' => $specialHs->id,
            'uraian_barang_client' => 'INVERTER POWER MODULE XP99',
            'tarif_bm_persen' => 7.5,
            'tarif_ppn_persen' => 11.0,
            'tarif_pph_persen' => 2.5,
            'catatan_lartas' => 'SNI & LS Wajib',
            'approval_status' => 'APPROVED',
        ]);

        $adminToken = McpCredential::generateToken($this->admin, 'HS Match Admin', ['*'])['token'];
        $readOnlyToken = McpCredential::generateToken($this->admin, 'HS Match Reader', ['customs:read'])['token'];

        // 1. Buat PIB dengan 2 produk: item 1 salah/beda HS vs Kamus Klien, item 2 kosong HS
        $pibCreate = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 40,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc20',
                'arguments' => [
                    'action' => 'create',
                    'data' => [
                        'kode_kantor' => '040300',
                        'kode_valuta' => 'USD',
                        'importir_nama' => $client->name,
                        'importir_npwp' => $client->npwp,
                        'supplier_nama' => 'SHENZHEN TECH LTD',
                        'supplier_negara' => 'CN',
                        'barang' => [
                            [
                                'hs_code' => '99990000',
                                'uraian' => 'INVERTER POWER MODULE XP99',
                                'jumlah' => 2,
                                'satuan' => 'PCE',
                                'netto' => 50,
                                'fob' => 2000,
                            ],
                            [
                                'uraian' => 'HYDRAULIC BREAKER DYB800',
                                'jumlah' => 1,
                                'satuan' => 'SET',
                                'netto' => 1000,
                                'fob' => 8000,
                            ],
                        ],
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $pibId = $pibCreate->json('result.structured_data.document_id');
        // Buat item 2 kosong HS secara eksplisit pada payload untuk menguji pencocokan MISSING_HS_FILLED
        $pibModel = CeisaDocument::findOrFail($pibId);
        $rawP = $pibModel->raw_payload;
        $rawP['barang'][1]['posTarif'] = '';
        $pibModel->update(['raw_payload' => $rawP]);

        // 2. Token read-only dapat menjalankan preview customs_match_product_hs (apply=false)
        $previewRes = $this->withToken($readOnlyToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 41,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_match_product_hs',
                'arguments' => [
                    'document_id' => $pibId,
                    'apply' => false,
                    'use_ai' => 'false',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.applied', false)
            ->assertJsonPath('result.structured_data.summary.mismatch_suggested', 1)
            ->assertJsonPath('result.structured_data.summary.missing_filled', 1)
            ->assertJsonPath('result.structured_data.matches.0.match_source', 'CLIENT_HS_DICTIONARY')
            ->assertJsonPath('result.structured_data.matches.0.matched_hs_8digit', '85044090')
            ->assertJsonPath('result.structured_data.matches.1.matched_hs_8digit', '84122100');

        // Dual-Gate: Token read-only ditolak 403 saat apply=true atau upsert_item / remove_item / edit
        $this->withToken($readOnlyToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 42,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_match_product_hs',
                'arguments' => ['document_id' => $pibId, 'apply' => true],
            ],
        ])->assertStatus(403);

        foreach (['edit', 'upsert_item', 'remove_item'] as $restrictedAction) {
            $this->withToken($readOnlyToken)->postJson('/api/mcp/execute', [
                'jsonrpc' => '2.0',
                'id' => 43,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'customs_manage_bc20',
                    'arguments' => ['action' => $restrictedAction, 'document_id' => $pibId],
                ],
            ])->assertStatus(403);
        }

        // 3. Terapkan dengan only_empty=true terlebih dahulu -> hanya item 2 terisi, item 1 tetap 99990000
        $applyEmpty = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 44,
            'method' => 'tools/call',
            'params' => [
                'name' => 'match_pib_peb_hs',
                'arguments' => [
                    'document_id' => $pibId,
                    'apply' => true,
                    'only_empty' => true,
                    'use_ai' => 'false',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.applied', true)
            ->assertJsonPath('result.structured_data.updated_items_count', 1);

        $this->assertSame('84122100', CeisaDocument::findOrFail($pibId)->raw_payload['barang'][1]['posTarif']);
        $this->assertSame('99990000', CeisaDocument::findOrFail($pibId)->raw_payload['barang'][0]['posTarif']);

        // 4. Terapkan penuh (only_empty=false) -> item 1 juga diperbarui ke 85044090 + Lartas 'Y' + simpan ke Kamus Klien
        $applyAll = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 45,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_match_product_hs',
                'arguments' => [
                    'document_id' => $pibId,
                    'apply' => true,
                    'only_empty' => false,
                    'save_to_client_dictionary' => true,
                    'use_ai' => 'false',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.applied', true)
            ->assertJsonPath('result.structured_data.updated_items_count', 2)
            ->assertJsonPath('result.structured_data.saved_to_client_dictionary_count', 2);

        $updatedPib = CeisaDocument::findOrFail($pibId);
        $this->assertSame('85044090', $updatedPib->raw_payload['barang'][0]['posTarif']);
        $this->assertSame('Y', $updatedPib->raw_payload['barang'][0]['pernyataanLartas']);
        $this->assertGreaterThan(0, (float) $updatedPib->total_billing);
        $this->assertTrue(ClientHsCode::where('client_id', $client->id)->where('uraian_barang_client', 'HYDRAULIC BREAKER DYB800')->exists());

        // 5. Pencocokan produk pada dokumen PEB (BC 3.0) via match_hs_codes & Auto-AI (Http::fake)
        $pebMatchCreate = $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 46,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc30',
                'arguments' => [
                    'action' => 'create',
                    'data' => [
                        'kode_kantor' => '040300',
                        'kode_valuta' => 'USD',
                        'eksportir_nama' => 'PT EKSPOR MANDIRI',
                        'eksportir_npwp' => '0111222333444555',
                        'buyer_nama' => 'OVERSEAS BUYER LTD',
                        'buyer_negara' => 'SG',
                        'pelabuhan_muat' => 'IDTPP',
                        'pelabuhan_bongkar' => 'SGSIN',
                        'barang' => [[
                            'hs_code' => '99990000',
                            'uraian' => 'PNEUMATIC PICK G10',
                            'jumlah' => 3,
                            'satuan' => 'UNT',
                            'netto' => 90,
                            'fob' => 1200,
                        ]],
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.success', true);

        $pebMatchId = $pebMatchCreate->json('result.structured_data.document_id');

        $this->withToken($adminToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 47,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_manage_bc30',
                'arguments' => [
                    'action' => 'match_hs_codes',
                    'document_id' => $pebMatchId,
                    'apply' => true,
                    'use_ai' => 'false',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.applied', true)
            ->assertJsonPath('result.structured_data.matches.0.matched_hs_8digit', '84671900');

        $this->assertSame('84671900', CeisaDocument::findOrFail($pebMatchId)->raw_payload['barang'][0]['posTarif']);

        // 6. Pencocokan produk langsung (ad-hoc products[]) dengan Auto-AI saat AI tersedia
        config(['ai.endpoint' => 'https://api.openai.com/v1', 'ai.api_key' => 'sk-test-hs-match', 'ai.enabled' => true]);
        SystemSetting::set('ai_enabled', '1', 'ai');
        SystemSetting::loadIntoConfig();
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'code' => '8413.60.90',
                            'bm' => 5.0,
                            'ppn' => 11.0,
                            'pph' => 2.5,
                            'has_lartas' => false,
                            'lartas' => 'Non-Lartas',
                            'legal' => 'BTKI 2022 Pos 8413.60.90',
                            'confidence_score' => 0.96,
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $this->withToken($readOnlyToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 48,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_match_product_hs',
                'arguments' => [
                    'direction' => 'EXPORT',
                    'use_ai' => 'auto',
                    'products' => [
                        ['uraian' => 'CUSTOM INDUSTRIAL ROTARY PUMP XYZ'],
                    ],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.matches.0.match_source', 'AI_HYBRID')
            ->assertJsonPath('result.structured_data.matches.0.matched_hs_8digit', '84136090');
    }
}
