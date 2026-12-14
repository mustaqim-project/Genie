<?php

namespace App\Http\Controllers\Api;

use App\Domain\Mcp\Support\McpAuthorizationAndRpcService;
use App\Domain\Mcp\Tools\McpToolRegistry;
use App\Http\Controllers\Controller;
use App\Models\McpCredential;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Ai\OpenAiCustomsService;
use App\Services\Ceisa\CeisaHsCodeService;
use App\Services\Security\DocumentUploadGuard;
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
    protected McpAuthorizationAndRpcService $mcpRpcService;

    public function __construct(
        DocumentExtractionService $extractionService,
        CeisaHsCodeService $hsCodeService,
        ShipmentWorkflowService $workflowService,
        McpToolRegistry $toolRegistry,
        ?McpAuthorizationAndRpcService $mcpRpcService = null
    ) {
        $this->extractionService = $extractionService;
        $this->hsCodeService = $hsCodeService;
        $this->workflowService = $workflowService;
        $this->toolRegistry = $toolRegistry;
        $this->mcpRpcService = $mcpRpcService ?? new McpAuthorizationAndRpcService($toolRegistry);
    }

    /**
     * Payload Internal Daftar Tools MCP (difilter ketat sesuai Scope Token MCP & RBAC Pemilik Token).
     *
     * @return array<string, mixed>
     */
    public function getToolsPayload(?McpCredential $credential = null, ?User $user = null): array
    {
        return $this->mcpRpcService->getToolsPayload($credential, $user);
    }

    /**
     * MCP Tools Definition Specification
     * Hanya menampilkan tools yang boleh diakses oleh token & peran pemiliknya.
     */
    public function tools(Request $request): JsonResponse
    {
        $auth = $this->requireMcpAuth($request);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        return response()->json($this->getToolsPayload($auth, $auth->user));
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
            ?? $request->header('X-MCP-Token')
            ?? $request->route('mcpToken');

        if (!$rawToken && (!app()->isProduction() || (bool) config('security.mcp_allow_query_token', false))) {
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
            ], 401)->withHeaders([
                'WWW-Authenticate' => 'Bearer realm="GENIE MCP"',
            ]);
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

        $sessionId = (string) ($request->header('Mcp-Session-Id') ?: \Illuminate\Support\Str::uuid());
        $routeToken = $request->route('mcpToken');
        $postEndpoint = $routeToken
            ? url("/api/mcp/connect/{$routeToken}?sessionId={$sessionId}")
            : url("/api/mcp/execute?sessionId={$sessionId}");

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
        $response->headers->set('Mcp-Session-Id', $sessionId);

        return $response;
    }

    /**
     * Generic MCP JSON-RPC Protocol Router (Streamable HTTP + Legacy POST Execute)
     */
    public function execute(Request $request): \Symfony\Component\HttpFoundation\Response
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
            ], 401)->withHeaders([
                'WWW-Authenticate' => 'Bearer realm="GENIE MCP"',
            ]);
        }

        $rawSessionId = (string) ($request->header('Mcp-Session-Id') ?: $request->query('sessionId') ?: '');
        $sessionId = preg_match('/^[A-Za-z0-9._\-]{1,128}$/', $rawSessionId) === 1
            ? $rawSessionId
            : (string) \Illuminate\Support\Str::uuid();
        $idempotencyKey = (string) $request->header('Idempotency-Key', '');
        $providerLabel = $auth->provider_hint ?: 'http-mcp';

        $jsonPayload = $request->json()->all();
        if (is_array($jsonPayload) && $jsonPayload !== [] && array_is_list($jsonPayload) && is_array($jsonPayload[0] ?? null)) {
            $maxBatchSize = 20;
            if (count($jsonPayload) > $maxBatchSize) {
                return response()->json([
                    'jsonrpc' => '2.0',
                    'id' => null,
                    'error' => [
                        'code' => -32600,
                        'message' => "Invalid Request: JSON-RPC batch size exceeds maximum limit of {$maxBatchSize}.",
                    ],
                ], 400)->withHeaders([
                    'Mcp-Session-Id' => $sessionId,
                ]);
            }

            $batchResponses = [];
            $rawProto = (string) ($request->header('MCP-Protocol-Version') ?: '');
            $negotiatedProtocol = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $rawProto) === 1
                ? $rawProto
                : McpAuthorizationAndRpcService::PROTOCOL_VERSION;

            foreach ($jsonPayload as $rpcItem) {
                if (!is_array($rpcItem)) {
                    continue;
                }
                $itemResult = $this->mcpRpcService->handleJsonRpc(
                    $rpcItem,
                    $auth,
                    $auth->user,
                    $idempotencyKey,
                    $providerLabel
                );
                $itemBodyResult = $itemResult['body']['result'] ?? null;
                if (is_array($itemBodyResult) && isset($itemBodyResult['protocolVersion'])) {
                    $negotiatedProtocol = (string) $itemBodyResult['protocolVersion'];
                }
                if ($itemResult['body'] !== null) {
                    $batchResponses[] = $itemResult['body'];
                }
            }

            if ($batchResponses === []) {
                return response('', 202)->withHeaders([
                    'Mcp-Session-Id' => $sessionId,
                    'MCP-Protocol-Version' => (string) $negotiatedProtocol,
                ]);
            }

            return response()->json($batchResponses, 200)->withHeaders([
                'Mcp-Session-Id' => $sessionId,
                'MCP-Protocol-Version' => (string) $negotiatedProtocol,
            ]);
        }

        $rpcResult = $this->mcpRpcService->handleJsonRpc(
            $request->all(),
            $auth,
            $auth->user,
            $idempotencyKey,
            $providerLabel
        );

        $rpcBodyResult = $rpcResult['body']['result'] ?? null;
        $protocolVersion = (string) ((is_array($rpcBodyResult) ? ($rpcBodyResult['protocolVersion'] ?? null) : null)
            ?? ($request->header('MCP-Protocol-Version') ?: McpAuthorizationAndRpcService::PROTOCOL_VERSION));

        $headers = [
            'Mcp-Session-Id' => $sessionId,
            'MCP-Protocol-Version' => $protocolVersion,
        ];

        if ($rpcResult['body'] === null) {
            return response('', 202)->withHeaders($headers);
        }

        return response()->json($rpcResult['body'], $rpcResult['status'])->withHeaders($headers);
    }

    /**
     * MCP Streamable HTTP Session Termination (DELETE)
     */
    public function closeSession(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $auth = $this->requireMcpAuth($request);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        $response = response('', 204);
        if ($sessionId = $request->header('Mcp-Session-Id')) {
            $response->headers->set('Mcp-Session-Id', (string) $sessionId);
        }

        return $response;
    }

    /**
     * CORS & Transport Discovery Preflight (OPTIONS) untuk Klien MCP Remote
     */
    public function preflight(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        return response('', 204)->withHeaders([
            'Allow' => 'GET, POST, DELETE, OPTIONS',
            'Access-Control-Allow-Methods' => 'GET, POST, DELETE, OPTIONS',
            'Access-Control-Allow-Headers' => 'Authorization, Content-Type, Accept, X-MCP-Token, Mcp-Session-Id, MCP-Protocol-Version, Idempotency-Key',
            'Access-Control-Expose-Headers' => 'Mcp-Session-Id, MCP-Protocol-Version',
        ]);
    }

    /**
     * Normalisasi parameter use_ai untuk REST endpoint (mendukung auto, false/0, true/1).
     */
    protected function resolveUseAiOption(mixed $rawUseAi, string|bool $default = 'auto'): bool|string
    {
        if ($rawUseAi === null || $rawUseAi === '') {
            return $default;
        }
        if (is_bool($rawUseAi)) {
            return $rawUseAi;
        }
        $normalized = strtolower(trim((string) $rawUseAi));
        if (in_array($normalized, ['0', 'false', 'off', 'no', 'tanpa_ai', 'no_ai'], true)) {
            return false;
        }
        if (in_array($normalized, ['1', 'true', 'on', 'yes', 'force'], true)) {
            return true;
        }
        if (in_array($normalized, ['auto', 'if_available'], true)) {
            return 'auto';
        }

        return $default;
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
        $useAi = $this->resolveUseAiOption($request->input('use_ai'), 'auto');
        $this->recordRestMcpLog($auth, 'parse_packing_list', [
            'direction' => $request->input('direction', 'IMPORT_BC20'),
            'use_ai' => is_bool($useAi) ? ($useAi ? 'true' : 'false') : $useAi,
        ]);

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
            $result = $this->extractionService->parsePackingListContent($file, $direction, $model, $useAi);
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
                $result = $this->extractionService->parsePackingListContent($prepared['uploadedFile'], $direction, $model, $useAi);
                return response()->json($result);
            } finally {
                @unlink($prepared['tmpPath']);
            }
        }

        // Jika teks mentah
        if (!empty($rawText)) {
            $result = $this->extractionService->parsePackingListContent($rawText, $direction, $model, $useAi);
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

        // Coba klasifikasi via AI hanya jika AI aktif & tersedia atau query berupa deskripsi komoditas
        if ($model || !preg_match('/^[0-9\.\s\-]{4,12}$/', trim((string) $query))) {
            try {
                /** @var OpenAiCustomsService $aiService */
                $aiService = app(OpenAiCustomsService::class);
                if ($aiService->isAvailable()) {
                    $result = $aiService->classifyCommodity($query, $model, $direction);
                    return response()->json([
                        'success' => true,
                        'data' => $result,
                    ]);
                }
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
        return $this->mcpRpcService->getRequiredScopesForTool($toolName, $args);
    }

    /**
     * Pemetaan permission RBAC user (Dual Gate bersama Scope Token MCP).
     * Mengembalikan array permission code yang salah satunya harus dimiliki owner token.
     */
    protected function getRequiredPermissionsForTool(string $toolName, array $args = []): array
    {
        return $this->mcpRpcService->getRequiredPermissionsForTool($toolName, $args);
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

        // Validasi ekstensi, magic bytes, dan MIME di memori sebelum menulis berkas sementara ke disk
        $validation = DocumentUploadGuard::validateBytes($ext, $decoded);
        if (!$validation['ok']) {
            return response()->json([
                'success' => false,
                'message' => $validation['message'],
            ], 422);
        }
        $detectedMime = $validation['mime'];

        $tmpDir = rtrim(realpath(sys_get_temp_dir()) ?: sys_get_temp_dir(), "\\/");
        $tmpPath = $tmpDir . DIRECTORY_SEPARATOR . uniqid('mcp_pl_', true) . '_' . $safeFileName;
        if (@file_put_contents($tmpPath, $decoded) === false || !is_file($tmpPath) || !is_readable($tmpPath)) {
            @unlink($tmpPath);
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyiapkan berkas sementara untuk validasi upload.',
            ], 422);
        }

        if ($ext === 'xlsx' && !DocumentUploadGuard::isValidOoxmlFile($tmpPath)) {
            @unlink($tmpPath);
            return response()->json([
                'success' => false,
                'message' => "Konten file bukan dokumen OOXML (.xlsx) yang valid.",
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
