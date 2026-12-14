<?php

namespace App\Http\Controllers;

use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\Shipment;
use App\Services\Ai\OpenAiCustomsService;
use App\Services\Shipment\DocumentExtractionService;
use App\Services\Shipment\ShipmentWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Validator;

class AiAgentController extends Controller implements HasMiddleware
{
    protected OpenAiCustomsService $aiService;
    protected DocumentExtractionService $extractionService;
    protected ShipmentWorkflowService $workflowService;

    public function __construct(
        OpenAiCustomsService $aiService,
        DocumentExtractionService $extractionService,
        ShipmentWorkflowService $workflowService
    ) {
        $this->aiService = $aiService;
        $this->extractionService = $extractionService;
        $this->workflowService = $workflowService;
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:ai.view', only: ['index', 'matchPackingList', 'classifyHs', 'models']),
            new Middleware('permission:setting.system.configure|setting.manage', only: ['updateSettings', 'testConnection']),
        ];
    }

    /**
     * Dashboard Interaktif AI Agent & MCP Customs Workbench
     */
    public function index()
    {
        $pendingApprovals = CeisaDocument::whereIn('status', ['DRAFT', 'SUBMITTED'])->count();
        $recentAiActions = CeisaApiLog::latest()->take(10)->get();
        $activeShipments = Shipment::with('items')->latest()->take(20)->get();
        $availableModels = $this->aiService->getSupportedModels();
        $defaultModel = $this->aiService->getDefaultModel();
        $aiEndpoint = $this->aiService->getEndpoint();
        $aiProvider = $this->aiService->getProvider();
        $aiApiKeyMasked = $this->aiService->getMaskedApiKey();
        $aiAvailability = $this->aiService->getAvailabilitySummary();

        return view('ai.index', compact(
            'pendingApprovals',
            'recentAiActions',
            'activeShipments',
            'availableModels',
            'defaultModel',
            'aiEndpoint',
            'aiProvider',
            'aiApiKeyMasked',
            'aiAvailability'
        ));
    }

    /**
     * Simpan Pengaturan Gateway & Provider AI
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => 'required|string|in:openai,gemini,openrouter,9router,custom',
            'endpoint' => 'required|url',
            'api_key' => 'nullable|string|max:500',
            'default_model' => 'required|string|max:100',
            'timeout' => 'nullable|integer|min:5|max:300',
            'ai_enabled' => 'nullable|boolean',
            'ai_auto_enable' => 'nullable|boolean',
        ]);

        $endpoint = rtrim($validated['endpoint'], '/');
        if (!OpenAiCustomsService::isSafeExternalEndpoint($endpoint)) {
            return response()->json([
                'success' => false,
                'message' => 'Endpoint AI tidak diizinkan (wajib HTTPS/HTTP publik, bukan alamat jaringan privat/metadata internal).',
            ], 422);
        }

        \App\Models\SystemSetting::set('ai_provider', $validated['provider'], 'ai', 'Provider AI Gateway');
        \App\Models\SystemSetting::set('ai_endpoint', $endpoint, 'ai', 'Endpoint Base URL AI');
        \App\Models\SystemSetting::set('ai_default_model', $validated['default_model'], 'ai', 'Default Model AI');
        if (!empty($validated['timeout'])) {
            \App\Models\SystemSetting::set('ai_timeout', (int) $validated['timeout'], 'ai', 'Timeout Request AI (detik)');
        }
        if (array_key_exists('ai_enabled', $validated)) {
            \App\Models\SystemSetting::set('ai_enabled', (bool) $validated['ai_enabled'], 'ai', 'Aktifkan Gateway AI');
        }
        if (array_key_exists('ai_auto_enable', $validated)) {
            \App\Models\SystemSetting::set('ai_auto_enable', (bool) $validated['ai_auto_enable'], 'ai', 'Aktifkan AI Otomatis Jika Tersedia');
        }

        // Simpan API Key terenkripsi di database system_settings jika diisi dan bukan placeholder bintang
        if (!empty($validated['api_key']) && !str_contains($validated['api_key'], '****')) {
            \App\Models\SystemSetting::set('ai_api_key', trim($validated['api_key']), 'ai', 'API Secret Key AI');
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengaturan Gateway AI (' . strtoupper($validated['provider']) . ') berhasil disimpan secara terenkripsi.',
            'endpoint' => $endpoint,
            'model' => $validated['default_model'],
            'provider' => $validated['provider'],
        ]);
    }

    /**
     * Uji Koneksi Langsung ke Provider AI
     */
    public function testConnection(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => 'nullable|url',
            'api_key' => 'nullable|string',
            'model' => 'nullable|string',
        ]);

        $key = $validated['api_key'] ?? null;
        if ($key && str_contains($key, '****')) {
            $key = null; // gunakan key tersimpan
        }

        $result = $this->aiService->testConnectionDirect(
            $validated['endpoint'] ?? null,
            $key,
            $validated['model'] ?? null
        );

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Endpoint Pencocokan Dokumen Packing List dengan Pos Tarif HS Code BTKI 2022 via AI
     */
    public function matchPackingList(Request $request): JsonResponse
    {
        $model = $request->input('model') ?? $this->aiService->getDefaultModel();
        $direction = $request->input('direction', 'IMPORT_BC20');
        $shipmentId = $request->input('shipment_id');
        $rawText = $request->input('raw_text');
        $rawUseAi = $request->input('use_ai', 'auto');
        $useAiMode = is_string($rawUseAi) && in_array(strtolower(trim($rawUseAi)), ['auto', '0', 'false', 'off'], true)
            ? strtolower(trim($rawUseAi))
            : (filter_var($rawUseAi, FILTER_VALIDATE_BOOLEAN) ? true : false);

        if ($request->hasFile('file')) {
            $validator = Validator::make($request->all(), [
                'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt', 'max:20480'],
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Format file packing list tidak diizinkan. Gunakan PDF, JPG, JPEG, PNG, WEBP, XLSX, XLS, CSV, atau TXT (maks 20MB).',
                    'errors' => $validator->errors(),
                ], 422);
            }
            $file = $request->file('file');
            $result = $this->extractionService->parsePackingListContent($file, $direction, $model, $useAiMode);
        } elseif (!empty($rawText)) {
            $result = $this->extractionService->parsePackingListText($rawText, $direction, $model, $useAiMode);
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Harap unggah berkas (PDF/Excel/Gambar/CSV) atau tempel teks dokumen packing list.',
            ], 422);
        }

        // Jika shipment_id disertakan dan user ingin langsung menyinkronkan item ke database shipment
        if ($shipmentId && !empty($result['items'])) {
            $user = $request->user();
            if (!$user || (!$user->isSuperAdmin() && !$user->hasPermission('document.edit') && !$user->hasPermission('document.create'))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: Anda tidak memiliki izin document.edit untuk menyinkronkan item ke shipment.',
                ], 403);
            }

            try {
                \Illuminate\Support\Facades\DB::transaction(function () use ($shipmentId, $result, &$syncedShipmentNumber) {
                    $shipment = Shipment::lockForUpdate()->find($shipmentId);
                    if ($shipment) {
                        $shipment->items()->delete();
                        foreach ($result['items'] as $it) {
                            $this->workflowService->addCargoItem($shipment, [
                                'uraian_barang' => $it['uraian_barang'],
                                'kode_hs' => $it['kode_hs'],
                                'jumlah_kemasan' => $it['jumlah_kemasan'],
                                'jenis_kemasan' => $it['jenis_kemasan'],
                                'berat_bruto' => $it['berat_bruto'],
                                'berat_netto' => $it['berat_netto'],
                                'nilai_fob' => $it['nilai_fob'],
                                'has_lartas' => $it['has_lartas'] ?? false,
                            ]);
                        }
                        $syncedShipmentNumber = $shipment->shipment_number ?? $shipment->project_no;
                    }
                });
                if (!empty($syncedShipmentNumber)) {
                    $result['synced_to_shipment'] = true;
                    $result['shipment_number'] = $syncedShipmentNumber;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Gagal auto-sync ke shipment {$shipmentId}: " . $e->getMessage());
                $result['synced_to_shipment'] = false;
                $result['sync_error'] = $e->getMessage();
            }
        }

        return response()->json($result);
    }

    /**
     * Endpoint Klasifikasi Komoditas Tunggal berbasis AI
     */
    public function classifyHs(Request $request): JsonResponse
    {
        $query = $request->input('query') ?? $request->input('hs_code') ?? $request->input('text');
        $model = $request->input('model') ?? $this->aiService->getDefaultModel();
        $direction = $request->input('direction');

        if (empty($query)) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter query atau deskripsi komoditas wajib diisi.',
            ], 422);
        }

        $result = $this->aiService->classifyCommodity($query, $model, $direction);

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Endpoint Daftar Model AI yang Tersedia
     */
    public function models(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'default_model' => $this->aiService->getDefaultModel(),
            'models' => $this->aiService->getSupportedModels(),
            'ai_status' => $this->aiService->getAvailabilitySummary(),
        ]);
    }
}
