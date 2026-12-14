<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ImportBatch;
use App\Models\ImportDocument;
use App\Models\ImportField;
use App\Models\ImportFile;
use App\Models\ProjectJumpRequest;
use App\Models\Shipment;
use App\Models\StagePrerequisite;
use App\Services\Shipment\BatchImportService;
use App\Services\Shipment\CrossDocumentValidationService;
use App\Services\Shipment\StageJumpService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class BatchImportController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:document.view', only: ['index', 'show', 'review', 'previewDocument', 'jumpRequests']),
            new Middleware('permission:document.edit|setting.manage', only: ['sourcesIndex']),
            new Middleware('permission:document.create|document.edit|setting.manage', only: ['storeSource', 'destroySource']),
            new Middleware('permission:document.create|document.edit', only: ['store', 'updateField', 'applyToShipment', 'jumpStage', 'destroy', 'destroyDocument']),
            new Middleware('permission:document.approve', only: ['approveJumpRequest', 'rejectJumpRequest']),
        ];
    }
    protected BatchImportService $importService;
    protected StageJumpService $jumpService;

    public function __construct(BatchImportService $importService, StageJumpService $jumpService)
    {
        $this->importService = $importService;
        $this->jumpService = $jumpService;
    }

    /**
     * Dashboard Batch Import & Antrean Dokumen
     * Hak Akses: document.view
     */
    public function index(Request $request)
    {
        Gate::authorize('document.view');

        $batches = ImportBatch::with(['uploader', 'client'])
            ->withCount(['files', 'documents'])
            ->latest()
            ->paginate(10);

        $clients = Client::orderBy('name')->get();
        $prerequisites = StagePrerequisite::orderBy('stage_number')->get();
        $pendingJumpRequests = ProjectJumpRequest::with(['shipment', 'requester'])
            ->where('status', 'PENDING')
            ->latest()
            ->get();

        $stats = [
            'total_batches' => ImportBatch::count(),
            'total_files_processed' => ImportFile::count(),
            'pending_review_docs' => ImportDocument::where('review_status', 'PENDING')->count(),
            'applied_docs' => ImportDocument::where('review_status', 'APPROVED')->count(),
        ];

        return view('core.import.batch_index', compact('batches', 'clients', 'prerequisites', 'stats', 'pendingJumpRequests'));
    }

    /**
     * Unggah Berkas Massal (Multiple Files / Folder / ZIP)
     * Hak Akses: document.create | document.edit
     */
    public function store(Request $request)
    {
        if (!Gate::any(['document.create', 'document.edit'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengunggah batch dokumen import.');
        }

        $request->validate([
            'files' => 'required|array|min:1',
            'files.*' => 'file|mimes:pdf,jpg,jpeg,png,zip,xlsx,xls,csv,txt|max:51200', // max 50 MB per file
            'client_id' => 'nullable|uuid|exists:clients,id',
            'type' => 'required|in:IMPORT,EXPORT',
            'notes' => 'nullable|string|max:500',
            'use_ai' => 'nullable',
            'ai_model' => 'nullable|string|max:100',
        ]);

        try {
            $rawUseAi = $request->input('use_ai', false);
            $useAiParam = is_string($rawUseAi) && in_array(strtolower(trim($rawUseAi)), ['auto', 'if_available'], true)
                ? 'auto'
                : $request->boolean('use_ai');

            $batch = $this->importService->createBatch(
                $request->file('files'),
                $request->client_id,
                $request->notes,
                $request->type,
                $useAiParam,
                $request->input('ai_model')
            );
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'success' => false, 'message' => $e->getMessage()], 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'batch' => $batch,
            ]);
        }

        return redirect()->route('core.import.show', $batch->id)
            ->with('success', "Batch {$batch->batch_no} berhasil diproses ({$batch->success_count} berhasil, {$batch->error_count} gagal).");
    }

    /**
     * Detail Berkas & Dokumen dalam Satu Batch
     * Hak Akses: document.view
     */
    public function show(string $id)
    {
        Gate::authorize('document.view');

        $batch = ImportBatch::with(['files.documents.fields', 'client', 'uploader'])->findOrFail($id);
        $documents = ImportDocument::with(['file', 'fields', 'validations', 'shipment'])
            ->where('batch_id', $batch->id)
            ->get();

        return view('core.import.batch_show', compact('batch', 'documents'));
    }

    /**
     * Layar Review Split-Screen: Form Hasil Ekstraksi (Kiri) & PDF Sumber (Kanan)
     * Hak Akses: document.view
     */
    public function review(string $docId)
    {
        Gate::authorize('document.view');

        $document = ImportDocument::with(['file', 'fields', 'items', 'validations', 'batch'])->findOrFail($docId);
        $prerequisites = StagePrerequisite::orderBy('stage_number')->get();

        return view('core.import.split_review', compact('document', 'prerequisites'));
    }

    /**
     * Preview aman dokumen sumber Batch Import dari disk private (fallback legacy public).
     * Hak Akses: document.view
     */
    public function previewDocument(string $docId)
    {
        Gate::authorize('document.view');

        $document = ImportDocument::with('file')->findOrFail($docId);
        $filePath = $document->file?->file_path;
        if (empty($filePath)) {
            abort(404, 'Berkas dokumen import tidak ditemukan.');
        }

        $fullPath = null;
        $mime = null;

        if (Storage::disk('private')->exists($filePath)) {
            $fullPath = Storage::disk('private')->path($filePath);
            $mime = Storage::disk('private')->mimeType($filePath);
        } elseif (Storage::disk('public')->exists($filePath)) {
            $fullPath = Storage::disk('public')->path($filePath);
            $mime = Storage::disk('public')->mimeType($filePath);
        } else {
            // Tangani path absolut hasil ekstraksi ZIP jika berada di dalam direktori private yang diizinkan
            $allowedBase = realpath(storage_path('app/private'));
            $resolved = realpath($filePath);
            if ($allowedBase && $resolved && str_starts_with($resolved, $allowedBase . DIRECTORY_SEPARATOR) && is_file($resolved)) {
                $fullPath = $resolved;
            }
        }

        if (!$fullPath || !is_file($fullPath)) {
            abort(404, 'Berkas fisik dokumen import tidak ditemukan di penyimpanan server.');
        }

        $rawName = $document->file?->original_name ?? basename($fullPath);
        $safeName = preg_replace('/[\r\n"\\\\]+/', '_', basename((string) $rawName)) ?: 'document';
        $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
        $safeInline = [
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'txt' => 'text/plain; charset=UTF-8',
            'csv' => 'text/plain; charset=UTF-8',
        ];

        if (!isset($safeInline[$ext])) {
            return response()->download($fullPath, $safeName, [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        return response()->file($fullPath, [
            'Content-Type' => $safeInline[$ext],
            'Content-Disposition' => 'inline; filename="' . $safeName . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "frame-ancestors 'self'",
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Simpan Koreksi Nilai Field via AJAX
     * Hak Akses: document.create | document.edit
     */
    public function updateField(string $fieldId, Request $request)
    {
        if (!Gate::any(['document.create', 'document.edit'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah field dokumen import.');
        }

        $validated = $request->validate([
            'corrected_value' => 'required|string',
        ]);

        $field = ImportField::findOrFail($fieldId);
        $field->update([
            'corrected_value' => $validated['corrected_value'],
            'status' => 'EDITED',
            'edited_by_id' => auth()->id(),
            'edited_at' => now(),
        ]);

        $field->loadMissing('document');
        if ($field->document) {
            app(CrossDocumentValidationService::class)->validateDocument($field->document);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Nilai field berhasil diperbarui.',
            'field' => $field,
        ]);
    }

    /**
     * Terapkan Dokumen ke Shipment Nyata
     * Hak Akses: document.create | document.edit
     */
    public function applyToShipment(string $docId, Request $request)
    {
        if (!Gate::any(['document.create', 'document.edit'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk menerapkan dokumen ke proyek.');
        }

        $doc = ImportDocument::findOrFail($docId);

        try {
            $shipment = $this->importService->applyDocumentToShipment($doc, $request->input('shipment_id'));
        } catch (\DomainException|\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        $msg = "Data hasil impor dokumen {$doc->document_type} berhasil diterapkan ke proyek {$shipment->project_no}.";
        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'success' => true,
                'message' => $msg,
                'shipment' => $shipment,
            ]);
        }

        return redirect()->route('core.document.show', $shipment->id)
            ->with('success', $msg);
    }

    /**
     * Eksekusi Lompat Tahap Proyek (Entry Stage)
     * Hak Akses: document.create | document.edit
     */
    public function jumpStage(string $shipmentId, Request $request)
    {
        if (!Gate::any(['document.create', 'document.edit'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengajukan lompat tahap proyek.');
        }

        $validated = $request->validate([
            'target_stage' => 'required|string',
            'reason' => 'required|string|max:500',
            'financial_treatment' => 'required|in:OPENING_BALANCE,HISTORICAL_POSTING',
        ]);

        $shipment = Shipment::findOrFail($shipmentId);

        try {
            $jumpReq = $this->jumpService->requestJump(
                $shipment,
                $validated['target_stage'],
                $validated['reason'],
                $validated['financial_treatment']
            );

            $msg = $jumpReq->status === 'APPROVED'
                ? "Lompat tahap proyek (B/L: {$shipment->nomor_bl_awb}) berhasil diaktifkan pada tahap {$validated['target_stage']}."
                : "Permintaan lompat tahap ke {$validated['target_stage']} (B/L: {$shipment->nomor_bl_awb}) diajukan dan menunggu persetujuan Supervisor/Pimpinan.";

            if ($request->expectsJson()) {
                return response()->json(['status' => 'success', 'message' => $msg, 'jump_request' => $jumpReq]);
            }

            return redirect()->route('core.document.show', $shipment->id)->with('success', $msg);
        } catch (\DomainException $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
            }
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Daftar Permintaan Lompat Tahap (F16)
     * Hak Akses: document.view
     */
    public function jumpRequests(Request $request)
    {
        Gate::authorize('document.view');

        if ($request->expectsJson()) {
            $items = ProjectJumpRequest::with(['shipment', 'requester', 'approver'])
                ->latest()
                ->paginate(20);
            return response()->json(['status' => 'success', 'data' => $items]);
        }

        return $this->index($request);
    }

    /**
     * Setujui Permintaan Lompat Tahap (F16)
     * Hak Akses: document.approve + StagePrerequisite::approver_role
     */
    public function approveJumpRequest(string $id, Request $request)
    {
        Gate::authorize('document.approve');

        $user = auth()->user();
        $jumpReq = ProjectJumpRequest::with('shipment')->findOrFail($id);

        if ($jumpReq->status !== 'PENDING') {
            $msg = "Permintaan lompat tahap ini sudah berstatus {$jumpReq->status}.";
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if ($user && !$user->isSuperAdmin() && $jumpReq->requested_by_id && (string) $jumpReq->requested_by_id === (string) $user->id) {
            $msg = 'Pelanggaran SoD: Pengaju lompat tahap (F16) tidak diperkenankan menyetujui pengajuannya sendiri.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 403)
                : back()->with('error', $msg);
        }

        $prereq = StagePrerequisite::where('stage_code', $jumpReq->to_stage)->first();
        if ($prereq && $prereq->approver_role) {
            $isAuthorized = $user && (
                $user->isSuperAdmin()
                || $user->hasRole($prereq->approver_role)
                || $user->hasRole(['R-OWN', 'R-ADM'])
            );
            if (!$isAuthorized) {
                abort(403, "Persetujuan lompat tahap ke {$jumpReq->to_stage} hanya diizinkan untuk {$prereq->approver_role}.");
            }
        }

        try {
            DB::transaction(function () use ($jumpReq, $user) {
                $this->jumpService->executeJump(
                    $jumpReq->shipment,
                    $jumpReq->to_stage,
                    $jumpReq->financial_treatment,
                    $jumpReq->reason
                );

                $jumpReq->update([
                    'status' => 'APPROVED',
                    'approved_by_id' => $user->id,
                    'decided_at' => now(),
                ]);
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        $msg = "Permintaan lompat tahap ke {$jumpReq->to_stage} (B/L: " . ($jumpReq->shipment?->nomor_bl_awb ?? '-') . ") berhasil disetujui.";
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => $msg, 'jump_request' => $jumpReq->fresh()]);
        }

        return back()->with('success', $msg);
    }

    /**
     * Tolak Permintaan Lompat Tahap (F16)
     * Hak Akses: document.approve + StagePrerequisite::approver_role
     */
    public function rejectJumpRequest(string $id, Request $request)
    {
        Gate::authorize('document.approve');

        $user = auth()->user();
        $jumpReq = ProjectJumpRequest::with('shipment')->findOrFail($id);

        if ($jumpReq->status !== 'PENDING') {
            $msg = "Permintaan lompat tahap ini sudah berstatus {$jumpReq->status}.";
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if ($user && !$user->isSuperAdmin() && $jumpReq->requested_by_id && (string) $jumpReq->requested_by_id === (string) $user->id) {
            $msg = 'Pelanggaran SoD: Pengaju lompat tahap (F16) tidak diperkenankan menolak/memutuskan pengajuannya sendiri.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 403)
                : back()->with('error', $msg);
        }

        $prereq = StagePrerequisite::where('stage_code', $jumpReq->to_stage)->first();
        if ($prereq && $prereq->approver_role) {
            $isAuthorized = $user && (
                $user->isSuperAdmin()
                || $user->hasRole($prereq->approver_role)
                || $user->hasRole(['R-OWN', 'R-ADM'])
            );
            if (!$isAuthorized) {
                abort(403, "Penolakan lompat tahap ke {$jumpReq->to_stage} hanya diizinkan untuk {$prereq->approver_role}.");
            }
        }

        $jumpReq->update([
            'status' => 'REJECTED',
            'approved_by_id' => $user->id,
            'decided_at' => now(),
        ]);

        $msg = "Permintaan lompat tahap ke {$jumpReq->to_stage} (B/L: " . ($jumpReq->shipment?->nomor_bl_awb ?? '-') . ") telah ditolak.";
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => $msg, 'jump_request' => $jumpReq->fresh()]);
        }

        return back()->with('success', $msg);
    }

    /**
     * Hapus batch import draft beserta seluruh aset file fisik & record turunannya.
     */
    public function destroy(Request $request, string $id)
    {
        $user = auth()->user();
        if (!$user || (!$user->isSuperAdmin() && !$user->hasAnyPermission(['document.create', 'document.edit', 'document.delete']))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus draft batch import.');
        }

        $batch = ImportBatch::findOrFail($id);

        try {
            $result = $this->importService->deleteBatchAndAssets($batch);
        } catch (\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
            }
            return redirect()->back()->with('error', $e->getMessage());
        }

        $msg = "Draft Batch {$result['batch_no']} dan {$result['deleted_files']} file aset dokumen berhasil dihapus permanen.";
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => $msg, 'data' => $result]);
        }

        return redirect()->route('core.import.index')->with('success', $msg);
    }

    /**
     * Hapus satu dokumen hasil ekstraksi draft dalam batch beserta aset file fisiknya.
     */
    public function destroyDocument(Request $request, string $docId)
    {
        $user = auth()->user();
        if (!$user || (!$user->isSuperAdmin() && !$user->hasAnyPermission(['document.create', 'document.edit', 'document.delete']))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus draft dokumen.');
        }

        $document = \App\Models\ImportDocument::findOrFail($docId);

        try {
            $result = $this->importService->deleteDocumentAndAssets($document);
        } catch (\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
            }
            return redirect()->back()->with('error', $e->getMessage());
        }

        $msg = "Draft dokumen berhasil dihapus beserta {$result['deleted_files']} file asetnya.";
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => $msg, 'data' => $result]);
        }

        return $result['batch_id']
            ? redirect()->route('core.import.show', $result['batch_id'])->with('success', $msg)
            : redirect()->route('core.import.index')->with('success', $msg);
    }

    public function sourcesIndex(Request $request)
    {
        $sources = \App\Models\ImportSource::with(['shipment:id,project_no', 'file:id,original_name'])
            ->latest()
            ->paginate(25);

        return response()->json(['status' => 'success', 'data' => $sources]);
    }

    public function storeSource(Request $request)
    {
        $validated = $request->validate([
            'shipment_id' => 'required|uuid|exists:shipments,id',
            'import_file_id' => 'required|uuid|exists:import_files,id',
            'import_field_id' => 'nullable|uuid|exists:import_fields,id',
            'target_model' => 'required|string|max:120',
            'target_field' => 'required|string|max:120',
        ]);

        $src = \App\Models\ImportSource::create($validated);

        return $request->wantsJson() || $request->ajax()
            ? response()->json(['status' => 'success', 'data' => $src])
            : back()->with('success', 'Mapping sumber import berhasil ditambahkan.');
    }

    public function destroySource(string $id)
    {
        $src = \App\Models\ImportSource::findOrFail($id);
        $src->delete();

        return request()->wantsJson() || request()->ajax()
            ? response()->json(['status' => 'success', 'message' => 'Mapping sumber import dipindahkan ke Recycle Bin.'])
            : back()->with('success', 'Mapping sumber import dipindahkan ke Recycle Bin.');
    }
}
