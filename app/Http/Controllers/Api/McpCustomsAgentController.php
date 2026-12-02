<?php

namespace App\Http\Controllers\Api;

use App\Domain\Mcp\Tools\McpToolRegistry;
use App\Http\Controllers\Controller;
use App\Models\McpCredential;
use App\Models\Shipment;
use App\Services\Ceisa\CeisaHsCodeService;
use App\Services\Shipment\DocumentExtractionService;
use App\Services\Shipment\ShipmentWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class McpCustomsAgentController extends Controller
{
    protected DocumentExtractionService $extractionService;
    protected CeisaHsCodeService $hsCodeService;
    protected ShipmentWorkflowService $workflowService;
    protected McpToolRegistry $toolRegistry;

    public function __construct(
        DocumentExtractionService $extractionService,
        CeisaHsCodeService $hsCodeService,
        ShipmentWorkflowService $workflowService,
        McpToolRegistry $toolRegistry
    ) {
        $this->extractionService = $extractionService;
        $this->hsCodeService = $hsCodeService;
        $this->workflowService = $workflowService;
        $this->toolRegistry = $toolRegistry;
    }

    /**
     * Payload Internal Daftar Tools MCP (digunakan oleh Controller Web Hub & API)
     *
     * @return array<string, mixed>
     */
    public function getToolsPayload(): array
    {
        return [
            'tools' => $this->toolRegistry->getFormattedTools(),
            'server' => [
                'name' => 'GENIE AI Agent & Enterprise ERP MCP Server',
                'version' => '3.0.0',
                'ceisa_openapi_version' => 'v2.0',
                'status' => 'ONLINE',
                'total_tools' => count($this->toolRegistry->getAllTools()),
            ],
        ];
    }

    /**
     * MCP Tools Definition Specification
     * Format Model Context Protocol (MCP) untuk AI Agent (Claude, Antigravity, AutoGen, Cursor, dll)
     */
    public function tools(Request $request): JsonResponse
    {
        $auth = $this->requireMcpAuth($request);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        return response()->json($this->getToolsPayload());
    }

    /**
     * Otentikasi Token Akses MCP dari Request
     * Mendukung: Header "Authorization: Bearer <token>", "X-MCP-Token", "?token=<token>", atau "?api_key=<token>".
     * Mengembalikan:
     * - McpCredential jika token valid & pemilik user aktif
     * - JsonResponse (403) jika user tidak ditemukan atau tidak aktif
     * - false jika token dikirim tetapi invalid/kedaluwarsa/dicabut
     * - null jika tidak ada token yang dikirim
     */
    protected function authenticateMcpToken(Request $request): false|null|McpCredential|JsonResponse
    {
        $rawToken = $request->bearerToken()
            ?? $request->header('X-MCP-Token');

        if (!$rawToken && !app()->isProduction()) {
            $rawToken = $request->query('token')
                ?? $request->query('api_key')
                ?? $request->input('token');
        }

        if (!$rawToken) {
            return null;
        }

        $token = trim((string) $rawToken);
        if (str_starts_with($token, 'Bearer ')) {
            $token = substr($token, 7);
        }

        if ($token === '') {
            return false;
        }

        $hash = hash('sha256', $token);
        $credential = McpCredential::with('user.roles.permissions')->where('token_hash', $hash)->first();

        if (!$credential || !$credential->isValid()) {
            return false;
        }

        $providerHint = strtolower((string) ($credential->provider_hint ?? ''));
        if (str_starts_with($providerHint, 'mobile') || str_starts_with($token, 'genie_mob_')) {
            return response()->json([
                'error' => 'Forbidden: Token Mobile API tidak valid untuk endpoint MCP Server.',
                'status' => 403,
            ], 403);
        }

        if (!$credential->user || !$credential->user->is_active) {
            return response()->json([
                'error' => 'Forbidden: Pengguna terkait token tidak aktif atau tidak ditemukan.',
                'status' => 403,
            ], 403);
        }

        $credential->markAsUsed();
        $request->attributes->set('mcp_credential', $credential);
        \Illuminate\Support\Facades\Auth::setUser($credential->user);

        return $credential;
    }

    /**
     * Wajibkan kredensial MCP valid dan (opsional) salah satu scope izin yang diminta.
     *
     * @param array<int, string> $requiredScopes
     */
    protected function requireMcpAuth(Request $request, array $requiredScopes = [], array $requiredPermissions = []): McpCredential|JsonResponse
    {
        $auth = $this->authenticateMcpToken($request);

        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        if (!($auth instanceof McpCredential)) {
            return response()->json([
                'error' => 'Unauthorized: Token MCP wajib disertakan, valid, dan aktif.',
                'status' => 401,
            ], 401);
        }

        if (!empty($requiredScopes) && !$auth->hasAnyScope($requiredScopes)) {
            return response()->json([
                'error' => 'Forbidden: Token MCP tidak memiliki izin yang diperlukan (' . implode(', ', $requiredScopes) . ').',
                'status' => 403,
            ], 403);
        }

        if (!empty($requiredPermissions) && $auth->user && !$auth->user->isSuperAdmin() && !$auth->user->hasRole(['R-OWN', 'R-ADM'])) {
            if (!$auth->user->hasAnyPermission($requiredPermissions)) {
                return response()->json([
                    'error' => 'Forbidden: Akun pemilik token MCP tidak memiliki izin RBAC yang diperlukan (' . implode(', ', $requiredPermissions) . ').',
                    'status' => 403,
                ], 403);
            }
        }

        return $auth;
    }

    protected function recordRestMcpLog(McpCredential $auth, string $tool, array $args, string $status = 'SUCCESS'): void
    {
        try {
            \App\Models\McpCallLog::create([
                'credential_id' => $auth->id,
                'tool' => $tool,
                'args' => $args,
                'result_status' => $status,
                'provider' => $auth->provider_hint ?? 'rest-mcp',
                'created_at' => now(),
            ]);
            if (!in_array($tool, ['check_hs_code'], true)) {
                \App\Models\AuditLog::record("MCP_REST_{$tool}", 'McpCredential', $auth->id, null, [
                    'tool' => $tool,
                    'status' => $status,
                ], $auth->user_id);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat REST MCP log: ' . $e->getMessage());
        }
    }

    /**
     * MCP Server-Sent Events (SSE) Transport Endpoint
     * Standar resmi Anthropic MCP HTTP SSE Transport untuk Cursor, Claude Desktop Remote, dan Antigravity.
     */
    public function sse(Request $request)
    {
        $auth = $this->requireMcpAuth($request);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        $sessionId = (string) \Illuminate\Support\Str::uuid();
        $postEndpoint = url("/api/mcp/execute?sessionId={$sessionId}");

        $response = new \Symfony\Component\HttpFoundation\StreamedResponse(function () use ($postEndpoint) {
            echo "event: endpoint\n";
            echo "data: " . $postEndpoint . "\n\n";
            if (ob_get_level() > 0) ob_flush();
            flush();
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache, no-transform');
        $response->headers->set('Connection', 'keep-alive');
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }

    /**
     * Generic MCP JSON-RPC Protocol Router
     */
    public function execute(Request $request): JsonResponse
    {
        $id = $request->input('id');
        $auth = $this->authenticateMcpToken($request);

        if ($auth instanceof JsonResponse) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => [
                    'code' => -32003,
                    'message' => 'Forbidden: Pengguna terkait token tidak aktif atau tidak ditemukan.',
                ],
            ], 403);
        }

        if (!($auth instanceof McpCredential)) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => [
                    'code' => -32001,
                    'message' => 'Unauthorized: Token MCP wajib disertakan, valid, dan aktif.',
                ],
            ], 401);
        }

        $method = $request->input('method') ?? ($request->has('tool') ? 'tools/call' : null);
        $params = $request->input('params', []);

        // Handshake Inisialisasi MCP Standard
        if ($method === 'initialize') {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'protocolVersion' => '2024-11-05',
                    'serverInfo' => [
                        'name' => 'genie-customs-mcp',
                        'version' => '2.5.0',
                    ],
                    'capabilities' => [
                        'tools' => [
                            'listChanged' => false,
                        ],
                    ],
                    'instructions' => 'GENIE Customs AI Agent & BTKI MCP Server. Gunakan tool parse_packing_list untuk mencocokkan HS code otomatis dari dokumen, check_hs_code untuk validasi pos tarif & lartas, dan generate_customs_declaration untuk membuat draf PIB/PEB resmi CEISA 4.0.',
                ],
            ]);
        }

        if ($method === 'ping') {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => new \stdClass(),
            ]);
        }

        if ($method === 'tools/list') {
            $toolsData = $this->getToolsPayload();
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'tools' => $toolsData['tools'] ?? [],
                ],
            ]);
        }

        if ($method === 'tools/call') {
            $toolName = $params['name'] ?? $request->input('tool') ?? null;
            $args = $params['arguments'] ?? $request->input('arguments') ?? $request->input('params', []);

            if (!$toolName || !$this->toolRegistry->hasTool($toolName)) {
                return response()->json([
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'error' => [
                        'code' => -32601,
                        'message' => "Tool MCP '{$toolName}' tidak ditemukan dalam katalog sistem GENIE.",
                    ],
                ], 404);
            }

            // Otorisasi Granular berbasis Scope MCP Token + RBAC User Pemilik Token (Dual Gate)
            $argsArray = is_array($args) ? $args : [];
            $requiredScopes = $this->getRequiredScopesForTool((string) $toolName, $argsArray);
            if (!$auth->hasAnyScope($requiredScopes)) {
                $joinedScopes = implode(', ', $requiredScopes);
                return response()->json([
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'error' => [
                        'code' => -32003,
                        'message' => "Forbidden: Token MCP '{$auth->name}' tidak memiliki izin yang diperlukan untuk mengeksekusi '{$toolName}'. Izin yang dibutuhkan: [{$joinedScopes}]. Silakan perbarui hak akses token di Pengaturan MCP GENIE.",
                    ],
                ], 403);
            }

            $requiredPermissions = $this->getRequiredPermissionsForTool((string) $toolName, $argsArray);
            $owner = $auth->user;
            if (!empty($requiredPermissions) && $owner && !$owner->isSuperAdmin() && !$owner->hasRole(['R-OWN', 'R-ADM'])) {
                $hasUserPerm = false;
                foreach ($requiredPermissions as $perm) {
                    if ($owner->hasPermission($perm)) {
                        $hasUserPerm = true;
                        break;
                    }
                }
                if (!$hasUserPerm) {
                    return response()->json([
                        'jsonrpc' => '2.0',
                        'id' => $id,
                        'error' => [
                            'code' => -32003,
                            'message' => "Forbidden: Akun pemilik token MCP tidak memiliki izin RBAC yang diperlukan untuk '{$toolName}'.",
                        ],
                    ], 403);
                }
            }

            $idempotencyKey = trim((string) ($request->header('Idempotency-Key') ?: ($argsArray['idempotency_key'] ?? '')));
            $isWriteTool = !preg_match('/^(get_|list_|read_|search_|check_|verify_)/i', (string) $toolName);
            if ($isWriteTool && $idempotencyKey !== '' && \Illuminate\Support\Facades\Schema::hasTable('mcp_idempotency_keys')) {
                $cachedKey = \Illuminate\Support\Facades\DB::table('mcp_idempotency_keys')
                    ->where('idempotency_key', $idempotencyKey)
                    ->where('tool_name', (string) $toolName)
                    ->first();
                if ($cachedKey) {
                    $cachedResult = json_decode((string) $cachedKey->response_json, true) ?? [];
                    return response()->json([
                        'jsonrpc' => '2.0',
                        'id' => $id,
                        'result' => [
                            'content' => [
                                ['type' => 'text', 'text' => json_encode($cachedResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)],
                            ],
                            'structured_data' => $cachedResult,
                            'idempotent_replay' => true,
                            'isError' => isset($cachedResult['error']) || (($cachedResult['success'] ?? true) === false),
                        ],
                    ]);
                }
            }

            try {
                $tool = $this->toolRegistry->getTool($toolName);
                $toolResult = $tool->execute(is_array($args) ? $args : []);
            } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
                return response()->json([
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'error' => [
                        'code' => -32003,
                        'message' => $e->getMessage() ?: 'Forbidden: Anda tidak memiliki otorisasi untuk mengeksekusi aksi ini.',
                    ],
                ], 403);
            } catch (\Throwable $e) {
                Log::error("MCP Tool Execution Error [{$toolName}]: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
                $toolResult = [
                    'success' => false,
                    'error' => "Eksekusi tool '{$toolName}' gagal: " . $e->getMessage(),
                ];
            }

            $hasToolError = isset($toolResult['error']) || (($toolResult['success'] ?? true) === false);

            if ($isWriteTool && !$hasToolError && $idempotencyKey !== '' && \Illuminate\Support\Facades\Schema::hasTable('mcp_idempotency_keys')) {
                try {
                    \Illuminate\Support\Facades\DB::table('mcp_idempotency_keys')->insert([
                        'id' => (string) \Illuminate\Support\Str::uuid(),
                        'idempotency_key' => $idempotencyKey,
                        'tool_name' => (string) $toolName,
                        'actor_user_id' => $owner?->id,
                        'response_json' => json_encode($toolResult, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'created_at' => now(),
                    ]);
                } catch (\Throwable) {
                }
            }

            // Catat log audit pemanggilan tool ke database
            try {
                \App\Models\McpCallLog::create([
                    'credential_id' => ($auth instanceof \App\Models\McpCredential) ? $auth->id : null,
                    'tool' => (string) $toolName,
                    'args' => is_array($args) ? $args : [],
                    'result_status' => $hasToolError ? 'ERROR' : 'SUCCESS',
                    'provider' => ($auth instanceof \App\Models\McpCredential) ? $auth->provider_hint : 'internal-web',
                    'created_at' => now(),
                ]);
                if ($isWriteTool) {
                    \App\Models\AuditLog::record(
                        "MCP_EXECUTE_{$toolName}",
                        'McpCredential',
                        ($auth instanceof \App\Models\McpCredential) ? $auth->id : null,
                        null,
                        ['tool' => $toolName, 'status' => $hasToolError ? 'ERROR' : 'SUCCESS'],
                        $owner?->id
                    );
                }
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat MCP call log: ' . $e->getMessage());
            }

            // Standar format respon MCP tool call
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => json_encode($toolResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        ],
                    ],
                    'structured_data' => $toolResult,
                    'isError' => $hasToolError,
                ],
            ]);
        }

        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => -32600,
                'message' => "Metode '{$method}' tidak didukung. Harap gunakan 'initialize', 'tools/list', atau 'tools/call'.",
            ],
        ], 400);
    }

    /**
     * 1. Tool Endpoint: parse_packing_list
     */
    public function parsePackingList(Request $request): JsonResponse
    {
        $auth = $this->requireMcpAuth($request, ['customs:create', 'customs:write', 'customs:*', '*'], ['document.create', 'document.edit']);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }
        $this->recordRestMcpLog($auth, 'parse_packing_list', ['direction' => $request->input('direction', 'IMPORT_BC20')]);

        $rawText = $request->input('raw_text');
        $direction = $request->input('direction', 'IMPORT_BC20');
        $model = $request->input('model') ?? $request->input('ai_model');

        // Jika upload file via multipart
        if ($request->hasFile('file')) {
            $validator = Validator::make($request->all(), [
                'file' => 'file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Format file packing list tidak diizinkan. Gunakan PDF, JPG, JPEG, PNG, WEBP, XLSX, XLS, CSV, atau TXT (maks 20MB).',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $file = $request->file('file');
            $result = $this->extractionService->parsePackingListContent($file, $direction, $model);
            return response()->json($result);
        }

        // Jika upload file via base64
        if ($request->filled('file_base64')) {
            $base64 = (string) $request->input('file_base64');
            $rawName = (string) $request->input('file_name', 'upload_' . time() . '.pdf');
            $prepared = $this->prepareValidatedBase64Upload($base64, $rawName);
            if ($prepared instanceof JsonResponse) {
                return $prepared;
            }

            try {
                $result = $this->extractionService->parsePackingListContent($prepared['uploadedFile'], $direction, $model);
                return response()->json($result);
            } finally {
                @unlink($prepared['tmpPath']);
            }
        }

        // Jika teks mentah
        if (!empty($rawText)) {
            $result = $this->extractionService->parsePackingListContent($rawText, $direction, $model);
            return response()->json($result);
        }

        return response()->json([
            'success' => false,
            'message' => 'Harap sertakan file, file_base64, atau raw_text packing list.',
        ], 422);
    }

    /**
     * 2. Tool Endpoint: check_hs_code
     */
    public function checkHs(Request $request): JsonResponse
    {
        $auth = $this->requireMcpAuth($request, ['customs:read', 'customs:*', '*'], ['document.view']);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }
        $this->recordRestMcpLog($auth, 'check_hs_code', ['query' => $request->input('query') ?? $request->input('hs_code') ?? $request->input('text')]);

        $query = $request->input('query') ?? $request->input('hs_code') ?? $request->input('text');
        $direction = $request->input('direction');
        $model = $request->input('model') ?? $request->input('ai_model');

        if (empty($query)) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter query atau hs_code wajib diisi.',
            ], 422);
        }

        // Coba klasifikasi via AI jika ada model atau query berupa deskripsi komoditas
        if ($model || !preg_match('/^[0-9\.\s\-]{4,12}$/', trim($query))) {
            try {
                /** @var \App\Services\Ai\OpenAiCustomsService $aiService */
                $aiService = app(\App\Services\Ai\OpenAiCustomsService::class);
                $result = $aiService->classifyCommodity($query, $model, $direction);
                return response()->json([
                    'success' => true,
                    'data' => $result,
                ]);
            } catch (\Throwable $e) {
                Log::warning('AI checkHs error, falling back to rule service: ' . $e->getMessage());
            }
        }

        $result = $this->hsCodeService->classifyCommodity($query, $direction);

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * 3. Tool Endpoint: detect_shipment_customs
     */
    public function detectShipmentCustoms(string $id, Request $request): JsonResponse
    {
        $auth = $this->requireMcpAuth($request, ['customs:create', 'customs:write', 'customs:*', '*'], ['document.create', 'document.edit']);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }
        $this->recordRestMcpLog($auth, 'detect_shipment_customs', ['shipment_id' => $id]);

        if ($request->hasFile('file')) {
            $validator = Validator::make($request->all(), [
                'file' => 'file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Format file tidak diizinkan. Gunakan PDF, JPG, JPEG, PNG, WEBP, XLSX, XLS, CSV, atau TXT (maks 20MB).',
                    'errors' => $validator->errors(),
                ], 422);
            }
        }

        $tmpBase64Path = null;
        $file = $request->hasFile('file') ? $request->file('file') : null;

        if (!$file && $request->filled('file_base64')) {
            $base64 = (string) $request->input('file_base64');
            $rawName = (string) $request->input('file_name', 'upload_' . time() . '.pdf');
            $prepared = $this->prepareValidatedBase64Upload($base64, $rawName);
            if ($prepared instanceof JsonResponse) {
                return $prepared;
            }
            $file = $prepared['uploadedFile'];
            $tmpBase64Path = $prepared['tmpPath'];
        }

        try {
            $shipment = Shipment::where('id', $id)
                ->orWhere('shipment_number', $id)
                ->orWhere('project_no', $id)
                ->firstOrFail();

            $rawText = $request->input('raw_text');
            $items = $this->workflowService->detectHsCodeFromPackingList($shipment, $rawText, $file);
        } finally {
            if ($tmpBase64Path) {
                @unlink($tmpBase64Path);
            }
        }
        $shipment->refresh();

        // Evaluasi kepatuhan dokumen
        $verification = $this->hsCodeService->verifyPackingList($shipment);

        return response()->json([
            'success' => true,
            'message' => 'Berhasil mendeteksi pos tarif barang & menyinkronkan dokumen lartas pada shipment.',
            'shipment_id' => $shipment->id,
            'shipment_number' => $shipment->shipment_number ?? $shipment->project_no,
            'detected_type' => $shipment->type,
            'declaration_recommendation' => $shipment->type === 'EXPORT' ? 'PEB (BC 3.0)' : 'PIB (BC 2.0)',
            'items_count' => count($items),
            'items' => $items,
            'lartas_compliance' => [
                'is_all_lartas_complete' => $shipment->is_all_lartas_documents_complete,
                'total_required_documents' => $shipment->itemCustomsDocuments->count(),
                'missing_documents_count' => $shipment->itemCustomsDocuments->where('status', 'MISSING')->count(),
                'required_documents' => $shipment->itemCustomsDocuments->map(fn($d) => [
                    'id' => $d->id,
                    'kode_dokumen' => $d->kode_dokumen,
                    'nama_dokumen' => $d->nama_dokumen,
                    'instansi' => $d->instansi_penerbit,
                    'item' => $d->item->uraian_barang ?? '-',
                    'hs_code' => $d->item->kode_hs ?? '-',
                    'status' => $d->status,
                    'is_mandatory' => $d->is_mandatory,
                ]),
            ],
            'discrepancies' => $verification['discrepancies'] ?? [],
        ]);
    }

    /**
     * 4. Tool Endpoint: generate_customs_declaration
     */
    public function generateDeclaration(string $id, Request $request): JsonResponse
    {
        $auth = $this->requireMcpAuth($request, ['customs:create', 'customs:write', 'customs:*', '*'], ['document.create', 'document.edit']);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }
        $this->recordRestMcpLog($auth, 'generate_customs_declaration', ['shipment_id' => $id]);

        $shipment = Shipment::with(['documents', 'items', 'client', 'vendor'])
            ->where('id', $id)
            ->orWhere('shipment_number', $id)
            ->orWhere('project_no', $id)
            ->firstOrFail();

        if ($shipment->items->isEmpty()) {
            $this->workflowService->detectHsCodeFromPackingList($shipment);
            $shipment->refresh();
        }

        $doc = $this->hsCodeService->generatePibOrPebFromPackingList($shipment);

        return response()->json([
            'success' => true,
            'message' => "Draft deklarasi pabean BC {$doc->jenis_dokumen} ({$doc->nomor_aju}) berhasil digenerate.",
            'declaration_type' => $doc->jenis_dokumen === '20' ? 'PIB (BC 2.0 IMPOR)' : 'PEB (BC 3.0 EKSPOR)',
            'nomor_aju' => $doc->nomor_aju,
            'document_id' => $doc->id,
            'total_billing' => $doc->total_billing,
            'header_dokumen_count' => count($doc->payload['dokumen'] ?? []),
            'items_count' => count($doc->payload['barang'] ?? []),
            'lartas_complete' => $shipment->is_all_lartas_documents_complete,
        ]);
    }

    /**
     * Dapatkan daftar scopes/izin yang valid untuk mengeksekusi tool MCP tertentu.
     *
     * @param string $toolName
     * @param array<string, mixed> $args
     * @return array<int, string>
     */
    protected function getRequiredScopesForTool(string $toolName, array $args = []): array
    {
        return match ($toolName) {
            // Customs (CEISA 4.0 & BTKI)
            'customs_check_hs_code', 'check_hs_code' => ['customs:read', 'customs:*', '*'],
            'customs_detect_shipment', 'detect_shipment', 'detect_shipment_customs' => ['customs:create', 'customs:write', 'customs:*', '*'],
            'customs_get_kurs_pajak' => ['customs:read', 'customs:*', '*'],
            'customs_check_ceisa_status' => ['customs:read', 'customs:*', '*'],
            'customs_audit_bc20', 'customs_audit_bc30' => ['customs:read', 'customs:*', '*'],
            'customs_parse_packing_list', 'parse_packing_list' => ['customs:create', 'customs:write', 'customs:*', '*'],
            'customs_generate_declaration', 'generate_customs_declaration', 'generate_declaration' => ['customs:create', 'customs:write', 'customs:*', '*'],

            // Shipment Operasional
            'shipment_list_projects' => ['shipment:read', 'shipment:*', '*'],
            'shipment_get_detail' => ['shipment:read', 'shipment:*', '*'],
            'shipment_create_project' => ['shipment:create', 'shipment:write', 'shipment:*', '*'],
            'shipment_update_status' => ['shipment:update', 'shipment:write', 'shipment:*', '*'],

            // DO & Pelayaran
            'do_manage_workflow' => ['do:manage', 'do:write', 'do:*', '*'],

            // Traffic & Armada
            'traffic_track_containers' => ['traffic:read', 'traffic:*', '*'],
            'traffic_assign_fleet' => ['traffic:update', 'traffic:write', 'traffic:*', '*'],

            // Keuangan & Billing
            'finance_get_summary' => ['finance:read', 'finance:*', '*'],
            'finance_get_cash_bank_balances', 'cashbank_get_balances' => ['finance:read', 'finance:*', '*'],
            'finance_manage_invoice' => ['finance:create', 'finance:write', 'finance:*', '*'],
            'finance_manage_vendor_bill' => ['finance:create', 'finance:write', 'finance:*', '*'],
            'finance_record_cash_mutation', 'cashbank_record_mutation' => ['finance:create', 'finance:write', 'finance:*', '*'],

            // Akuntansi & Pajak
            'accounting_get_profit_loss' => ['accounting:read', 'accounting:*', 'finance:read', 'finance:*', '*'],
            'tax_get_summary' => ['tax:read', 'tax:*', 'finance:read', 'finance:*', '*'],

            // CRM & Notifikasi
            'crm_search_clients' => ['crm:read', 'crm:*', '*'],
            'crm_send_whatsapp' => ['crm:communicate', 'crm:write', 'crm:*', '*'],

            // HRM & Kepegawaian
            'hrm_get_attendance_summary' => ['hrm:read', 'hrm:*', '*'],
            'hrm_get_payroll_summary' => ['hrm:read', 'hrm:*', '*'],
            'hrm_enterprise_manage' => match (strtolower((string) ($args['action'] ?? ''))) {
                'workforce_analytics', 'list', 'summary', 'get_summary', '' => ['hrm:read', 'hrm:*', '*'],
                default => ['hrm:write', 'hrm:approve', 'hrm:*', '*'],
            },

            // Enterprise Expansion Tools (dipisahkan ketat antara aksi read dan write)
            'sales_tracking_manage' => match (strtolower((string) ($args['action'] ?? ''))) {
                'live_status', 'targets', 'summary', 'dashboard', '' => ['crm:read', 'crm:*', '*'],
                default => ['crm:write', 'crm:*', '*'],
            },
            'core_risk_and_pull' => match (strtolower((string) ($args['action'] ?? ''))) {
                'system_sources', 'risk_overview', 'pull_preview', 'audit_summary', '' => ['shipment:read', 'shipment:*', '*'],
                default => ['shipment:write', 'shipment:*', '*'],
            },
            'accounting_reports' => ['accounting:read', 'accounting:*', 'finance:read', 'finance:*', '*'],
            'asset_manage' => match (strtolower((string) ($args['action'] ?? ''))) {
                'list', 'summary', 'detail', '' => ['asset:read', 'asset:*', 'hrm:*', '*'],
                default => ['asset:write', 'asset:*', 'hrm:*', '*'],
            },
            'project_todo_manage' => match (strtolower((string) ($args['action'] ?? ''))) {
                'list', 'list_projects', 'list_todos', 'summary', '' => ['project:read', 'project:*', '*'],
                default => ['project:write', 'project:*', '*'],
            },
            'calendar_manage' => match (strtolower((string) ($args['action'] ?? ''))) {
                'list', 'list_events', 'upcoming', '' => ['calendar:read', 'calendar:*', '*'],
                default => ['calendar:write', 'calendar:*', '*'],
            },
            'system_settings_manage' => match (strtolower((string) ($args['action'] ?? 'get_all'))) {
                'get_all' => ['settings:read', 'settings:*', '*'],
                default => ['settings:write', 'settings:*', '*'],
            },

            // Persetujuan / Governance Actions
            'mcp_list_pending_approvals' => ['approval:read', 'governance:approve', 'customs:approve', 'finance:approve', 'hrm:approve', '*'],
            'mcp_approve_action' => match (strtoupper((string) ($args['target_type'] ?? ''))) {
                'CUSTOMS_DECLARATION' => ['customs:approve', 'governance:approve', '*'],
                'VENDOR_BILL', 'CLIENT_INVOICE', 'CASH_ADVANCE' => ['finance:approve', 'governance:approve', '*'],
                'LEAVE_REQUEST' => ['hrm:approve', 'governance:approve', '*'],
                default => ['governance:approve', '*'],
            },

            // Penghapusan Data / Void Record
            'mcp_delete_record' => match (strtoupper((string) ($args['entity_type'] ?? ''))) {
                'SHIPMENT' => ['shipment:delete', 'governance:delete', '*'],
                'INVOICE', 'VENDOR_BILL' => ['finance:delete', 'governance:delete', '*'],
                'CLIENT' => ['crm:delete', 'governance:delete', '*'],
                default => ['governance:delete', '*'],
            },

            default => ['*'],
        };
    }

    /**
     * Pemetaan permission RBAC user (Dual Gate bersama Scope Token MCP).
     * Mengembalikan array permission code yang salah satunya harus dimiliki owner token.
     */
    protected function getRequiredPermissionsForTool(string $toolName, array $args = []): array
    {
        return match ($toolName) {
            'customs_check_hs_code', 'check_hs_code', 'customs_get_kurs_pajak', 'customs_check_ceisa_status',
            'customs_audit_bc20', 'customs_audit_bc30' => ['document.view'],
            'customs_parse_packing_list', 'parse_packing_list', 'customs_detect_shipment',
            'detect_shipment', 'detect_shipment_customs' => ['document.create', 'document.edit', 'document.verify'],
            'customs_generate_declaration', 'generate_customs_declaration', 'generate_declaration' => ['document.create', 'document.edit'],
            'shipment_list_projects', 'shipment_get_detail' => ['document.view', 'do.view', 'traffic.view'],
            'shipment_create_project' => ['document.create'],
            'shipment_update_status' => ['document.edit', 'do.manage', 'traffic.manage'],
            'do_manage_workflow' => ['do.manage', 'do.process', 'do.release'],
            'traffic_track_containers' => ['traffic.view'],
            'traffic_assign_fleet' => ['traffic.manage', 'traffic.process'],
            'finance_get_summary', 'finance_get_cash_bank_balances', 'cashbank_get_balances' => ['finance.view'],
            'finance_manage_invoice' => ['finance.invoice', 'finance.manage'],
            'finance_manage_vendor_bill' => ['finance.bill', 'finance.manage'],
            'finance_record_cash_mutation', 'cashbank_record_mutation' => ['finance.manage', 'accounting.manage'],
            'accounting_get_profit_loss', 'accounting_reports', 'tax_get_summary' => ['accounting.view', 'finance.view'],
            'crm_search_clients' => ['crm.view'],
            'crm_send_whatsapp' => ['crm.manage'],
            'hrm_get_attendance_summary', 'hrm_get_payroll_summary' => ['hrm.view'],
            'hrm_enterprise_manage' => match (strtolower((string) ($args['action'] ?? ''))) {
                'workforce_analytics', 'list', 'summary', 'get_summary', '' => ['hrm.view'],
                default => ['hrm.manage'],
            },
            'sales_tracking_manage' => match (strtolower((string) ($args['action'] ?? ''))) {
                'live_status', 'targets', 'summary', 'dashboard', '' => ['crm.view'],
                default => ['crm.manage'],
            },
            'core_risk_and_pull' => match (strtolower((string) ($args['action'] ?? ''))) {
                'system_sources', 'risk_overview', 'pull_preview', 'audit_summary', '' => ['document.view'],
                default => ['document.edit'],
            },
            'asset_manage' => match (strtolower((string) ($args['action'] ?? ''))) {
                'list', 'summary', 'detail', '' => ['hrm.view', 'accounting.view'],
                default => ['hrm.manage', 'setting.manage'],
            },
            'project_todo_manage' => match (strtolower((string) ($args['action'] ?? ''))) {
                'list', 'list_projects', 'list_todos', 'summary', '' => ['dashboard.view', 'document.view'],
                default => ['document.edit', 'setting.manage'],
            },
            'calendar_manage' => match (strtolower((string) ($args['action'] ?? ''))) {
                'list', 'list_events', 'upcoming', '' => ['dashboard.view', 'document.view'],
                default => ['dashboard.view', 'document.edit'],
            },
            'system_settings_manage' => ['setting.manage'],
            'mcp_list_pending_approvals' => ['document.approve', 'finance.ap_approve', 'hrm.manage', 'ai.approve'],
            'mcp_approve_action' => match (strtoupper((string) ($args['target_type'] ?? ''))) {
                'CUSTOMS_DECLARATION' => ['document.approve', 'ceisa.submit'],
                'VENDOR_BILL' => ['finance.ap_approve'],
                'CLIENT_INVOICE' => ['finance.manage', 'finance.invoice'],
                'CASH_ADVANCE' => ['finance.ap_approve', 'finance.manage'],
                'LEAVE_REQUEST' => ['hrm.manage'],
                'AI_ACTION_QUEUE' => ['ai.approve'],
                default => ['setting.manage'],
            },
            'mcp_delete_record' => match (strtoupper((string) ($args['entity_type'] ?? ''))) {
                'SHIPMENT' => ['document.edit', 'document.approve', 'setting.manage'],
                'INVOICE' => ['finance.manage', 'finance.invoice'],
                'VENDOR_BILL' => ['finance.ap_approve', 'finance.manage'],
                'CLIENT' => ['crm.manage', 'crm.deal'],
                default => ['setting.manage'],
            },
            default => ['setting.manage'],
        };
    }

    /**
     * Validasi & konversi upload base64 (ekstensi, ukuran <= 20MB, & MIME allowlist).
     *
     * @return array{uploadedFile: \Illuminate\Http\UploadedFile, tmpPath: string}|JsonResponse
     */
    protected function prepareValidatedBase64Upload(string $base64, string $rawFileName): array|JsonResponse
    {
        $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'xlsx', 'xls', 'csv', 'txt'];
        $safeFileName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($rawFileName));
        $ext = strtolower(pathinfo($safeFileName, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowedExtensions, true)) {
            return response()->json([
                'success' => false,
                'message' => "Ekstensi file '{$ext}' tidak diizinkan. Gunakan: " . implode(', ', $allowedExtensions) . '.',
            ], 422);
        }

        if (str_contains($base64, ',') && str_starts_with($base64, 'data:')) {
            $base64 = substr($base64, strpos($base64, ',') + 1);
        }

        $decoded = base64_decode($base64, true);
        if ($decoded === false || $decoded === '') {
            return response()->json([
                'success' => false,
                'message' => 'Konten file_base64 tidak valid atau kosong.',
            ], 422);
        }

        if (strlen($decoded) > 20 * 1024 * 1024) {
            return response()->json([
                'success' => false,
                'message' => 'Ukuran file melebihi batas maksimal 20MB.',
            ], 422);
        }

        $tmpDir = rtrim(realpath(sys_get_temp_dir()) ?: sys_get_temp_dir(), "\\/");
        $tmpPath = $tmpDir . DIRECTORY_SEPARATOR . uniqid('mcp_pl_', true) . '_' . $safeFileName;
        if (@file_put_contents($tmpPath, $decoded) === false || !is_file($tmpPath) || !is_readable($tmpPath)) {
            @unlink($tmpPath);
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyiapkan berkas sementara untuk validasi upload.',
            ], 422);
        }

        $detectedMime = '';
        try {
            if (class_exists(\finfo::class)) {
                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $detectedMime = strtolower((string) (@$finfo->file($tmpPath) ?: ''));
            }
            if ($detectedMime === '') {
                $detectedMime = strtolower((string) (@mime_content_type($tmpPath) ?: ''));
            }
        } catch (\Throwable) {
            $detectedMime = '';
        }

        if ($detectedMime === '') {
            @unlink($tmpPath);
            return response()->json([
                'success' => false,
                'message' => "Tipe MIME file tidak dapat dideteksi untuk ekstensi '{$ext}'.",
            ], 422);
        }

        $allowedMimesByExt = [
            'pdf' => ['application/pdf'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'xls' => ['application/vnd.ms-excel', 'application/cdfv2', 'application/x-ole-storage'],
            'csv' => ['text/csv', 'text/plain', 'application/csv', 'text/x-csv'],
            'txt' => ['text/plain'],
        ];

        $allowedForExt = $allowedMimesByExt[$ext] ?? [];
        if (!in_array($detectedMime, $allowedForExt, true)) {
            @unlink($tmpPath);
            return response()->json([
                'success' => false,
                'message' => "Tipe MIME file ({$detectedMime}) tidak sesuai dengan ekstensi '{$ext}'.",
            ], 422);
        }

        if ($ext === 'xlsx') {
            $isValidOoxml = false;
            if (class_exists(\ZipArchive::class)) {
                $zip = new \ZipArchive();
                if ($zip->open($tmpPath) === true) {
                    $isValidOoxml = $zip->locateName('[Content_Types].xml') !== false
                        && ($zip->locateName('xl/workbook.xml') !== false || $zip->locateName('xl/worksheets/sheet1.xml') !== false);
                    $zip->close();
                }
            }
            if (!$isValidOoxml) {
                @unlink($tmpPath);
                return response()->json([
                    'success' => false,
                    'message' => "Konten file bukan dokumen OOXML (.xlsx) yang valid.",
                ], 422);
            }
        }

        if ($ext === 'xls' && !str_starts_with($decoded, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            @unlink($tmpPath);
            return response()->json([
                'success' => false,
                'message' => "Konten file bukan dokumen spreadsheet OLE2 (.xls) yang valid.",
            ], 422);
        }

        $uploadedFile = new \Illuminate\Http\UploadedFile(
            $tmpPath,
            $safeFileName,
            $detectedMime,
            null,
            true
        );

        return [
            'uploadedFile' => $uploadedFile,
            'tmpPath' => $tmpPath,
        ];
    }
}
