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

    public function test_web_mcp_hub_displays_chatgpt_streamable_connect_url(): void
    {
        $response = $this->actingAs($this->admin)->get(route('settings.mcp'));
        $response->assertStatus(200)
            ->assertSee('/api/mcp/connect')
            ->assertSee('ChatGPT / Remote Connector');
    }
}
