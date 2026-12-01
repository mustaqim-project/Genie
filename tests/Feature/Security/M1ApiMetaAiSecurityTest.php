<?php

namespace Tests\Feature\Security;

use App\Models\CashAdvance;
use App\Models\Client;
use App\Models\CrmConversation;
use App\Models\CrmMessage;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\McpCredential;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Ai\OpenAiCustomsService;
use App\Services\Crm\MetaWabaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class M1ApiMetaAiSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;
    protected User $docStaff;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(
            ['code' => 'R-OWN'],
            ['name' => 'Business Owner', 'description' => 'Owner']
        );

        $docRole = Role::firstOrCreate(
            ['code' => 'R-DOC'],
            ['name' => 'Document Staff', 'description' => 'Document Staff']
        );

        $viewPerm = Permission::firstOrCreate(
            ['code' => 'document.view'],
            ['name' => 'Document View', 'module' => 'document']
        );
        $docRole->permissions()->syncWithoutDetaching([$viewPerm->id]);

        $this->owner = User::create([
            'name' => 'Owner Security Tester',
            'email' => 'owner.sec@agungtrans.co.id',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->owner->roles()->attach($ownerRole->id);

        $this->docStaff = User::create([
            'name' => 'Doc Staff Tester',
            'email' => 'doc.sec@agungtrans.co.id',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->docStaff->roles()->attach($docRole->id);
    }

    public function test_gap_sec_01_all_mcp_routes_require_valid_token_and_enforce_scopes(): void
    {
        $client = Client::create([
            'code' => 'CL-MCP-01',
            'name' => 'PT Uji MCP Security',
        ]);

        $shipment = Shipment::create([
            'project_no' => 'PRJ-MCP-001',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-MCP-001',
            'status_tahap' => 'DOC_COLLECTING',
        ]);

        // 1. Unauthenticated requests MUST fail closed with 401 on ALL 8 MCP endpoints
        $this->getJson('/api/mcp/tools')->assertStatus(401);
        $this->getJson('/api/mcp/manifest')->assertStatus(401);
        $this->get('/api/mcp/sse')->assertStatus(401);
        $this->postJson('/api/mcp/execute', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', -32001);
        $this->postJson('/api/mcp/parse-packing-list', ['raw_text' => 'TEST'])->assertStatus(401);
        $this->postJson('/api/mcp/check-hs', ['query' => '84306900'])->assertStatus(401);
        $this->postJson("/api/mcp/shipments/{$shipment->id}/detect-hs", ['raw_text' => 'TEST'])->assertStatus(401);
        $this->postJson("/api/mcp/shipments/{$shipment->id}/generate-declaration")->assertStatus(401);

        // 2. Revoked & expired tokens MUST return 401
        $revokedGen = McpCredential::generateToken($this->owner, 'Revoked Token', ['*']);
        $revokedGen['model']->update(['revoked_at' => now()]);
        $this->withToken($revokedGen['token'])->getJson('/api/mcp/tools')->assertStatus(401);

        $expiredGen = McpCredential::generateToken($this->owner, 'Expired Token', ['*'], 'all', now()->subMinute());
        $this->withToken($expiredGen['token'])->getJson('/api/mcp/tools')->assertStatus(401);

        // 3. Token with insufficient scope MUST return 403 on execute and REST endpoints
        $limitedToken = McpCredential::generateToken($this->owner, 'Limited Token', ['shipment:read'])['token'];

        $this->withToken($limitedToken)
            ->postJson('/api/mcp/execute', [
                'jsonrpc' => '2.0',
                'id' => 2,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'check_hs_code',
                    'arguments' => ['query' => '84306900'],
                ],
            ])
            ->assertStatus(403)
            ->assertJsonPath('error.code', -32003);

        $this->withToken($limitedToken)->postJson('/api/mcp/parse-packing-list', ['raw_text' => 'TEST'])->assertStatus(403);
        $this->withToken($limitedToken)->postJson('/api/mcp/check-hs', ['query' => '84306900'])->assertStatus(403);
        $this->withToken($limitedToken)->postJson("/api/mcp/shipments/{$shipment->id}/detect-hs", ['raw_text' => 'TEST'])->assertStatus(403);
        $this->withToken($limitedToken)->postJson("/api/mcp/shipments/{$shipment->id}/generate-declaration")->assertStatus(403);

        // 4. target_type scope mapping for mcp_approve_action (finance:approve allows VENDOR_BILL, denies CUSTOMS_DECLARATION)
        $financeApproveToken = McpCredential::generateToken($this->owner, 'Finance Approve Only', ['finance:approve'])['token'];

        $this->withToken($financeApproveToken)
            ->postJson('/api/mcp/execute', [
                'jsonrpc' => '2.0',
                'id' => 3,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'mcp_approve_action',
                    'arguments' => [
                        'target_type' => 'CUSTOMS_DECLARATION',
                        'target_id' => $shipment->project_no,
                        'decision' => 'APPROVE',
                    ],
                ],
            ])
            ->assertStatus(403)
            ->assertJsonPath('error.code', -32003);

        $this->withToken($financeApproveToken)
            ->postJson('/api/mcp/execute', [
                'jsonrpc' => '2.0',
                'id' => 4,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'mcp_approve_action',
                    'arguments' => [
                        'target_type' => 'VENDOR_BILL',
                        'target_id' => 'VB-NONEXISTENT-999',
                        'decision' => 'APPROVE',
                    ],
                ],
            ])
            ->assertStatus(200);

        // 5. Valid token works on tools, manifest, SSE, and internal web hub McpIntegrationController
        $fullToken = McpCredential::generateToken($this->owner, 'Full Admin Token', ['*'])['token'];
        $this->withToken($fullToken)->getJson('/api/mcp/tools')->assertStatus(200)->assertJsonStructure(['tools', 'server']);
        $this->withToken($fullToken)->getJson('/api/mcp/manifest')->assertStatus(200)->assertJsonStructure(['tools', 'server']);
        $this->get('/api/mcp/sse?token=' . $fullToken)->assertStatus(200);
        $this->actingAs($this->owner)->get(route('settings.mcp'))->assertStatus(200);

        // 6. Upload MIME allowlist rejects disallowed extensions/base64 on MCP & AiAgentController
        $badFile = UploadedFile::fake()->create('payload.php', 10, 'application/x-php');
        $this->withToken($fullToken)
            ->post('/api/mcp/parse-packing-list', ['file' => $badFile], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->withToken($fullToken)
            ->postJson('/api/mcp/parse-packing-list', [
                'file_name' => 'shell.php',
                'file_base64' => base64_encode('<?php echo 1;'),
            ])
            ->assertStatus(422);

        $badAiFile = UploadedFile::fake()->create('exploit.exe', 10, 'application/x-msdownload');
        $this->actingAs($this->owner)
            ->post(route('ai.match-packing-list'), ['file' => $badAiFile], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_gap_sec_02_ceisa_h2h_auth_webhook_fail_closed_and_credentials_scrubbed(): void
    {
        // 1. Verify hardcoded fallbacks are scrubbed from config/ceisa.php
        $this->assertNotEquals('PasswordCeisa123!', config('ceisa.api.password'));
        $this->assertNotEquals('pats-ceisa-mock-key-0403', config('ceisa.api.api_key'));

        // 2. All 7 H2H endpoints reject unauthenticated / invalid tokens with 401
        $this->postJson('/api/v1/ceisa/bc-20/submit', [])->assertStatus(401);
        $this->postJson('/api/v1/ceisa/bc-30/submit', [])->assertStatus(401);
        $this->getJson('/api/v1/ceisa/dokumen/04030001234520261112000099/status')->assertStatus(401);
        $this->getJson('/api/v1/ceisa/kurs/USD')->assertStatus(401);
        $this->postJson('/api/v1/ceisa/kurs/sync')->assertStatus(401);
        $this->getJson('/api/v1/ceisa/tarif-hs/84306900')->assertStatus(401);
        $this->postJson('/api/v1/ceisa/tarif-hs/sync')->assertStatus(401);

        // 3. Valid H2H API Key OR McpCredential passes read routes, but H2H key cannot bypass submit/admin permissions
        config(['ceisa.api.h2h_api_key' => 'test-h2h-secret-key-2026']);
        $this->getJson('/api/v1/ceisa/kurs/USD', ['X-API-Key' => 'test-h2h-secret-key-2026'])
            ->assertStatus(200);

        config(['ceisa.api.read_only' => false]);
        $this->postJson('/api/v1/ceisa/bc-20/submit', [], ['X-API-Key' => 'test-h2h-secret-key-2026'])
            ->assertStatus(403);
        $this->postJson('/api/v1/ceisa/kurs/sync', [], ['X-API-Key' => 'test-h2h-secret-key-2026'])
            ->assertStatus(403);

        $readToken = McpCredential::generateToken($this->docStaff, 'CEISA Read Token', ['customs:read'])['token'];
        $this->withToken($readToken)
            ->getJson('/api/v1/ceisa/kurs/USD')
            ->assertStatus(200);

        // 4. bc-20/submit & bc-30/submit enforce submit scope + ceisa.submit permission (403)
        $this->withToken($readToken)
            ->postJson('/api/v1/ceisa/bc-20/submit', [])
            ->assertStatus(403);

        // Even with customs:submit scope, user without ceisa.submit permission gets 403
        $docStaffSubmitToken = McpCredential::generateToken($this->docStaff, 'Doc Staff Submit Scope', ['customs:submit'])['token'];
        $this->withToken($docStaffSubmitToken)
            ->postJson('/api/v1/ceisa/bc-30/submit', [])
            ->assertStatus(403);

        // Owner with customs:submit passes middleware and reaches validation (422)
        $ownerSubmitToken = McpCredential::generateToken($this->owner, 'Owner Submit Scope', ['customs:submit'])['token'];
        $this->withToken($ownerSubmitToken)
            ->postJson('/api/v1/ceisa/bc-20/submit', [])
            ->assertStatus(422);

        // 5. CEISA Webhook fails closed (401) when webhook_secret is empty OR invalid
        config(['ceisa.api.webhook_secret' => '']);
        $this->postJson(route('api.ceisa.webhook'), ['nomorAju' => '04030001234520261112000099'])
            ->assertStatus(401);

        $this->assertDatabaseHas('ceisa_api_logs', [
            'endpoint' => '/api/v1/ceisa/webhook',
            'status_code' => 401,
            'is_success' => 0,
        ]);

        config(['ceisa.api.webhook_secret' => 'strict-webhook-secret']);
        $this->withHeaders(['X-CEISA-Webhook-Secret' => 'wrong-secret'])
            ->postJson(route('api.ceisa.webhook'), ['nomorAju' => '04030001234520261112000099'])
            ->assertStatus(401);

        $this->withHeaders(['X-CEISA-Webhook-Secret' => 'strict-webhook-secret'])
            ->postJson(route('api.ceisa.webhook'), ['nomorAju' => '04030001234520261112000099'])
            ->assertStatus(200);
    }

    public function test_gap_sec_07_and_gap_inf_03_meta_waba_hmac_fail_closed_and_schema_aligned(): void
    {
        Http::fake();

        // 1. config/services.php has 'meta' config block
        $this->assertIsArray(config('services.meta'));
        $this->assertArrayHasKey('app_secret', config('services.meta'));
        $this->assertArrayHasKey('verify_token', config('services.meta'));

        // 2. verifyWebhook fails closed when token empty or mismatched
        config(['services.meta.verify_token' => '']);
        $this->get('/api/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=GENIE_WHATSAPP_SECURE_TOKEN_2026&hub.challenge=12345')
            ->assertStatus(403);

        config(['services.meta.verify_token' => 'meta-verify-secret-xyz']);
        $this->get('/api/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=12345')
            ->assertStatus(403);
        $this->get('/api/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=meta-verify-secret-xyz&hub.challenge=CHALLENGE_OK')
            ->assertStatus(200)
            ->assertSee('CHALLENGE_OK');

        // 3. sendTextMessage & sendTemplateMessage fail closed when credentials missing (no HTTP call)
        config(['services.meta.token' => '', 'services.meta.phone_number_id' => '']);
        $waba = app(MetaWabaService::class);
        $sendFail = $waba->sendTextMessage('081234567890', 'Test fail-closed');
        $this->assertFalse($sendFail['success']);
        $tplFail = $waba->sendTemplateMessage('081234567890', 'sppb_notif', ['BL-001']);
        $this->assertFalse($tplFail['success']);
        Http::assertNothingSent();

        // 4. Inbound webhook fails closed (401) if app_secret empty OR signature missing/invalid
        $client = Client::create([
            'code' => 'CL-META-01',
            'name' => 'PT Uji Meta WABA',
        ]);
        $shipment = Shipment::create([
            'project_no' => 'PRJ-META-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-META-9988',
            'status_tahap' => 'CEISA_SUBMITTED',
            'portal_token' => 'TRK-META-TOKEN-9988',
            'portal_expires_at' => now()->addDays(7),
        ]);

        $payloadArr = [
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'contacts' => [['profile' => ['name' => 'Budi Santoso']]],
                        'messages' => [[
                            'id' => 'wamid.test.123',
                            'from' => '6281234567890',
                            'text' => ['body' => 'Status BL-META-9988'],
                        ]],
                    ],
                ]],
            ]],
        ];
        $rawBody = json_encode($payloadArr);

        config(['services.meta.app_secret' => '']);
        $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $rawBody)->assertStatus(401);

        config(['services.meta.app_secret' => 'meta-app-secret-2026']);
        $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid_sig',
        ], $rawBody)->assertStatus(401);

        // 5. Valid HMAC-SHA256 signature persists CrmConversation (channel_id) & CrmMessage (body, sent_by) + portal_token URL
        config([
            'services.meta.token' => 'live-meta-token-test',
            'services.meta.phone_number_id' => '987654321000',
        ]);
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out.1']]], 200),
        ]);

        $validSig = 'sha256=' . hash_hmac('sha256', $rawBody, 'meta-app-secret-2026');
        $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $validSig,
        ], $rawBody)
            ->assertStatus(200)
            ->assertJson(['status' => 'processed', 'from' => '6281234567890']);

        $this->assertDatabaseHas('crm_channels', ['kind' => 'WHATSAPP']);
        $channel = DB::table('crm_channels')->where('kind', 'WHATSAPP')->first();

        $conversation = CrmConversation::first();
        $this->assertNotNull($conversation);
        $this->assertEquals($channel->id, $conversation->channel_id);

        $inboundMsg = CrmMessage::where('conversation_id', $conversation->id)->where('direction', 'INBOUND')->first();
        $this->assertNotNull($inboundMsg);
        $this->assertEquals('Status BL-META-9988', $inboundMsg->body);
        $this->assertEquals('CLIENT', $inboundMsg->sent_by);

        $outboundMsg = CrmMessage::where('conversation_id', $conversation->id)->where('direction', 'OUTBOUND')->first();
        $this->assertNotNull($outboundMsg);
        $this->assertEquals('BOT', $outboundMsg->sent_by);
        $this->assertStringContainsString('TRK-META-TOKEN-9988', $outboundMsg->body);
        $this->assertStringNotContainsString($shipment->id, $outboundMsg->body);
    }

    public function test_gap_sec_08_openai_service_fails_closed_and_uses_laravel_http_client(): void
    {
        // 1. Fail closed when api_key or endpoint is empty
        config([
            'ai.endpoint' => 'https://api.openai.com/v1',
            'ai.api_key' => '',
        ]);
        Http::fake();

        $aiUnconfigured = app(OpenAiCustomsService::class);
        $pingFail = $aiUnconfigured->testConnectionDirect();
        $this->assertFalse($pingFail['success']);

        $chatFail = $aiUnconfigured->chatCompletion([['role' => 'user', 'content' => 'hi']]);
        $this->assertFalse($chatFail['success']);
        Http::assertNothingSent();

        // 2. Uses Laravel Http:: facade cleanly when configured
        config([
            'ai.endpoint' => 'https://api.openai.com/v1',
            'ai.api_key' => 'sk-test-valid-mock-key',
            'ai.default_model' => 'gpt-4o',
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => '{"status": "ok", "message": "Connection successful"}'],
                ]],
            ], 200),
        ]);

        $aiConfigured = app(OpenAiCustomsService::class);
        $pingOk = $aiConfigured->testConnectionDirect();
        $this->assertTrue($pingOk['success']);
        $this->assertEquals(200, $pingOk['http_code']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer sk-test-valid-mock-key');
        });
    }

    public function test_deactivated_user_mcp_tokens_are_rejected_with_403_across_all_endpoints(): void
    {
        $inactiveUser = User::create([
            'name' => 'Inactive MCP User',
            'email' => 'inactive.mcp@agungtrans.co.id',
            'password' => bcrypt('password'),
            'is_active' => false,
        ]);

        $gen = McpCredential::generateToken($inactiveUser, 'Inactive User Token', ['*']);
        $token = $gen['token'];
        $cred = $gen['model'];

        $this->withToken($token)->getJson('/api/mcp/tools')->assertStatus(403);
        $this->withToken($token)->getJson('/api/mcp/manifest')->assertStatus(403);
        $this->get('/api/mcp/sse?token=' . $token)->assertStatus(403);
        $this->withToken($token)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 99,
            'method' => 'tools/list',
        ])->assertStatus(403)->assertJsonPath('error.code', -32003);
        $this->withToken($token)->postJson('/api/mcp/parse-packing-list', [
            'raw_text' => 'TEST',
        ])->assertStatus(403);
        $this->withToken($token)->postJson('/api/mcp/check-hs', [
            'query' => '84306900',
        ])->assertStatus(403);

        $this->assertNull($cred->fresh()->last_used_at);
    }

    public function test_mcp_base64_xlsx_and_xls_reject_arbitrary_binary_with_422_and_accept_real_xlsx(): void
    {
        $fullToken = McpCredential::generateToken($this->owner, 'Xlsx Test Token', ['*'])['token'];

        // 1. Arbitrary binary disguised as .xlsx must return 422 (never 500 or 200)
        $this->withToken($fullToken)
            ->postJson('/api/mcp/parse-packing-list', [
                'file_name' => 'payload.xlsx',
                'file_base64' => base64_encode("\x00\x01\x02<?php system(\$_GET['cmd']); ?>"),
            ])
            ->assertStatus(422);

        // 2. Arbitrary binary disguised as .xls must return 422
        $this->withToken($fullToken)
            ->postJson('/api/mcp/parse-packing-list', [
                'file_name' => 'payload.xls',
                'file_base64' => base64_encode("\x00\x01\x02arbitrary-binary-xls"),
            ])
            ->assertStatus(422);

        // 3. Plain ZIP (non-OOXML) disguised as .xlsx must return 422
        $tmpPlainZip = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'non_ooxml_' . uniqid('', true) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($tmpPlainZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('shell.php', '<?php echo 1;');
        $zip->close();
        $plainZipBase64 = base64_encode((string) file_get_contents($tmpPlainZip));
        @unlink($tmpPlainZip);

        $this->withToken($fullToken)
            ->postJson('/api/mcp/parse-packing-list', [
                'file_name' => 'disguised.xlsx',
                'file_base64' => $plainZipBase64,
            ])
            ->assertStatus(422);

        // 4. Genuine OOXML .xlsx file via base64 succeeds with 200
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'ITEM');
        $sheet->setCellValue('B1', 'QTY');
        $sheet->setCellValue('C1', 'FOB');
        $sheet->setCellValue('A2', 'HYDRAULIC EXCAVATOR');
        $sheet->setCellValue('B2', '2');
        $sheet->setCellValue('C2', '15000');
        $tmpRealXlsx = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'real_pl_' . uniqid('', true) . '.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save($tmpRealXlsx);
        $realXlsxBase64 = base64_encode((string) file_get_contents($tmpRealXlsx));
        @unlink($tmpRealXlsx);

        config([
            'ai.endpoint' => 'https://api.openai.com/v1',
            'ai.api_key' => 'sk-test-valid-mock-key',
            'ai.default_model' => 'gpt-4o',
        ]);
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'recommendation' => 'PIB',
                            'detected_type' => 'IMPORT',
                            'direction' => 'IMPORT_BC20',
                            'items' => [[
                                'nomor_urut' => 1,
                                'uraian_barang' => 'HYDRAULIC EXCAVATOR',
                                'kode_hs' => '8429.52.00',
                                'jumlah_kemasan' => 2,
                                'jenis_kemasan' => 'UNT',
                                'berat_bruto' => 1000,
                                'berat_netto' => 950,
                                'nilai_fob' => 15000,
                            ]],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $this->withToken($fullToken)
            ->postJson('/api/mcp/parse-packing-list', [
                'file_name' => 'packing_list.xlsx',
                'file_base64' => $realXlsxBase64,
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_mcp_approve_action_enforces_leave_balance_and_sets_cash_advance_active_status(): void
    {
        $emp = Employee::create([
            'nik' => 'PATS-MCP-HR-01',
            'full_name' => 'MCP HR Employee',
            'position' => 'Staff',
            'team' => 'DOCUMENT',
            'start_date' => now()->toDateString(),
            'status' => 'ACTIVE',
            'base_salary' => 8000000,
        ]);

        $start = now()->addDays(5)->startOfDay();
        $balance = LeaveBalance::create([
            'employee_id' => $emp->id,
            'year' => (int) $start->year,
            'kind' => 'TAHUNAN',
            'balance' => 2.0,
        ]);

        $leave5Days = LeaveRequest::create([
            'employee_id' => $emp->id,
            'kind' => 'TAHUNAN',
            'from_date' => $start->toDateString(),
            'to_date' => $start->copy()->addDays(4)->toDateString(),
            'status' => 'PENDING',
        ]);

        $hrmToken = McpCredential::generateToken($this->owner, 'HRM Approve Token', ['hrm:approve'])['token'];

        // 1. Leave request exceeding balance fails closed & keeps PENDING
        $failResp = $this->withToken($hrmToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_approve_action',
                'arguments' => [
                    'target_type' => 'LEAVE_REQUEST',
                    'target_id' => $leave5Days->id,
                    'decision' => 'APPROVE',
                ],
            ],
        ])->assertStatus(200);

        $this->assertFalse((bool) $failResp->json('result.structured_data.success'));
        $this->assertSame('PENDING', $leave5Days->fresh()->status);
        $this->assertSame(2.0, (float) $balance->fresh()->balance);

        // 2. Leave request within balance deducts balance & sets APPROVED
        $leave2Days = LeaveRequest::create([
            'employee_id' => $emp->id,
            'kind' => 'TAHUNAN',
            'from_date' => $start->toDateString(),
            'to_date' => $start->copy()->addDays(1)->toDateString(),
            'status' => 'PENDING',
        ]);

        $okResp = $this->withToken($hrmToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_approve_action',
                'arguments' => [
                    'target_type' => 'LEAVE_REQUEST',
                    'target_id' => $leave2Days->id,
                    'decision' => 'APPROVE',
                ],
            ],
        ])->assertStatus(200);

        $this->assertTrue((bool) $okResp->json('result.structured_data.success'));
        $this->assertSame('APPROVED', $leave2Days->fresh()->status);
        $this->assertSame(0.0, (float) $balance->fresh()->balance);

        // 3. CashAdvance APPROVE sets status='ACTIVE' (visible to CashAdvance::active())
        $advance = CashAdvance::create([
            'employee_id' => $emp->id,
            'amount' => 1500000,
            'installments' => 3,
            'balance' => 1500000,
            'status' => 'PENDING_APPROVAL',
        ]);

        $finToken = McpCredential::generateToken($this->owner, 'Finance Approve Token', ['finance:approve'])['token'];
        $caApproveResp = $this->withToken($finToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 12,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_approve_action',
                'arguments' => [
                    'target_type' => 'CASH_ADVANCE',
                    'target_id' => $advance->id,
                    'decision' => 'APPROVE',
                ],
            ],
        ])->assertStatus(200);

        $this->assertTrue((bool) $caApproveResp->json('result.structured_data.success'));
        $this->assertSame('ACTIVE', $advance->fresh()->status);
        $this->assertTrue(CashAdvance::active()->where('id', $advance->id)->exists());

        // 4. CashAdvance REJECT sets status='REJECTED' and balance=0
        $advanceReject = CashAdvance::create([
            'employee_id' => $emp->id,
            'amount' => 500000,
            'installments' => 2,
            'balance' => 500000,
            'status' => 'PENDING_APPROVAL',
        ]);

        $caRejectResp = $this->withToken($finToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 13,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_approve_action',
                'arguments' => [
                    'target_type' => 'CASH_ADVANCE',
                    'target_id' => $advanceReject->id,
                    'decision' => 'REJECT',
                ],
            ],
        ])->assertStatus(200);

        $this->assertTrue((bool) $caRejectResp->json('result.structured_data.success'));
        $this->assertSame('REJECTED', $advanceReject->fresh()->status);
        $this->assertSame(0.0, (float) $advanceReject->fresh()->balance);
    }
}
