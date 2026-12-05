<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\HsCode;
use App\Models\McpCredential;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class McpStreamableHttpConnectorTest extends TestCase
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
    }

    public function test_streamable_http_and_legacy_endpoints_never_return_405_for_supported_methods(): void
    {
        $token = McpCredential::generateToken($this->admin, 'Connector Method Matrix', ['*'])['token'];

        $endpoints = [
            '/api/mcp',
            '/api/mcp/sse',
            '/api/mcp/execute',
            "/api/mcp/connect/{$token}",
        ];

        $initPayload = [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-03-26',
                'clientInfo' => ['name' => 'openai-mcp', 'version' => '1.0.0'],
            ],
        ];

        foreach ($endpoints as $uri) {
            $postRes = $this->withToken($token)->postJson($uri, $initPayload);
            $this->assertNotEquals(405, $postRes->getStatusCode(), "POST {$uri} should never return 405");
            $postRes->assertStatus(200)
                ->assertJsonPath('result.protocolVersion', '2025-03-26')
                ->assertHeader('Mcp-Session-Id');

            $getRes = $this->withToken($token)->get($uri);
            $this->assertNotEquals(405, $getRes->getStatusCode(), "GET {$uri} should never return 405");
            $getRes->assertStatus(200);
            $this->assertStringContainsString('text/event-stream', (string) $getRes->headers->get('Content-Type'));

            $optionsRes = $this->options($uri);
            $this->assertNotEquals(405, $optionsRes->getStatusCode(), "OPTIONS {$uri} should never return 405");
            $this->assertContains($optionsRes->getStatusCode(), [200, 204]);

            $deleteRes = $this->withToken($token)
                ->withHeader('Mcp-Session-Id', 'sess-test-405')
                ->delete($uri);
            $this->assertNotEquals(405, $deleteRes->getStatusCode(), "DELETE {$uri} should never return 405");
            $deleteRes->assertStatus(204);
        }
    }

    public function test_chatgpt_streamable_http_handshake_and_tool_schemas_work_in_production_via_connect_url(): void
    {
        $token = McpCredential::generateToken($this->admin, 'ChatGPT Custom Connector', ['*'], 'openai')['token'];
        $connectUri = "/api/mcp/connect/{$token}";

        $originalEnv = $this->app['env'];
        try {
            $this->app['env'] = 'production';
            Config::set('security.mcp_allow_query_token', false);

            // Raw ?token= remains blocked in production by default
            $this->postJson("/api/mcp/sse?token={$token}", [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'initialize',
            ])->assertStatus(401);

            // Opt-in flag allows query token when explicitly enabled
            Config::set('security.mcp_allow_query_token', true);
            $this->postJson("/api/mcp/sse?token={$token}", [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'initialize',
                'params' => ['protocolVersion' => '2025-06-18'],
            ])->assertStatus(200)
                ->assertJsonPath('result.protocolVersion', '2025-06-18');

            Config::set('security.mcp_allow_query_token', false);

            // Tokenized path /api/mcp/connect/{token} works in production with No-Auth ChatGPT Custom Connector
            $initRes = $this->postJson($connectUri, [
                'jsonrpc' => '2.0',
                'id' => 10,
                'method' => 'initialize',
                'params' => [
                    'protocolVersion' => '2025-03-26',
                    'capabilities' => [],
                    'clientInfo' => ['name' => 'ChatGPT', 'version' => '1.0'],
                ],
            ]);

            $initRes->assertStatus(200)
                ->assertJsonPath('jsonrpc', '2.0')
                ->assertJsonPath('id', 10)
                ->assertJsonPath('result.protocolVersion', '2025-03-26')
                ->assertHeader('Mcp-Session-Id')
                ->assertHeader('MCP-Protocol-Version', '2025-03-26');

            $sessionId = (string) $initRes->headers->get('Mcp-Session-Id');
            $this->assertNotEmpty($sessionId);

            // notifications/initialized returns 202 with empty body
            $notifRes = $this->withHeader('Mcp-Session-Id', $sessionId)
                ->postJson($connectUri, [
                    'jsonrpc' => '2.0',
                    'method' => 'notifications/initialized',
                ]);
            $notifRes->assertStatus(202)
                ->assertHeader('Mcp-Session-Id', $sessionId);
            $this->assertSame('', $notifRes->getContent());

            // Optional capability discovery probes return valid 200 JSON-RPC results
            $this->withHeader('Mcp-Session-Id', $sessionId)
                ->postJson($connectUri, ['jsonrpc' => '2.0', 'id' => 11, 'method' => 'resources/list'])
                ->assertStatus(200)
                ->assertJsonPath('result.resources', []);

            $this->withHeader('Mcp-Session-Id', $sessionId)
                ->postJson($connectUri, ['jsonrpc' => '2.0', 'id' => 12, 'method' => 'resources/templates/list'])
                ->assertStatus(200)
                ->assertJsonPath('result.resourceTemplates', []);

            $this->withHeader('Mcp-Session-Id', $sessionId)
                ->postJson($connectUri, ['jsonrpc' => '2.0', 'id' => 13, 'method' => 'prompts/list'])
                ->assertStatus(200)
                ->assertJsonPath('result.prompts', []);

            $this->withHeader('Mcp-Session-Id', $sessionId)
                ->postJson($connectUri, [
                    'jsonrpc' => '2.0',
                    'id' => 14,
                    'method' => 'logging/setLevel',
                    'params' => ['level' => 'info'],
                ])
                ->assertStatus(200);

            // tools/list returns valid JSON Schemas: zero "properties":[] and every array has items
            $toolsRes = $this->withHeader('Mcp-Session-Id', $sessionId)
                ->postJson($connectUri, ['jsonrpc' => '2.0', 'id' => 15, 'method' => 'tools/list'])
                ->assertStatus(200);

            $rawToolsJson = (string) $toolsRes->getContent();
            $this->assertStringNotContainsString('"properties":[]', $rawToolsJson);
            $this->assertStringContainsString('"name":"finance_get_summary"', $rawToolsJson);

            $decodedTools = json_decode($rawToolsJson, true);
            $toolsByName = [];
            foreach ($decodedTools['result']['tools'] as $tool) {
                $toolsByName[$tool['name']] = $tool;
            }
            $this->assertSame([], $toolsByName['finance_get_summary']['inputSchema']['properties']);
            $this->assertStringContainsString('"finance_get_summary"', $rawToolsJson);
            $this->assertArrayHasKey('items', $toolsByName['customs_manage_bc20']['inputSchema']['properties']['products']);
            $this->assertArrayHasKey('items', $toolsByName['customs_manage_bc30']['inputSchema']['properties']['products']);
            $this->assertArrayHasKey('items', $toolsByName['customs_match_product_hs']['inputSchema']['properties']['products']);
            $this->assertArrayHasKey('items', $toolsByName['finance_manage_invoice']['inputSchema']['properties']['items']);

            // tools/call executes cleanly and logs to mcp_call_logs
            $callRes = $this->withHeader('Mcp-Session-Id', $sessionId)
                ->postJson($connectUri, [
                    'jsonrpc' => '2.0',
                    'id' => 16,
                    'method' => 'tools/call',
                    'params' => [
                        'name' => 'customs_check_hs_code',
                        'arguments' => ['query' => '8430.69.00'],
                    ],
                ]);
            $callRes->assertStatus(200)
                ->assertJsonPath('result.isError', false)
                ->assertJsonPath('result.structured_data.success', true);

            $this->assertDatabaseHas('mcp_call_logs', [
                'tool' => 'customs_check_hs_code',
                'result_status' => 'SUCCESS',
                'provider' => 'openai',
            ]);

            // JSON-RPC batch (notification + ping) returns 200 JSON array containing only non-null responses
            $batchRes = $this->withHeader('Mcp-Session-Id', $sessionId)
                ->postJson($connectUri, [
                    ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
                    ['jsonrpc' => '2.0', 'id' => 'batch-ping', 'method' => 'ping'],
                ]);
            $batchRes->assertStatus(200);
            $batchJson = $batchRes->json();
            $this->assertCount(1, $batchJson);
            $this->assertSame('batch-ping', $batchJson[0]['id']);

            // SSE GET on tokenized connector points endpoint back to tokenized connector
            $sseRes = $this->get($connectUri);
            $sseRes->assertStatus(200)
                ->assertHeader('Mcp-Session-Id');
            $this->assertStringContainsString("/api/mcp/connect/{$token}?sessionId=", $sseRes->streamedContent());

            // DELETE closes session cleanly
            $this->withHeader('Mcp-Session-Id', $sessionId)
                ->delete($connectUri)
                ->assertStatus(204);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_unauthenticated_and_invalid_tokens_fail_closed_with_401_or_403_never_405(): void
    {
        // Unauthenticated requests fail closed with 401 + WWW-Authenticate, never 405
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])
            ->assertStatus(401)
            ->assertHeader('WWW-Authenticate', 'Bearer realm="GENIE MCP"')
            ->assertJsonPath('error.code', -32001);

        $this->postJson('/api/mcp/sse', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])
            ->assertStatus(401)
            ->assertHeader('WWW-Authenticate', 'Bearer realm="GENIE MCP"');

        $this->get('/api/mcp')
            ->assertStatus(401)
            ->assertHeader('WWW-Authenticate', 'Bearer realm="GENIE MCP"');

        $this->delete('/api/mcp')
            ->assertStatus(401)
            ->assertHeader('WWW-Authenticate', 'Bearer realm="GENIE MCP"');

        // Invalid token in tokenized URL -> 401
        $this->postJson('/api/mcp/connect/genie_mcp_invalid_token_123', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'initialize',
        ])->assertStatus(401);

        // Revoked token -> 401
        $revoked = McpCredential::generateToken($this->admin, 'Revoked Connect', ['*']);
        $revoked['model']->update(['revoked_at' => now()->subMinute()]);
        $this->postJson("/api/mcp/connect/{$revoked['token']}", [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'initialize',
        ])->assertStatus(401);

        // Expired token -> 401
        $expired = McpCredential::generateToken($this->admin, 'Expired Connect', ['*'], 'all', now()->subMinute());
        $this->postJson("/api/mcp/connect/{$expired['token']}", [
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'initialize',
        ])->assertStatus(401);

        // Mobile token -> 403
        $mobileCred = McpCredential::generateToken($this->admin, 'Mobile Token Blocked', ['*'], 'mobile-app');
        $this->postJson("/api/mcp/connect/{$mobileCred['token']}", [
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'initialize',
        ])->assertStatus(403)
            ->assertJsonPath('error.code', -32003);

        // Insufficient scope on tokenized URL -> 403
        $limitedToken = McpCredential::generateToken($this->admin, 'Limited Scope Connect', ['shipment:read'])['token'];
        $this->postJson("/api/mcp/connect/{$limitedToken}", [
            'jsonrpc' => '2.0',
            'id' => 6,
            'method' => 'tools/call',
            'params' => [
                'name' => 'customs_check_hs_code',
                'arguments' => ['query' => '8430.69.00'],
            ],
        ])->assertStatus(403)
            ->assertJsonPath('error.code', -32003);
    }

    public function test_bc20_write_operations_succeed_with_ops_preset_token_and_persist_kurs_valuta_form_e_pos_and_seri9(): void
    {
        // Token dengan preset Operasional lama (customs:read + customs:create, tanpa customs:write)
        $opsToken = McpCredential::generateToken(
            $this->admin,
            'Ops Preset Token',
            ['customs:read', 'customs:create'],
            'openai'
        )['token'];
        $readOnlyToken = McpCredential::generateToken(
            $this->admin,
            'ReadOnly Customs Token',
            ['customs:read'],
            'openai'
        )['token'];
        $connectUri = "/api/mcp/connect/{$opsToken}";

        $barang9 = [];
        for ($i = 1; $i <= 9; $i++) {
            $barang9[] = [
                'hs_code' => '84306900',
                'uraian' => "ITEM TEST SERI #{$i}",
                'jumlah' => 10,
                'satuan' => 'SET',
                'netto' => 100,
                'bruto' => 110,
                'fob' => 1000,
            ];
        }

        $originalEnv = $this->app['env'];
        try {
            $this->app['env'] = 'production';

            // Create draft PIB 9 seri
            $createRes = $this->postJson($connectUri, [
                'jsonrpc' => '2.0',
                'id' => 100,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'customs_manage_bc20',
                    'arguments' => [
                        'action' => 'create',
                        'data' => [
                            'kode_kantor' => '040300',
                            'kode_valuta' => 'USD',
                            'ndbm_kurs' => 15800,
                            'pos_bc11' => '0001',
                            'barang' => $barang9,
                        ],
                    ],
                ],
            ])->assertStatus(200)
                ->assertJsonPath('result.structured_data.success', true);

            $docId = (string) $createRes->json('result.structured_data.document_id');
            $this->assertNotEmpty($docId);

            // 1. Update lengkap (nilai, kurs, tanggal Form E, pos_bc11)
            $updFull = $this->postJson($connectUri, [
                'jsonrpc' => '2.0',
                'id' => 101,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'customs_manage_bc20',
                    'arguments' => [
                        'action' => 'update',
                        'document_id' => $docId,
                        'data' => [
                            'fob' => 12000,
                            'freight' => 500,
                            'asuransi' => 100,
                            'kurs' => 2250,
                            'kode_valuta' => 'CNY',
                            'form_e_no' => 'FE-2026-8899',
                            'form_e_date' => '2026-12-01',
                            'pos_bc11' => '0042',
                        ],
                    ],
                ],
            ])->assertStatus(200)
                ->assertJsonPath('result.structured_data.success', true)
                ->assertJsonPath('result.structured_data.kode_valuta', 'CNY')
                ->assertJsonPath('result.structured_data.ndbm_kurs', 2250);

            $this->assertSame(12600.0, (float) $updFull->json('result.structured_data.total_nilai'));

            $freshDoc = \App\Models\CeisaDocument::findOrFail($docId);
            $this->assertSame('CNY', $freshDoc->kode_valuta);
            $this->assertSame(2250.0, (float) $freshDoc->ndbm_kurs);
            $this->assertSame(2250.0, (float) ($freshDoc->raw_payload['ndpbm'] ?? 0));
            $this->assertSame('0042', $freshDoc->pos_bc11);
            $dok861 = collect($freshDoc->raw_payload['dokumen'] ?? [])->firstWhere('kodeDokumen', '861');
            $this->assertNotNull($dok861);
            $this->assertSame('FE-2026-8899', $dok861['nomorDokumen']);
            $this->assertSame('2026-12-01', $dok861['tanggalDokumen']);

            // 2. Update hanya kurs & kodeValuta (camelCase)
            $updKurs = $this->postJson($connectUri, [
                'jsonrpc' => '2.0',
                'id' => 102,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'customs_manage_bc20',
                    'arguments' => [
                        'action' => 'update',
                        'document_id' => $docId,
                        'data' => [
                            'kodeValuta' => 'EUR',
                            'ndpbm' => 17150,
                        ],
                    ],
                ],
            ])->assertStatus(200)
                ->assertJsonPath('result.structured_data.success', true)
                ->assertJsonPath('result.structured_data.kode_valuta', 'EUR')
                ->assertJsonPath('result.structured_data.ndbm_kurs', 17150);

            $freshDoc->refresh();
            $this->assertSame('EUR', $freshDoc->kode_valuta);
            $this->assertSame(17150.0, (float) ($freshDoc->raw_payload['ndpbm'] ?? 0));

            // 3. Edit alias hanya kurs & kode_valuta
            $this->postJson($connectUri, [
                'jsonrpc' => '2.0',
                'id' => 103,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'manage_pib',
                    'arguments' => [
                        'action' => 'edit',
                        'document_id' => $docId,
                        'data' => [
                            'kode_valuta' => 'USD',
                            'kurs' => 16125,
                        ],
                    ],
                ],
            ])->assertStatus(200)
                ->assertJsonPath('result.structured_data.success', true)
                ->assertJsonPath('result.structured_data.kode_valuta', 'USD')
                ->assertJsonPath('result.structured_data.ndbm_kurs', 16125);

            // 4. Koreksi langsung seri #9 (upsert_item seri_barang=9 + camelCase aliases)
            $upsertRes = $this->postJson($connectUri, [
                'jsonrpc' => '2.0',
                'id' => 104,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'customs_manage_bc20',
                    'arguments' => [
                        'action' => 'upsert_item',
                        'document_id' => $docId,
                        'seri_barang' => 9,
                        'item' => [
                            'posTarif' => '84136090',
                            'uraianBarang' => 'HYDRAULIC PUMP SERI 9 CORRECTED',
                            'jumlahSatuan' => 25,
                            'nilaiFob' => 4500,
                        ],
                    ],
                ],
            ])->assertStatus(200)
                ->assertJsonPath('result.structured_data.success', true)
                ->assertJsonPath('result.structured_data.operation', 'UPDATED')
                ->assertJsonPath('result.structured_data.seri_barang', 9)
                ->assertJsonPath('result.structured_data.total_barang', 9);

            $this->assertSame('84136090', $upsertRes->json('result.structured_data.item.posTarif'));
            $this->assertSame('HYDRAULIC PUMP SERI 9 CORRECTED', $upsertRes->json('result.structured_data.item.uraian'));
            $this->assertSame(25, (int) $upsertRes->json('result.structured_data.item.jumlahSatuan'));

            // Dual-Gate Negative: ReadOnly token ditolak 403 untuk semua aksi tulis
            foreach (['update', 'edit', 'upsert_item', 'remove_item'] as $blockedAction) {
                $this->postJson("/api/mcp/connect/{$readOnlyToken}", [
                    'jsonrpc' => '2.0',
                    'id' => 105,
                    'method' => 'tools/call',
                    'params' => [
                        'name' => 'customs_manage_bc20',
                        'arguments' => ['action' => $blockedAction, 'document_id' => $docId],
                    ],
                ])->assertStatus(403)
                    ->assertJsonPath('error.code', -32003);
            }

            // Dual-Gate Negative: Ops token tanpa customs:submit ditolak 403 untuk submit & delete_draft
            foreach (['submit', 'delete_draft'] as $restrictedAction) {
                $this->postJson($connectUri, [
                    'jsonrpc' => '2.0',
                    'id' => 106,
                    'method' => 'tools/call',
                    'params' => [
                        'name' => 'customs_manage_bc20',
                        'arguments' => ['action' => $restrictedAction, 'document_id' => $docId],
                    ],
                ])->assertStatus(403)
                    ->assertJsonPath('error.code', -32003);
            }
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_web_mcp_hub_displays_chatgpt_streamable_connect_url(): void
    {
        $response = $this->actingAs($this->admin)->get(route('settings.mcp'));
        $response->assertStatus(200)
            ->assertSee('/api/mcp/connect')
            ->assertSee('ChatGPT / Remote Connector')
            ->assertSee('customs:write');
    }
}
