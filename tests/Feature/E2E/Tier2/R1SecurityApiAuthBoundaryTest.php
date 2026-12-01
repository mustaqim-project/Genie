<?php

namespace Tests\Feature\E2E\Tier2;

use App\Models\CeisaDocument;
use App\Models\CrmMessage;
use App\Models\McpCallLog;
use App\Models\McpCredential;
use App\Models\Shipment;
use App\Models\VendorBill;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\Feature\E2E\E2ETestCase;

class R1SecurityApiAuthBoundaryTest extends E2ETestCase
{
    // =========================================================================
    // Feature 1 — R1.1: MCP API Auth & Scope (Tier 2 Boundary / Negative)
    // =========================================================================

    public function test_t2_r1_1_01_reject_unauthenticated_mcp_execute_and_discovery_endpoints(): void
    {
        $this->seedRolesAndPermissions();
        $shipment = $this->createRealisticShipment();

        $this->getJson('/api/mcp/tools')->assertStatus(401);
        $this->getJson('/api/mcp/manifest')->assertStatus(401);
        $this->get('/api/mcp/sse')->assertStatus(401);

        $this->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_delete_record',
                'arguments' => [
                    'entity_type' => 'SHIPMENT',
                    'entity_id' => $shipment->id,
                    'reason' => 'Unauthorized delete attempt',
                ],
            ],
        ])->assertStatus(401)
            ->assertJsonPath('error.code', -32001);

        $this->assertDatabaseHas('shipments', [
            'id' => $shipment->id,
            'deleted_at' => null,
        ]);
        $this->assertSame(0, McpCallLog::count());
    }

    public function test_t2_r1_1_02_reject_unauthenticated_rest_mcp_endpoints(): void
    {
        $this->seedRolesAndPermissions();
        $shipment = $this->createRealisticShipment();

        $this->postJson('/api/mcp/parse-packing-list', ['raw_text' => 'ITEM A 10 PCS'])->assertStatus(401);
        $this->postJson('/api/mcp/check-hs', ['query' => '84713020'])->assertStatus(401);
        $this->postJson("/api/mcp/shipments/{$shipment->id}/detect-hs", ['raw_text' => 'ITEM A'])->assertStatus(401);
        $this->postJson("/api/mcp/shipments/{$shipment->id}/generate-declaration")->assertStatus(401);
    }

    public function test_t2_r1_1_03_reject_revoked_and_expired_mcp_tokens(): void
    {
        $this->seedRolesAndPermissions();
        $owner = $this->createUserWithRole('R-OWN');

        $revokedGen = McpCredential::generateToken($owner, 'Revoked MCP Token', ['*']);
        $revokedGen['model']->update(['revoked_at' => now()->subSecond()]);

        $this->withToken($revokedGen['token'])->getJson('/api/mcp/tools')->assertStatus(401);
        $this->withToken($revokedGen['token'])->get('/api/mcp/sse')->assertStatus(401);
        $this->withToken($revokedGen['token'])->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/list',
        ])->assertStatus(401);

        $expiredToken = $this->createMcpToken($owner, ['*'], 'Expired MCP Token', now()->subMinute());

        $this->withToken($expiredToken)->getJson('/api/mcp/tools')->assertStatus(401);
        $this->withToken($expiredToken)->postJson('/api/mcp/check-hs', ['query' => '84713020'])->assertStatus(401);
        $this->withToken($expiredToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/list',
        ])->assertStatus(401);
    }

    public function test_t2_r1_1_04_reject_insufficient_scope_on_destructive_and_write_mcp_calls(): void
    {
        $this->seedRolesAndPermissions();
        $docUser = $this->createUserWithRole('R-DOC');
        $readOnlyToken = $this->createMcpToken($docUser, ['customs:read']);

        $shipment = $this->createRealisticShipment();

        $this->withToken($readOnlyToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_delete_record',
                'arguments' => [
                    'entity_type' => 'SHIPMENT',
                    'entity_id' => $shipment->id,
                    'reason' => 'Scope escalation test',
                ],
            ],
        ])->assertStatus(403)
            ->assertJsonPath('error.code', -32003);

        $this->withToken($readOnlyToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'tools/call',
            'params' => [
                'name' => 'cashbank_record_mutation',
                'arguments' => ['amount' => 1000000],
            ],
        ])->assertStatus(403)
            ->assertJsonPath('error.code', -32003);

        $this->withToken($readOnlyToken)->postJson('/api/mcp/parse-packing-list', ['raw_text' => 'TEST'])->assertStatus(403);
        $this->withToken($readOnlyToken)->postJson("/api/mcp/shipments/{$shipment->id}/detect-hs", ['raw_text' => 'TEST'])->assertStatus(403);
        $this->withToken($readOnlyToken)->postJson("/api/mcp/shipments/{$shipment->id}/generate-declaration")->assertStatus(403);

        $this->assertNotNull(Shipment::find($shipment->id));
    }

    public function test_t2_r1_1_05_reject_mcp_approve_action_mismatched_scope_and_invalid_target_type(): void
    {
        $this->seedRolesAndPermissions();
        $owner = $this->createUserWithRole('R-OWN');
        $finUser = $this->createUserWithRole('R-FIN');

        $shipment = $this->createRealisticShipment(overrides: ['status_tahap' => 'DOC_COLLECTING']);
        $bill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-E2E-205',
            'amount' => 15000000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);

        // 1. Token with finance:approve scope cannot approve CUSTOMS_DECLARATION
        $finScopeToken = $this->createMcpToken($owner, ['finance:approve']);
        $this->withToken($finScopeToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 6,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_approve_action',
                'arguments' => [
                    'target_type' => 'CUSTOMS_DECLARATION',
                    'target_id' => $shipment->project_no,
                    'decision' => 'APPROVE',
                ],
            ],
        ])->assertStatus(403)
            ->assertJsonPath('error.code', -32003);

        $this->assertSame('DOC_COLLECTING', $shipment->fresh()->status_tahap);

        // 2. Read-only finance token owned by R-FIN cannot invoke mcp_approve_action
        $finReadToken = $this->createMcpToken($finUser, ['finance:read']);
        $this->withToken($finReadToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 7,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_approve_action',
                'arguments' => [
                    'target_type' => 'vendor_bill',
                    'target_id' => $bill->id,
                    'decision' => 'APPROVE',
                ],
            ],
        ])->assertStatus(403);

        $this->assertSame('PENDING', $bill->fresh()->status);

        // 3. Unknown target_type rejected cleanly by tool/controller
        $fullOwnerToken = $this->createMcpToken($owner, ['*']);
        $unknownResp = $this->withToken($fullOwnerToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 8,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_approve_action',
                'arguments' => [
                    'target_type' => 'unknown_type',
                    'target_id' => $bill->id,
                    'decision' => 'APPROVE',
                ],
            ],
        ]);

        $this->assertContains($unknownResp->getStatusCode(), [200, 422]);
        if ($unknownResp->getStatusCode() === 200) {
            $unknownResp->assertJsonPath('result.structured_data.success', false);
            $this->assertNotEmpty($unknownResp->json('result.structured_data.error'));
        }
    }

    // =========================================================================
    // Feature 2 — R1.2: CEISA API Auth & Webhook Secret (Tier 2 Boundary)
    // =========================================================================

    public function test_t2_r1_2_01_reject_unauthenticated_ceisa_h2h_endpoints(): void
    {
        $this->seedRolesAndPermissions();

        $this->getJson('/api/v1/ceisa/kurs/USD')->assertStatus(401);
        $this->getJson('/api/v1/ceisa/tarif-hs/84713020')->assertStatus(401);
        $this->getJson('/api/v1/ceisa/dokumen/04032001234520261128000001/status')->assertStatus(401);
        $this->postJson('/api/v1/ceisa/bc-20/submit', [])->assertStatus(401);
        $this->postJson('/api/v1/ceisa/bc-30/submit', [])->assertStatus(401);
        $this->postJson('/api/v1/ceisa/kurs/sync')->assertStatus(401);
        $this->postJson('/api/v1/ceisa/tarif-hs/sync')->assertStatus(401);
    }

    public function test_t2_r1_2_02_enforce_permission_isolation_on_ceisa_sync_and_submit_endpoints(): void
    {
        $this->seedRolesAndPermissions();
        Config::set('ceisa.api.read_only', false);
        Config::set('ceisa.api.h2h_api_key', 'e2e-h2h-readonly-key');

        $docUser = $this->createUserWithRole('R-DOC'); // has document.view, lacks setting.manage & ceisa.submit
        $docWildcardToken = $this->createMcpToken($docUser, ['*']);

        // R-DOC denied setting.manage sync endpoints & ceisa.submit endpoints
        $this->withToken($docWildcardToken)->postJson('/api/v1/ceisa/kurs/sync')->assertStatus(403);
        $this->withToken($docWildcardToken)->postJson('/api/v1/ceisa/tarif-hs/sync')->assertStatus(403);
        $this->withToken($docWildcardToken)->postJson('/api/v1/ceisa/bc-20/submit', [])->assertStatus(403);
        $this->withToken($docWildcardToken)->postJson('/api/v1/ceisa/bc-30/submit', [])->assertStatus(403);

        // H2H API key cannot invoke mutating endpoints
        $this->postJson('/api/v1/ceisa/bc-20/submit', [], ['X-API-Key' => 'e2e-h2h-readonly-key'])->assertStatus(403);
        $this->postJson('/api/v1/ceisa/kurs/sync', [], ['X-API-Key' => 'e2e-h2h-readonly-key'])->assertStatus(403);
    }

    public function test_t2_r1_2_03_reject_ceisa_webhook_with_missing_or_wrong_secret(): void
    {
        $this->seedRolesAndPermissions();
        Config::set('ceisa.api.webhook_secret', 'strict-ceisa-webhook-secret');

        $ceisaDoc = $this->createCeisaDocument([
            'nomor_aju' => '04032001234520261128000013',
            'status' => 'SUBMITTED',
        ]);

        // Missing secret header
        $this->postJson('/api/v1/ceisa/webhook', [
            'nomorAju' => $ceisaDoc->nomor_aju,
            'sppb' => ['nomorSppb' => 'SPOOF-001'],
        ])->assertStatus(401);

        // Wrong secret header
        $this->postSignedCeisaWebhook([
            'nomorAju' => $ceisaDoc->nomor_aju,
            'sppb' => ['nomorSppb' => 'SPOOF-002'],
        ], 'wrong-webhook-secret')->assertStatus(401);

        $this->assertSame('SUBMITTED', $ceisaDoc->fresh()->status);
        $this->assertDatabaseHas('ceisa_api_logs', [
            'nomor_aju' => $ceisaDoc->nomor_aju,
            'endpoint' => '/api/v1/ceisa/webhook',
            'status_code' => 401,
            'is_success' => 0,
        ]);
    }

    public function test_t2_r1_2_04_fail_closed_ceisa_webhook_when_secret_unconfigured(): void
    {
        $this->seedRolesAndPermissions();
        Config::set('ceisa.api.webhook_secret', '');

        $ceisaDoc = $this->createCeisaDocument([
            'nomor_aju' => '04032001234520261128000014',
            'status' => 'DRAFT',
        ]);

        $response = $this->postJson('/api/v1/ceisa/webhook', [
            'nomorAju' => $ceisaDoc->nomor_aju,
            'dataRespon' => [['kodeRespon' => 'SPPB', 'nomorRespon' => 'SPOOF-EMPTY-SECRET']],
        ]);

        $this->assertContains($response->getStatusCode(), [401, 403]);
        $this->assertSame('DRAFT', $ceisaDoc->fresh()->status);
    }

    public function test_t2_r1_2_05_zero_auth_header_bleed_or_session_fallback_across_ceisa_requests(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeCeisa();
        Config::set('ceisa.api.h2h_api_key', 'e2e-h2h-key-bleed-test');

        // Request 1: Authenticated via X-API-Key
        $this->getJson('/api/v1/ceisa/kurs/USD', ['X-API-Key' => 'e2e-h2h-key-bleed-test'])
            ->assertStatus(200);

        // Request 2 immediately after without X-API-Key: MUST NOT bleed prior auth
        $this->getJson('/api/v1/ceisa/kurs/USD')->assertStatus(401);

        // Request 3: Web session actingAs user WITHOUT API token/key must still return 401
        $this->actingAsRole('R-OWN');
        $this->getJson('/api/v1/ceisa/kurs/USD')->assertStatus(401);
    }

    // =========================================================================
    // Feature 3 — R1.3: Meta WABA HMAC & Schema Align (Tier 2 Boundary)
    // =========================================================================

    public function test_t2_r1_3_01_reject_meta_webhook_verification_with_wrong_or_empty_verify_token(): void
    {
        Config::set('services.meta.verify_token', 'GENIE_WHATSAPP_SECURE_TOKEN_2026');
        $this->get('/api/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=wrong-token&hub.challenge=abc')
            ->assertStatus(403);

        Config::set('services.meta.verify_token', '');
        $this->get('/api/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=GENIE_WHATSAPP_SECURE_TOKEN_2026&hub.challenge=abc')
            ->assertStatus(403);
    }

    public function test_t2_r1_3_02_reject_inbound_meta_webhook_with_missing_signature(): void
    {
        Config::set('services.meta.app_secret', 'e2e-meta-app-secret');

        $raw = json_encode([
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'messages' => [[
                            'from' => '6281234567890',
                            'text' => ['body' => 'Unsigned spoof message'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $response = $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $raw);

        $this->assertContains($response->getStatusCode(), [401, 403]);
        $this->assertSame(0, CrmMessage::count());
    }

    public function test_t2_r1_3_03_reject_inbound_meta_webhook_with_tampered_payload_or_mismatched_hmac(): void
    {
        $secret = 'e2e-meta-app-secret';
        Config::set('services.meta.app_secret', $secret);

        $bodyA = json_encode([
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'messages' => [[
                            'from' => '6281234567890',
                            'text' => ['body' => 'Original message'],
                        ]],
                    ],
                ]],
            ]],
        ]);
        $bodyB = json_encode([
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'messages' => [[
                            'from' => '6281234567890',
                            'text' => ['body' => 'Tampered message'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $sigForBodyA = $this->makeMetaWabaSignature($bodyA, $secret);

        $response = $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sigForBodyA,
        ], $bodyB);

        $this->assertContains($response->getStatusCode(), [401, 403]);
        $this->assertSame(0, CrmMessage::count());
    }

    public function test_t2_r1_3_04_fail_closed_inbound_meta_webhook_when_app_secret_unset_in_production(): void
    {
        Config::set('app.env', 'production');
        Config::set('services.meta.app_secret', '');

        $raw = json_encode([
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'messages' => [[
                            'from' => '6281234567890',
                            'text' => ['body' => 'Prod bypass attempt'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $response = $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . hash_hmac('sha256', $raw, ''),
        ], $raw);

        $this->assertContains($response->getStatusCode(), [401, 403]);
        $this->assertSame(0, CrmMessage::count());
    }

    public function test_t2_r1_3_05_outbound_meta_waba_fails_closed_when_unconfigured_in_production(): void
    {
        $this->seedRolesAndPermissions();
        Config::set('app.env', 'production');
        Config::set('services.meta.token', '');
        Config::set('services.meta.phone_number_id', '');
        Http::fake();

        $this->actingAsRole('R-CS');

        $response = $this->post('/whatsapp/test', [
            'test_phone' => '081234567890',
            'test_message' => 'Test fail closed outbound',
        ]);

        $response->assertRedirect(route('whatsapp.index'))
            ->assertSessionMissing('success')
            ->assertSessionHas('warning');

        Http::assertNothingSent();

        // Non-CRM role (R-FLD) also blocked with 403
        $this->actingAsRole('R-FLD');
        $this->post('/whatsapp/test', [
            'test_phone' => '081234567890',
            'test_message' => 'Unauthorized broadcast test',
        ])->assertStatus(403);
    }
}
