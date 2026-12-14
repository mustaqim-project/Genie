<?php

namespace Tests\Feature\E2E\Tier1;

use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\CeisaExchangeRate;
use App\Models\CrmConversation;
use App\Models\CrmMessage;
use App\Models\McpCallLog;
use App\Models\VendorBill;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\E2E\E2ETestCase;

class R1SecurityApiAuthTest extends E2ETestCase
{
    // =========================================================================
    // Feature 1 - R1.1: MCP API Auth & Scope (Tier 1 Happy-Path)
    // =========================================================================

    public function test_t1_r1_1_01_list_mcp_tools_manifest_with_valid_bearer_token(): void
    {
        $this->seedRolesAndPermissions();
        $adminUser = $this->createUserWithRole('R-ADM');
        $fullToken = $this->createMcpToken($adminUser, ['*']);

        $fullResponse = $this->withToken($fullToken)->getJson('/api/mcp/tools');
        $fullResponse->assertStatus(200)
            ->assertJsonStructure([
                'tools' => [
                    '*' => ['name', 'description', 'category', 'inputSchema'],
                ],
                'server' => ['name', 'version', 'status', 'total_tools'],
            ])
            ->assertJsonPath('server.total_tools', 41)
            ->assertJsonPath('server.status', 'ONLINE');

        $this->assertCount(51, $fullResponse->json('tools')); // 41 registered tools + 10 aliases

        // Token terbatas (R-DOC + customs:read) hanya menampilkan tool yang dapat diakses oleh role & scope-nya
        $docUser = $this->createUserWithRole('R-DOC');
        $token = $this->createMcpToken($docUser, ['customs:read']);

        $response = $this->withToken($token)->getJson('/api/mcp/tools');
        $response->assertStatus(200)
            ->assertJsonPath('server.filtered_by_access', true)
            ->assertJsonPath('server.status', 'ONLINE');

        $toolNames = array_column($response->json('tools'), 'name');
        $this->assertContains('customs_check_hs_code', $toolNames);
        $this->assertContains('customs_manage_bc20', $toolNames);
        $this->assertContains('customs_match_product_hs', $toolNames);
        $this->assertNotContains('mcp_approve_action', $toolNames);
        $this->assertNotContains('master_data_manage', $toolNames);
        $this->assertNotContains('mcp_delete_record', $toolNames);
        $this->assertNotContains('sales_tracking_manage', $toolNames);
        $this->assertNotContains('system_settings_manage', $toolNames);
        $this->assertNotContains('finance_get_summary', $toolNames);
        $this->assertNotContains('hrm_get_payroll_summary', $toolNames);
    }

    public function test_t1_r1_1_02_execute_readonly_mcp_tool_via_json_rpc_and_audit_log(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedHsCodeWithRegulation('8471.30.20', [
            'description' => 'Komputer jinjing (laptop) portabel',
            'duty_bm' => 0.00,
            'duty_ppn' => 11.00,
            'duty_pph' => 2.50,
        ]);

        $docUser = $this->createUserWithRole('R-DOC');
        $token = $this->createMcpToken($docUser, ['customs:read']);

        $response = $this->withToken($token)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 'req-102',
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_check_hs_code',
                'arguments' => ['query' => '8471.30.20'],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('jsonrpc', '2.0')
            ->assertJsonPath('id', 'req-102')
            ->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.code', '8471.30.20');

        $log = McpCallLog::latest('created_at')->first();
        $this->assertNotNull($log);
        $this->assertSame('customs_check_hs_code', $log->tool);
        $this->assertSame('SUCCESS', $log->result_status);
        $this->assertNotNull($log->credential_id);
    }

    public function test_t1_r1_1_03_open_mcp_sse_stream_with_valid_token(): void
    {
        $this->seedRolesAndPermissions();
        $docUser = $this->createUserWithRole('R-DOC');
        $token = $this->createMcpToken($docUser, ['customs:read']);

        $response = $this->withToken($token)->get('/api/mcp/sse');

        $response->assertStatus(200);
        $this->assertStringContainsString('text/event-stream', (string) $response->headers->get('Content-Type'));

        $streamBody = $response->streamedContent();
        $this->assertStringContainsString('event: endpoint', $streamBody);
        $this->assertStringContainsString('/api/mcp/execute?sessionId=', $streamBody);
    }

    public function test_t1_r1_1_04_execute_rest_mcp_check_hs_with_valid_token(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedHsCodeWithRegulation('8452.29.00', [
            'description' => 'Mesin jahit industri lainnya',
            'duty_bm' => 5.00,
        ]);

        $docUser = $this->createUserWithRole('R-DOC');
        $token = $this->createMcpToken($docUser, ['customs:read']);

        $response = $this->withToken($token)->postJson('/api/mcp/check-hs', [
            'hs_code' => '8452.29.00',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'data']);
    }

    public function test_t1_r1_1_05_execute_mcp_approve_action_with_target_type_by_owner(): void
    {
        $this->seedRolesAndPermissions();
        $owner = $this->createUserWithRole('R-OWN');
        $token = $this->createMcpToken($owner, ['finance:approve']);

        $shipment = $this->createRealisticShipment();
        $bill = VendorBill::create([
            'vendor_type' => 'SHIPPING_LINE',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-E2E-105',
            'amount' => 4500000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);

        $response = $this->withToken($token)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 'req-105',
            'tool' => 'mcp_approve_action',
            'arguments' => [
                'target_type' => 'vendor_bill',
                'target_id' => $bill->id,
                'decision' => 'APPROVE',
                'notes' => 'Disetujui oleh Owner via MCP',
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.ref_no', 'VB-E2E-105');

        $freshBill = $bill->fresh();
        $this->assertContains($freshBill->status, ['APPROVED', 'APPROVED_FOR_PAYMENT']);
        $this->assertNotEquals('PENDING', $freshBill->status);

        $this->assertDatabaseHas('mcp_call_logs', [
            'tool' => 'mcp_approve_action',
            'result_status' => 'SUCCESS',
        ]);
    }

    // =========================================================================
    // Feature 2 - R1.2: CEISA API Auth & Webhook Secret (Tier 1 Happy-Path)
    // =========================================================================

    public function test_t1_r1_2_01_authenticated_get_ceisa_kurs_with_document_view_scope(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeCeisa();

        $docUser = $this->createUserWithRole('R-DOC');
        $token = $this->createMcpToken($docUser, ['customs:read']);

        $response = $this->withToken($token)->getJson('/api/v1/ceisa/kurs/USD');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('kode_valuta', 'USD');

        $this->assertGreaterThan(0, (float) $response->json('nilai_kurs'));
        $this->assertDatabaseHas('ceisa_api_logs', [
            'method' => 'GET',
            'is_success' => 1,
        ]);
    }

    public function test_t1_r1_2_02_authenticated_get_ceisa_dokumen_status(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeCeisa();

        $spvUser = $this->createUserWithRole('R-DOC-SPV');
        $token = $this->createMcpToken($spvUser, ['customs:read']);

        $doc = $this->createCeisaDocument([
            'nomor_aju' => '04032001234520261128000001',
            'status' => 'SUBMITTED',
        ]);

        $response = $this->withToken($token)->getJson("/api/v1/ceisa/dokumen/{$doc->nomor_aju}/status");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nomor_aju', $doc->nomor_aju);

        $this->assertSame('SPPB', $doc->fresh()->status);
        $this->assertDatabaseHas('ceisa_api_logs', [
            'nomor_aju' => $doc->nomor_aju,
            'is_success' => 1,
        ]);
    }

    public function test_t1_r1_2_03_authenticated_post_ceisa_bc20_submit(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeCeisa(['config' => ['mock_mode' => false, 'read_only' => false]]);

        $spvUser = $this->createUserWithRole('R-DOC-SPV');
        $token = $this->createMcpToken($spvUser, ['customs:submit']);

        $payload = [
            'kode_kantor' => '040300',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 15850.00,
            'fob' => 25000.00,
            'freight' => 1200.00,
            'asuransi' => 125.00,
            'bruto' => 8500.00,
            'netto' => 7800.00,
            'supplier_nama' => 'SHENZHEN EXPORT CO LTD',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-E2E-BC20-001',
            'invoice_date' => now()->subDays(2)->toDateString(),
            'nama_sarana_pengangkut' => 'MV MAERSK PRIOK',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [
                [
                    'hs_code' => '84522900',
                    'uraian' => 'Industrial Sewing Machine DDL-8700',
                    'jumlah' => 50,
                    'satuan' => 'UNIT',
                    'netto' => 7800.00,
                    'cif' => 26325.00,
                ],
            ],
        ];

        $response = $this->withToken($token)->postJson('/api/v1/ceisa/bc-20/submit', $payload);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'SUBMITTED');

        $nomorAju = $response->json('nomor_aju');
        $this->assertNotEmpty($nomorAju);
        $this->assertDatabaseHas('ceisa_documents', [
            'nomor_aju' => $nomorAju,
            'jenis_dokumen' => '20',
            'status' => 'SUBMITTED',
        ]);
        $this->assertDatabaseHas('ceisa_api_logs', [
            'nomor_aju' => $nomorAju,
            'method' => 'POST',
            'is_success' => 1,
        ]);
    }

    public function test_t1_r1_2_04_valid_ceisa_webhook_updates_document_and_shipment_stage(): void
    {
        $this->seedRolesAndPermissions();
        Config::set('ceisa.api.webhook_secret', 'e2e-ceisa-webhook-secret');

        $ceisaDoc = $this->createCeisaDocument([
            'nomor_aju' => '04032001234520261128000004',
            'status' => 'SUBMITTED',
        ]);
        $shipment = $this->createRealisticShipment(null, null, [
            'ceisa_document_id' => $ceisaDoc->id,
            'status_tahap' => 'CEISA_SUBMITTED',
        ]);

        $response = $this->postSignedCeisaWebhook([
            'nomorAju' => $ceisaDoc->nomor_aju,
            'nomorDaftar' => '019999',
            'tanggalDaftar' => now()->toDateString(),
            'jalur' => 'HIJAU',
            'dataRespon' => [
                [
                    'kodeRespon' => 'SPPB',
                    'nomorRespon' => 'SPPB-040300-2026-99999',
                    'tanggalRespon' => now()->toDateString(),
                    'keterangan' => 'SPPB Diterbitkan (Jalur Hijau)',
                ],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('document_updated', true);

        $ceisaDoc->refresh();
        $shipment->refresh();

        $this->assertSame('SPPB', $ceisaDoc->status);
        $this->assertSame('HIJAU', $ceisaDoc->jalur);
        $this->assertSame('019999', $ceisaDoc->nomor_daftar);
        $this->assertSame('TRAFFIC_SPPB', $shipment->status_tahap);
        $this->assertSame('HIJAU', $shipment->customs_channel);

        $this->assertDatabaseHas('ceisa_api_logs', [
            'nomor_aju' => $ceisaDoc->nomor_aju,
            'endpoint' => '/api/v1/ceisa/webhook',
            'status_code' => 200,
            'is_success' => 1,
        ]);
    }

    public function test_t1_r1_2_05_authenticated_post_ceisa_kurs_sync_with_setting_manage_scope(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeCeisa();

        $admin = $this->createUserWithRole('R-ADM');
        $token = $this->createMcpToken($admin, ['customs:write']);

        $response = $this->withToken($token)->postJson('/api/v1/ceisa/kurs/sync');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'message', 'data' => ['USD', 'EUR', 'CNY', 'JPY', 'SGD']]);

        $this->assertGreaterThanOrEqual(1, CeisaExchangeRate::where('kode_valuta', 'USD')->count());
    }

    // =========================================================================
    // Feature 3 - R1.3: Meta WABA HMAC & Schema Align (Tier 1 Happy-Path)
    // =========================================================================

    public function test_t1_r1_3_01_meta_webhook_verification_challenge_succeeds(): void
    {
        Config::set('services.meta.verify_token', 'GENIE_WHATSAPP_SECURE_TOKEN_2026');

        $response = $this->get('/api/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=GENIE_WHATSAPP_SECURE_TOKEN_2026&hub.challenge=123456');

        $response->assertStatus(200);
        $this->assertSame('123456', $response->getContent());
    }

    public function test_t1_r1_3_02_inbound_whatsapp_webhook_with_valid_hmac_persists_conversation_and_message(): void
    {
        Config::set('services.meta.app_secret', 'e2e-meta-app-secret');

        $response = $this->postSignedMetaWebhook([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'contacts' => [['profile' => ['name' => 'Budi Importir']]],
                        'messages' => [[
                            'id' => 'wamid.inbound.001',
                            'from' => '6281234567890',
                            'type' => 'text',
                            'text' => ['body' => 'Halo admin'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'processed')
            ->assertJsonPath('from', '6281234567890');

        $channel = DB::table('crm_channels')->where('kind', 'WHATSAPP')->first();
        $this->assertNotNull($channel);

        $conversation = CrmConversation::where('channel_id', $channel->id)->first();
        $this->assertNotNull($conversation);

        $message = CrmMessage::where('conversation_id', $conversation->id)->first();
        $this->assertNotNull($message);
        $this->assertSame('INBOUND', $message->direction);
        $this->assertSame('Halo admin', $message->body);
        $this->assertSame('CLIENT', $message->sent_by);
    }

    public function test_t1_r1_3_03_inbound_status_bl_autoreply_uses_active_portal_token(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeMetaWaba();
        Config::set('services.meta.app_secret', 'e2e-meta-app-secret');

        $shipment = $this->createRealisticShipment(null, null, [
            'nomor_bl_awb' => 'BL-PRIOK-001',
            'portal_token' => 'TRK-ABC-2026',
            'portal_expires_at' => now()->addDays(7),
        ]);

        $response = $this->postSignedMetaWebhook([
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'contacts' => [['profile' => ['name' => 'Client Status Checker']]],
                        'messages' => [[
                            'id' => 'wamid.inbound.002',
                            'from' => '6281234567890',
                            'text' => ['body' => 'Status BL-PRIOK-001'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $response->assertStatus(200)->assertJsonPath('status', 'processed');

        Http::assertSent(function ($request) use ($shipment) {
            $body = (string) ($request->data()['text']['body'] ?? '');
            return str_contains($request->url(), 'graph.facebook.com/v19.0/')
                && str_contains($request->url(), '/messages')
                && str_contains($body, '/portal/track/TRK-ABC-2026')
                && !str_contains($body, $shipment->id);
        });

        $outbound = CrmMessage::where('direction', 'OUTBOUND')->where('sent_by', 'BOT')->first();
        $this->assertNotNull($outbound);
        $this->assertStringContainsString('/portal/track/TRK-ABC-2026', $outbound->body);
    }

    public function test_t1_r1_3_04_outbound_whatsapp_test_with_configured_meta_waba(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeMetaWaba();

        $this->actingAsRole('R-CS');

        $response = $this->post('/whatsapp/test', [
            'test_phone' => '081234567890',
            'test_message' => 'Uji kirim notifikasi SPPB via Meta WABA',
        ]);

        $response->assertRedirect(route('whatsapp.index'))
            ->assertSessionHas('success');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://graph.facebook.com/v19.0/100987654321098/messages'
                && $request->hasHeader('Authorization', 'Bearer e2e-meta-waba-token')
                && ($request->data()['to'] ?? null) === '6281234567890';
        });
    }

    public function test_t1_r1_3_05_inbound_webhook_reuses_existing_conversation_thread(): void
    {
        Config::set('services.meta.app_secret', 'e2e-meta-app-secret');

        $this->postSignedMetaWebhook([
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'contacts' => [['profile' => ['name' => 'Siti Exporter']]],
                        'messages' => [[
                            'id' => 'wamid.thread.001',
                            'from' => '6281234567890',
                            'text' => ['body' => 'Pesan pertama'],
                        ]],
                    ],
                ]],
            ]],
        ])->assertStatus(200);

        $this->postSignedMetaWebhook([
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'contacts' => [['profile' => ['name' => 'Siti Exporter']]],
                        'messages' => [[
                            'id' => 'wamid.thread.002',
                            'from' => '6281234567890',
                            'text' => ['body' => 'Pesan kedua'],
                        ]],
                    ],
                ]],
            ]],
        ])->assertStatus(200);

        $this->assertSame(1, CrmConversation::count());
        $conversation = CrmConversation::firstOrFail();
        $this->assertSame(2, CrmMessage::where('conversation_id', $conversation->id)->count());
    }
}
