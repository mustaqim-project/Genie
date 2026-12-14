<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\CalendarEvent;
use App\Models\Project;
use App\Models\Shipment;
use App\Models\Todo;
use App\Services\Calendar\GoogleCalendarService;
use App\Services\Shipment\EnterpriseCoreService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileOperationsController extends Controller
{
    public function shipments(Request $request): JsonResponse
    {
        $query = Shipment::with(['client:id,name,code', 'shippingVendor:id,name'])->latest();
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q->where('project_no', 'like', "%{$s}%")->orWhere('nomor_bl_awb', 'like', "%{$s}%"));
        }
        if ($request->filled('stage')) {
            $query->where('status_tahap', $request->stage);
        }

        return response()->json([
            'success' => true,
            'data' => $query->paginate(20),
        ]);
    }

    public function shipmentDetail(string $id, EnterpriseCoreService $coreService): JsonResponse
    {
        $shipment = Shipment::with(['client', 'shippingVendor', 'items', 'documents', 'ceisaDocument'])->findOrFail($id);
        $bc20Compliance = null;
        $bc30Compliance = null;
        if ($shipment->ceisaDocument && (string) $shipment->ceisaDocument->jenis_dokumen === '20') {
            $bc20Compliance = \App\Services\Ceisa\DocumentBC20Service::validateCompliance($shipment->ceisaDocument->raw_payload ?? []);
        } elseif ($shipment->ceisaDocument && (string) $shipment->ceisaDocument->jenis_dokumen === '30') {
            $bc30Compliance = \App\Services\Ceisa\DocumentBC30Service::validateCompliance($shipment->ceisaDocument->raw_payload ?? []);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'shipment' => $shipment,
                'risk_assessment' => $coreService->assessShipmentRisk($shipment),
                'bc20_compliance' => $bc20Compliance,
                'bc30_compliance' => $bc30Compliance,
            ],
        ]);
    }

    public function bc20List(Request $request): JsonResponse
    {
        $query = \App\Models\CeisaDocument::where('jenis_dokumen', '20')
            ->with('shipment:id,ceisa_document_id,project_no,nomor_bl_awb,status_tahap')
            ->latest();

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(fn ($q) => $q->where('nomor_aju', 'like', "%{$s}%")
                ->orWhere('nomor_daftar', 'like', "%{$s}%")
                ->orWhere('nama_mitra_luar_negeri', 'like', "%{$s}%")
                ->orWhere('nama_perusahaan_lokal', 'like', "%{$s}%")
                ->orWhere('kode_billing', 'like', "%{$s}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('jalur')) {
            $query->where('jalur', strtoupper((string) $request->jalur));
        }

        $paginated = $query->paginate(20);
        \App\Models\CeisaDocument::preloadLartasCache($paginated->getCollection());

        $paginated->getCollection()->transform(function ($doc) {
            return [
                'id' => $doc->id,
                'nomor_aju' => $doc->nomor_aju,
                'nomor_daftar' => $doc->nomor_daftar,
                'status' => $doc->status,
                'jalur' => $doc->jalur,
                'kode_kantor' => $doc->kode_kantor,
                'nama_kantor' => $doc->nama_kantor,
                'importir' => $doc->nama_perusahaan_lokal,
                'supplier' => $doc->nama_mitra_luar_negeri,
                'kode_valuta' => $doc->kode_valuta,
                'total_nilai' => (float) $doc->total_nilai,
                'total_nilai_idr' => (float) $doc->total_nilai_idr,
                'kode_billing' => $doc->kode_billing,
                'total_billing' => (float) $doc->total_billing,
                'nomor_sppb_npe' => $doc->nomor_sppb_npe,
                'lartas_info' => $doc->lartas_info,
                'shipment' => $doc->shipment,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $paginated,
        ]);
    }

    public function bc20Detail(string $id): JsonResponse
    {
        $doc = \App\Models\CeisaDocument::where('jenis_dokumen', '20')
            ->with(['shipment:id,ceisa_document_id,project_no,nomor_bl_awb,status_tahap,customs_channel', 'logs' => fn ($q) => $q->limit(10)])
            ->findOrFail($id);

        $payload = $doc->raw_payload ?? [];
        $compliance = \App\Services\Ceisa\DocumentBC20Service::validateCompliance($payload);

        return response()->json([
            'success' => true,
            'data' => [
                'document' => $doc,
                'pungutan' => $payload['pungutan'] ?? null,
                'lartas_info' => $doc->lartas_info,
                'compliance' => $compliance,
                'is_billing_locked' => $doc->isBillingLocked(),
            ],
        ]);
    }

    public function bc20SyncStatus(string $id, \App\Services\Ceisa\CeisaDocumentService $documentService): JsonResponse
    {
        $doc = \App\Models\CeisaDocument::where('jenis_dokumen', '20')->findOrFail($id);

        try {
            $statusRes = $documentService->checkStatus($doc);
            $respRes = $documentService->fetchResponse($doc);
            $fresh = $doc->fresh();

            return response()->json([
                'success' => true,
                'message' => 'Status CEISA BC 2.0 berhasil disinkronkan.',
                'data' => [
                    'id' => $fresh->id,
                    'nomor_aju' => $fresh->nomor_aju,
                    'status' => $fresh->status,
                    'jalur' => $fresh->jalur,
                    'nomor_daftar' => $fresh->nomor_daftar,
                    'kode_billing' => $fresh->kode_billing,
                    'total_billing' => (float) $fresh->total_billing,
                    'nomor_sppb_npe' => $fresh->nomor_sppb_npe,
                    'status_check_ok' => (bool) ($statusRes['success'] ?? false),
                    'response_fetch_ok' => (bool) ($respRes['success'] ?? false),
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal sinkronisasi CEISA: ' . $e->getMessage(),
            ], 502);
        }
    }

    public function bc30List(Request $request): JsonResponse
    {
        $query = \App\Models\CeisaDocument::where('jenis_dokumen', '30')
            ->with('shipment:id,ceisa_document_id,project_no,nomor_bl_awb,status_tahap')
            ->latest();

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(fn ($q) => $q->where('nomor_aju', 'like', "%{$s}%")
                ->orWhere('nomor_daftar', 'like', "%{$s}%")
                ->orWhere('nama_mitra_luar_negeri', 'like', "%{$s}%")
                ->orWhere('nama_perusahaan_lokal', 'like', "%{$s}%")
                ->orWhere('kode_billing', 'like', "%{$s}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('jalur')) {
            $query->where('jalur', strtoupper((string) $request->jalur));
        }

        $paginated = $query->paginate(20);
        \App\Models\CeisaDocument::preloadLartasCache($paginated->getCollection());

        $paginated->getCollection()->transform(function ($doc) {
            $payload = is_array($doc->raw_payload) ? $doc->raw_payload : [];
            $bankDevisa = $payload['bankDevisa'][0] ?? [];

            return [
                'id' => $doc->id,
                'nomor_aju' => $doc->nomor_aju,
                'nomor_daftar' => $doc->nomor_daftar,
                'status' => $doc->status,
                'jalur' => $doc->jalur,
                'kode_kantor' => $doc->kode_kantor,
                'nama_kantor' => $doc->nama_kantor,
                'eksportir' => $doc->nama_perusahaan_lokal,
                'pembeli_ln' => $doc->nama_mitra_luar_negeri,
                'kode_valuta' => $doc->kode_valuta,
                'total_nilai' => (float) $doc->total_nilai,
                'total_nilai_idr' => (float) $doc->total_nilai_idr,
                'kode_billing' => $doc->kode_billing,
                'total_billing' => (float) $doc->total_billing,
                'nomor_sppb_npe' => $doc->nomor_sppb_npe,
                'bank_kode' => $bankDevisa['kodeBank'] ?? null,
                'pungutan' => $payload['pungutan'] ?? null,
                'kesiapan_barang' => $payload['kesiapanBarang'] ?? [],
                'bank_devisa' => $payload['bankDevisa'] ?? [],
                'lartas_info' => $doc->lartas_info,
                'shipment' => $doc->shipment,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $paginated,
        ]);
    }

    public function bc30Detail(string $id): JsonResponse
    {
        $doc = \App\Models\CeisaDocument::where('jenis_dokumen', '30')
            ->with(['shipment:id,ceisa_document_id,project_no,nomor_bl_awb,status_tahap,customs_channel', 'logs' => fn ($q) => $q->limit(10)])
            ->findOrFail($id);

        $payload = is_array($doc->raw_payload) ? $doc->raw_payload : [];
        $compliance = \App\Services\Ceisa\DocumentBC30Service::validateCompliance($payload);
        $latestErrLog = $doc->logs->first(fn ($l) => ($l->status_code ?? 200) >= 400 || ($l->status_code ?? 200) === 0);
        $errorDiagnosis = $latestErrLog
            ? \App\Services\Ceisa\CeisaDocumentService::diagnoseApiError($latestErrLog->status_code, $latestErrLog->response_body, $doc->status)
            : null;

        return response()->json([
            'success' => true,
            'data' => [
                'document' => $doc,
                'pungutan' => $payload['pungutan'] ?? null,
                'kesiapan_barang' => $payload['kesiapanBarang'] ?? [],
                'bank_devisa' => $payload['bankDevisa'] ?? [],
                'lartas_info' => $doc->lartas_info,
                'compliance' => $compliance,
                'error_diagnosis' => $errorDiagnosis,
                'is_billing_locked' => $doc->isBillingLocked(),
            ],
        ]);
    }

    public function bc30SyncStatus(string $id, \App\Services\Ceisa\CeisaDocumentService $documentService): JsonResponse
    {
        $doc = \App\Models\CeisaDocument::where('jenis_dokumen', '30')->findOrFail($id);

        try {
            $statusRes = $documentService->checkStatus($doc);
            $respRes = $documentService->fetchResponse($doc);
            $fresh = $doc->fresh();

            return response()->json([
                'success' => true,
                'message' => 'Status CEISA BC 3.0 berhasil disinkronkan.',
                'data' => [
                    'id' => $fresh->id,
                    'nomor_aju' => $fresh->nomor_aju,
                    'status' => $fresh->status,
                    'jalur' => $fresh->jalur,
                    'nomor_daftar' => $fresh->nomor_daftar,
                    'kode_billing' => $fresh->kode_billing,
                    'total_billing' => (float) $fresh->total_billing,
                    'nomor_sppb_npe' => $fresh->nomor_sppb_npe,
                    'status_check_ok' => (bool) ($statusRes['success'] ?? false),
                    'response_fetch_ok' => (bool) ($respRes['success'] ?? false),
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal sinkronisasi CEISA: ' . $e->getMessage(),
            ], 502);
        }
    }

    public function systemSources(EnterpriseCoreService $coreService): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $coreService->getSystemPullSources(),
        ]);
    }

    public function pullFromSource(Request $request, EnterpriseCoreService $coreService): JsonResponse
    {
        $validated = $request->validate([
            'source_type' => 'required|in:sales_order,quotation,shipment',
            'source_id' => 'required|uuid',
            'bl_number' => 'required|string|max:100',
            'type' => 'required|in:IMPORT,EXPORT',
        ]);

        try {
            $shipment = $coreService->createShipmentFromSystemSource(
                $validated['source_type'],
                $validated['source_id'],
                $validated['bl_number'],
                $validated['type']
            );
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => $shipment], 201);
    }

    public function advanceStage(string $id, Request $request, EnterpriseCoreService $coreService): JsonResponse
    {
        $validated = $request->validate([
            'target_stage' => 'nullable|string|max:50',
            'override_reason' => 'nullable|string|max:500',
        ]);

        $shipment = Shipment::findOrFail($id);
        try {
            $updated = $coreService->advanceToNextStage($shipment, $validated['target_stage'] ?? null, $validated['override_reason'] ?? null);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => $updated]);
    }

    public function assets(Request $request): JsonResponse
    {
        $query = Asset::with('currentAssignment.employee:id,nik,full_name')->orderBy('code');
        if ($request->filled('scope')) {
            $query->where('ownership_scope', $request->scope);
        }
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        return response()->json(['success' => true, 'data' => $query->paginate(20)]);
    }

    public function assignAsset(Request $request, Asset $asset): JsonResponse
    {
        $validated = $request->validate(['employee_id' => 'required|uuid|exists:employees,id']);
        if ($asset->status === 'ASSIGNED') {
            return response()->json(['success' => false, 'message' => 'Aset sedang digunakan karyawan lain.'], 422);
        }
        AssetAssignment::create([
            'asset_id' => $asset->id,
            'employee_id' => $validated['employee_id'],
            'assigned_at' => now()->toDateString(),
        ]);
        $asset->update(['status' => 'ASSIGNED']);

        return response()->json(['success' => true, 'data' => $asset->fresh()]);
    }

    public function returnAsset(Asset $asset): JsonResponse
    {
        if ($asset->currentAssignment) {
            $asset->currentAssignment->update(['returned_at' => now()->toDateString()]);
        }
        $asset->update(['status' => 'AVAILABLE']);

        return response()->json(['success' => true, 'data' => $asset->fresh()]);
    }

    public function projects(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Project::with(['manager:id,name', 'client:id,name'])->withCount('tasks')->latest();

        if (!$user->isSuperAdmin() && !$user->hasAnyPermission(['project.view', 'project.manage', 'document.view'])) {
            $query->where(function ($q) use ($user) {
                $q->where('manager_user_id', $user->id)
                    ->orWhere('created_by', $user->id);
            });
        }

        return response()->json(['success' => true, 'data' => $query->paginate(20)]);
    }

    public function storeProject(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|in:OPERATIONAL,INFRASTRUCTURE,IT,EXPANSION,COMPLIANCE',
            'priority' => 'required|in:LOW,MEDIUM,HIGH,CRITICAL',
            'due_date' => 'nullable|date',
            'budget_idr' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
        ]);

        $project = Project::create([
            'code' => 'PRJ-' . date('Ym') . '-' . strtoupper(substr(uniqid(), -4)),
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'category' => $validated['category'],
            'priority' => $validated['priority'],
            'status' => 'ACTIVE',
            'manager_user_id' => $request->user()->id,
            'start_date' => now()->toDateString(),
            'due_date' => $validated['due_date'] ?? null,
            'budget_idr' => $validated['budget_idr'] ?? 0,
            'progress_pct' => 0,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['success' => true, 'data' => $project], 201);
    }

    public function todos(Request $request): JsonResponse
    {
        $todos = Todo::with(['project:id,code,name', 'shipment:id,project_no'])
            ->where('assigned_to_user_id', $request->user()->id)
            ->orderBy('due_date')
            ->paginate(25);

        return response()->json(['success' => true, 'data' => $todos]);
    }

    public function storeTodo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'priority' => 'required|in:LOW,MEDIUM,HIGH,URGENT',
            'due_date' => 'nullable|date',
            'project_id' => 'nullable|uuid|exists:projects,id',
            'shipment_id' => 'nullable|uuid|exists:shipments,id',
            'category' => 'nullable|string|max:50',
        ]);

        $user = $request->user();
        if (!empty($validated['project_id'])) {
            $project = \App\Models\Project::findOrFail($validated['project_id']);
            if (!$user->isSuperAdmin() && !$user->hasPermission('project.manage') && !$user->hasPermission('document.view') && $project->manager_user_id !== $user->id && $project->created_by !== $user->id) {
                return response()->json(['success' => false, 'message' => 'Forbidden: Anda tidak memiliki akses ke proyek tersebut.'], 403);
            }
        }
        if (!empty($validated['shipment_id'])) {
            $isPic = \App\Models\ShipmentPic::where('shipment_id', $validated['shipment_id'])->where('user_id', $user->id)->exists();
            if (!$isPic && !$user->isSuperAdmin() && !$user->hasPermission('document.view') && !$user->hasPermission('do.view') && !$user->hasPermission('traffic.view')) {
                return response()->json(['success' => false, 'message' => 'Forbidden: Anda tidak memiliki akses ke shipment tersebut.'], 403);
            }
        }

        $todo = Todo::create([
            'title' => $validated['title'],
            'priority' => $validated['priority'],
            'status' => 'TODO',
            'due_date' => $validated['due_date'] ?? null,
            'assigned_to_user_id' => $request->user()->id,
            'created_by_user_id' => $request->user()->id,
            'project_id' => $validated['project_id'] ?? null,
            'shipment_id' => $validated['shipment_id'] ?? null,
            'category' => $validated['category'] ?? 'OPERATIONAL',
        ]);

        if ($todo->project) {
            $todo->project->recalculateProgress();
        }

        return response()->json(['success' => true, 'data' => $todo], 201);
    }

    public function updateTodoStatus(string $id, Request $request): JsonResponse
    {
        $validated = $request->validate(['status' => 'required|in:TODO,IN_PROGRESS,WAITING_EXTERNAL,DONE,CANCELLED']);
        $todo = Todo::findOrFail($id);
        $user = $request->user();

        if (
            !$user->isSuperAdmin()
            && $todo->assigned_to_user_id !== $user->id
            && $todo->created_by_user_id !== $user->id
            && !$user->hasPermission('project.manage')
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak mengubah status tugas milik pengguna lain.',
            ], 403);
        }

        $todo->update([
            'status' => $validated['status'],
            'completed_at' => $validated['status'] === 'DONE' ? now() : null,
        ]);
        if ($todo->project) {
            $todo->project->recalculateProgress();
        }

        return response()->json(['success' => true, 'data' => $todo]);
    }

    public function calendarEvents(Request $request): JsonResponse
    {
        $events = CalendarEvent::where('user_id', $request->user()->id)
            ->orderBy('start_at')
            ->paginate(30);

        return response()->json(['success' => true, 'data' => $events]);
    }

    public function storeCalendarEvent(Request $request, GoogleCalendarService $googleService): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'event_type' => 'required|in:MEETING,DEADLINE,AUDIT,FIELD_VISIT,MAINTENANCE,HOLIDAY,PERSONAL',
            'start_at' => 'required|date',
            'end_at' => 'nullable|date|after_or_equal:start_at',
            'location' => 'nullable|string|max:200',
            'description' => 'nullable|string',
            'project_id' => 'nullable|uuid|exists:projects,id',
        ]);

        $user = $request->user();
        if (!empty($validated['project_id'])) {
            $project = \App\Models\Project::findOrFail($validated['project_id']);
            if (
                !$user->isSuperAdmin()
                && !$user->hasAnyPermission(['project.view', 'project.manage', 'setting.manage'])
                && (string) $project->manager_user_id !== (string) $user->id
                && (string) $project->created_by !== (string) $user->id
            ) {
                return response()->json(['success' => false, 'message' => 'Forbidden: Anda tidak memiliki akses ke proyek ini.'], 403);
            }
        }

        $event = CalendarEvent::create([
            'user_id' => $request->user()->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'event_type' => $validated['event_type'],
            'location' => $validated['location'] ?? null,
            'start_at' => Carbon::parse($validated['start_at']),
            'end_at' => !empty($validated['end_at']) ? Carbon::parse($validated['end_at']) : Carbon::parse($validated['start_at'])->addHour(),
            'project_id' => $validated['project_id'] ?? null,
            'sync_status' => 'LOCAL_ONLY',
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['success' => true, 'data' => $event], 201);
    }

    public function syncGoogleCalendar(Request $request, GoogleCalendarService $googleService): JsonResponse
    {
        $user = $request->user();
        $token = \App\Models\GoogleCalendarToken::where('user_id', $user->id)->where('is_active', true)->first();
        if (!$token) {
            return response()->json(['success' => false, 'message' => 'Google Calendar belum terhubung.'], 422);
        }

        $pushed = 0;
        foreach (CalendarEvent::where('user_id', $user->id)->whereIn('sync_status', ['LOCAL_ONLY', 'PENDING_SYNC', 'ERROR'])->get() as $ev) {
            if ($googleService->pushEventToGoogle($ev, $token)) {
                $pushed++;
            }
        }
        $pulled = $googleService->pullEventsFromGoogle($user, $token);

        return response()->json(['success' => true, 'pushed' => $pushed, 'pulled' => $pulled]);
    }

    public function doShipments(): JsonResponse
    {
        $shipments = Shipment::with(['client:id,name', 'shippingVendor:id,name'])
            ->whereNull('closed_at')
            ->latest()
            ->paginate(20);

        return response()->json(['success' => true, 'data' => $shipments]);
    }

    public function releaseDo(string $id, Request $request, \App\Services\Shipment\ShipmentWorkflowService $workflowService): JsonResponse
    {
        $validated = $request->validate([
            'nomor_do' => 'required|string|max:100',
            'do_expired_at' => 'nullable|date',
        ]);

        $shipment = Shipment::findOrFail($id);
        $unpaidDoReq = \App\Models\DoPaymentRequest::where('shipment_id', $shipment->id)
            ->whereIn('status', ['PENDING', 'AWAITING_CLIENT_PROOF', 'PROOF_UPLOADED'])
            ->first();
        if ($unpaidDoReq) {
            return response()->json([
                'success' => false,
                'message' => "Rilis DO ditolak: Pengajuan pembayaran DO ({$unpaidDoReq->request_no}) masih berstatus {$unpaidDoReq->status}.",
            ], 422);
        }

        $workflowService->releaseDo($shipment, [
            'do_number' => $validated['nomor_do'],
            'do_expired_at' => $validated['do_expired_at'] ?? now()->addDays(5)->toDateString(),
        ]);

        return response()->json(['success' => true, 'data' => $shipment->fresh()]);
    }

    public function trafficShipments(): JsonResponse
    {
        $shipments = Shipment::with(['client:id,name', 'shippingVendor:id,name'])
            ->whereIn('status_tahap', ['DO_RELEASED', 'TRAFFIC_SPPB', 'SPPB_RELEASED', 'INSPECTION_CUSTOMS', 'TRAFFIC_GATE_OUT', 'GATE_OUT', 'DELIVERED_POD'])
            ->latest()
            ->paginate(20);

        return response()->json(['success' => true, 'data' => $shipments]);
    }

    public function trafficGateOut(string $id, Request $request, \App\Services\Shipment\ShipmentWorkflowService $workflowService): JsonResponse
    {
        $validated = $request->validate([
            'status_tahap' => 'nullable|in:TRAFFIC_GATE_OUT,GATE_OUT,DELIVERED_POD,DELIVERED',
            'truck_plate_number' => 'nullable|string|max:40',
            'driver_name' => 'nullable|string|max:120',
            'catatan' => 'nullable|string|max:500',
        ]);

        $shipment = Shipment::findOrFail($id);
        if (!$shipment->do_is_released) {
            return response()->json([
                'success' => false,
                'message' => 'Gate Out ditolak: Delivery Order (DO) belum dirilis resmi.',
            ], 422);
        }

        $targetStage = $validated['status_tahap'] ?? 'GATE_OUT';
        $oldStatus = $shipment->status_tahap;
        if (in_array($targetStage, ['DELIVERED_POD', 'DELIVERED'], true)) {
            $shipment->update([
                'status_tahap' => $targetStage,
                'pod_signed_at' => $shipment->pod_signed_at ?? now(),
                'catatan' => $validated['catatan'] ?? $shipment->catatan,
            ]);
            \App\Models\ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'process_code' => 'MOBILE_POD_DELIVERED',
                'from_status' => $oldStatus,
                'to_status' => $targetStage,
                'actor_id' => $request->user()->id,
                'note' => 'Konfirmasi POD melalui Mobile API.',
                'created_at' => now(),
            ]);
        } else {
            $workflowService->gateOut($shipment, [
                'truck_plate_number' => $validated['truck_plate_number'] ?? $shipment->truck_plate_number,
                'driver_name' => $validated['driver_name'] ?? $shipment->driver_name,
                'notes' => $validated['catatan'] ?? null,
            ]);
        }

        return response()->json(['success' => true, 'data' => $shipment->fresh()]);
    }

    public function uploadShipmentDocument(string $id, Request $request, \App\Services\Shipment\ShipmentWorkflowService $workflowService): JsonResponse
    {
        $validated = $request->validate([
            'jenis_dokumen' => 'required|string|max:50',
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            'catatan' => 'nullable|string|max:500',
        ]);

        $shipment = Shipment::findOrFail($id);
        $doc = $workflowService->uploadDocument($shipment, $validated['jenis_dokumen'], $request->file('file'), $validated['catatan'] ?? null);

        return response()->json(['success' => true, 'data' => $doc], 201);
    }
}
