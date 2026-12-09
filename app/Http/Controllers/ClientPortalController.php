<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Services\Shipment\ShipmentWorkflowService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ClientPortalController extends Controller implements HasMiddleware
{
    protected ShipmentWorkflowService $workflowService;

    public static function middleware(): array
    {
        return [
            new Middleware('auth', only: ['generateToken']),
            new Middleware('permission:document.view|document.edit', only: ['generateToken']),
        ];
    }

    public function __construct(ShipmentWorkflowService $workflowService)
    {
        $this->workflowService = $workflowService;
    }

    /**
     * Index router (Redirects only when a valid token is explicitly provided; never exposes latest shipment)
     */
    public function index(Request $request, ?string $token = null)
    {
        if ($token) {
            $shipment = Shipment::where('portal_token', $token)->first();
            if ($shipment) {
                return redirect()->route('portal.track', $token);
            }
        }

        return response()->view('portal.expired', [
            'reason' => 'NOT_FOUND',
            'title' => 'Tautan Pelacakan Tidak Ditemukan',
            'message' => 'Gunakan tautan pelacakan unik resmi dari tim kami.',
            'shipment' => null,
        ], 404);
    }

    /**
     * Halaman Pelacakan Kargo Proyek Mandiri Klien (Dedicated Per Proyek)
     */
    public function track(string $token)
    {
        $shipment = Shipment::where('portal_token', $token)
            ->with(['client', 'shippingVendor', 'ceisaDocument', 'documents', 'items'])
            ->first();

        // 1. Token tidak ditemukan
        if (!$shipment) {
            return response()->view('portal.expired', [
                'reason' => 'NOT_FOUND',
                'title' => 'Tautan Pelacakan Tidak Ditemukan',
                'message' => 'Tautan pelacakan kargo yang Anda buka tidak terdaftar dalam sistem GENIE ERP atau telah diperbarui oleh Tim Operasional.',
                'shipment' => null,
            ], 404);
        }

        // 2. Token kedaluwarsa (Expired Timer) - jangan bocorkan metadata shipment pada respons 403
        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return response()->view('portal.expired', [
                'reason' => 'EXPIRED',
                'title' => 'Tautan Pelacakan Telah Kedaluwarsa',
                'message' => 'Demi menjaga keamanan kerahasiaan data kepabeanan dan dokumen ekspor-impor perusahaan Anda, tautan pelacakan ini telah otomatis kedaluwarsa setelah melewati batas durasi timer yang ditentukan.',
                'shipment' => null,
                'expiredAt' => $shipment->portal_expires_at,
            ], 403);
        }

        // 3. Update waktu akses terakhir & log
        $shipment->update(['portal_last_accessed_at' => now()]);

        try {
            $tokenId = null;
            if (Schema::hasTable('client_portal_tokens')) {
                $tokenHash = hash('sha256', $token);
                $tokenRecord = DB::table('client_portal_tokens')
                    ->where('token_hash', $tokenHash)
                    ->first();
                if ($tokenRecord) {
                    $tokenId = $tokenRecord->id;
                    DB::table('client_portal_tokens')
                        ->where('id', $tokenRecord->id)
                        ->update(['last_used_at' => now(), 'updated_at' => now()]);
                }
            }

            if (Schema::hasTable('client_portal_activity')) {
                DB::table('client_portal_activity')->insert([
                    'id' => (string) Str::uuid(),
                    'token_id' => $tokenId,
                    'action' => 'VIEW_TRACKING',
                    'shipment_id' => $shipment->id,
                    'ip' => request()->ip(),
                    'device' => request()->userAgent(),
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to record client portal activity', [
                'shipment_id' => $shipment->id,
                'error' => $e->getMessage(),
            ]);
        }

        $client = $shipment->client;

        // Hitung sisa masa aktif timer (null-safe jika portal_expires_at kosong)
        $diffHours = $shipment->portal_expires_at
            ? (int) ceil(now()->diffInHours($shipment->portal_expires_at, false))
            : null;
        $diffDays = $shipment->portal_expires_at
            ? (int) ceil(now()->diffInDays($shipment->portal_expires_at, false))
            : null;
        $remainingHuman = $shipment->portal_expires_at
            ? $shipment->portal_expires_at->diffForHumans(['syntax' => Carbon::DIFF_RELATIVE_TO_NOW])
            : null;

        // Map tahapan internal (P01 - P14) ke 6 fase perjalanan kargo ramah klien
        $stageIndex = $shipment->stage_index;
        $activePhase = match(true) {
            $stageIndex >= 11 => 5, // Selesai / Tiba di Gudang Klien
            $stageIndex >= 8  => 4, // Pengiriman Truk & Gate Out TPS
            $stageIndex >= 6  => 3, // Penjaluran Bea Cukai & SPPB
            $stageIndex >= 4  => 2, // Penebusan DO Pelayaran
            $stageIndex >= 2  => 1, // Pengajuan Dokumen Pabean (PIB/Billing)
            default           => 0, // Kumpul Berkas & Verifikasi
        };

        $structuredDraft = DocumentReviewController::buildStructuredDraft($shipment);
        $clientInvoices = \App\Models\ClientInvoice::where('shipment_id', $shipment->id)->latest()->get();
        $doPaymentRequests = \App\Models\DoPaymentRequest::where('shipment_id', $shipment->id)
            ->where('payment_option', \App\Models\DoPaymentRequest::OPTION_CLIENT_PAY)
            ->latest()
            ->get();

        return view('portal.track', compact(
            'shipment',
            'client',
            'activePhase',
            'remainingHuman',
            'diffHours',
            'diffDays',
            'structuredDraft',
            'clientInvoices',
            'doPaymentRequests'
        ));
    }

    /**
     * Klien Mengunggah Berkas Tambahan Mandiri via Token
     */
    public function uploadDocumentByToken(string $token, Request $request)
    {
        $shipment = Shipment::where('portal_token', $token)->firstOrFail();

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return back()->with('error', 'Tautan pelacakan telah kedaluwarsa. Tidak dapat mengunggah berkas baru.');
        }

        $request->validate([
            'document_type' => 'required|string',
            'document_file' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,xlsx,xls|max:15360',
            'bpn_number' => 'nullable|string|max:80',
        ]);

        $file = $request->file('document_file');
        $docType = strtoupper(trim((string) $request->document_type));
        $doc = $this->workflowService->uploadDocument(
            $shipment,
            $docType,
            $file,
            'Diunggah mandiri oleh Klien via Portal Pelacakan Proyek.'
        );

        if ($docType === 'BUKTI_BAYAR_BILLING') {
            $this->finalizeCustomerBpnUpload($shipment, $doc->file_path, $request->input('bpn_number'));
        } else {
            try {
                app(\App\Services\Shipment\WorkflowStepKpiService::class)->incrementRevision(
                    $shipment,
                    \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                    'DRAFTER_11_MONITOR_DOCS',
                    "Customer unggah dokumen [{$docType}] via Portal."
                );
            } catch (\Throwable) {
            }
        }

        return back()->with('success', "Berkas [{$doc->catatan}] berhasil dikirim ke Tim Dokumen untuk verifikasi.");
    }

    /**
     * Customer mengunggah BPN (Bukti Penerimaan Negara) pembayaran Billing Pabean via Portal Link.
     */
    public function uploadBpnByToken(string $token, Request $request)
    {
        $shipment = Shipment::with(['ceisaDocument', 'client'])->where('portal_token', $token)->firstOrFail();

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return back()->with('error', 'Tautan pelacakan telah kedaluwarsa. Tidak dapat mengunggah BPN.');
        }

        $validated = $request->validate([
            'bpn_file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:15360',
            'bpn_number' => 'nullable|string|max:80',
            'paid_at' => 'nullable|date',
        ]);

        $doc = $this->workflowService->uploadDocument(
            $shipment,
            'BUKTI_BAYAR_BILLING',
            $request->file('bpn_file'),
            'BPN Pembayaran Billing Pabean (Dibayar Customer via Portal'
            . (!empty($validated['bpn_number']) ? " • NTPN: {$validated['bpn_number']}" : '') . ')'
        );

        $this->finalizeCustomerBpnUpload(
            $shipment,
            $doc->file_path,
            $validated['bpn_number'] ?? null,
            $validated['paid_at'] ?? null
        );

        return back()->with('success', 'BPN Billing Pabean berhasil diunggah ke sistem & diteruskan ke Tim Dokumen.');
    }

    protected function finalizeCustomerBpnUpload(Shipment $shipment, ?string $bpnFilePath, ?string $bpnNumber = null, ?string $paidAt = null): void
    {
        $paidTimestamp = $paidAt ? \Carbon\Carbon::parse($paidAt) : now();
        $updates = [
            'billing_payment_by' => 'CUSTOMER',
            'billing_paid_at' => $paidTimestamp,
            'billing_bpn_file_path' => $bpnFilePath,
        ];
        if (!empty($bpnNumber)) {
            $updates['billing_bpn_number'] = trim($bpnNumber);
        }
        if (in_array((string) $shipment->status_tahap, ['CEISA_SUBMITTED', 'BILLING_ISSUED', 'DRAFT_REVIEW', 'HS_DETECTED'], true)) {
            $updates['status_tahap'] = 'BILLING_PAID';
        }
        $shipment->update($updates);

        if ($shipment->ceisaDocument) {
            $ceisaUpdates = ['status_billing' => 'PAID'];
            if (in_array((string) $shipment->ceisaDocument->status, ['BILLING', 'SUBMITTED', 'TERKIRIM', 'PROSES'], true)) {
                $ceisaUpdates['status'] = 'BILLING_PAID';
            }
            $shipment->ceisaDocument->update($ceisaUpdates);
        }

        \App\Models\ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'BILLING_BPN_CUSTOMER_UPLOADED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->fresh()->status_tahap ?? 'BILLING_PAID',
            'actor_id' => null,
            'note' => 'Customer mengunggah BPN Pembayaran Billing Pabean via Portal' . (!empty($bpnNumber) ? " (NTPN/BPN: {$bpnNumber})" : '') . '.',
            'created_at' => now(),
        ]);

        try {
            app(\App\Services\Shipment\WorkflowStepKpiService::class)->completeStep(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_08_BILLING_BPN',
                null,
                'BPN pembayaran billing diunggah oleh Customer' . (!empty($bpnNumber) ? " (NTPN: {$bpnNumber})" : '') . '.'
            );
        } catch (\Throwable) {
        }
    }

    /**
     * Klien menambahkan komentar per item/sisi Kiri-Kanan pada Preview Draft PIB/PEB.
     */
    public function storeReviewComment(string $token, Request $request)
    {
        $shipment = Shipment::with(['client', 'ceisaDocument'])->where('portal_token', $token)->firstOrFail();

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return back()->with('error', 'Tautan pelacakan telah kedaluwarsa.');
        }

        $validated = $request->validate([
            'section_key' => 'required|string|max:60',
            'side' => 'required|in:left,right',
            'shipment_item_id' => 'nullable|uuid',
            'field_label' => 'nullable|string|max:120',
            'checklist_key' => 'nullable|string|max:80',
            'comment' => 'required|string|max:2000',
            'author_name' => 'nullable|string|max:120',
        ]);

        $isExport = strtoupper((string) $shipment->type) === 'EXPORT' || str_contains(strtoupper((string) $shipment->jenis_layanan), 'EXPORT');
        $authorName = trim((string) ($validated['author_name'] ?? ''))
            ?: ($shipment->client?->pic_name ?: ($shipment->client?->nama_perusahaan ?? 'Customer'));

        \App\Models\DocumentReviewComment::create([
            'shipment_id' => $shipment->id,
            'ceisa_document_id' => $shipment->ceisa_document_id,
            'document_kind' => $isExport ? 'PEB' : 'PIB',
            'revision_no' => (int) ($shipment->doc_review_revision ?? 1),
            'section_key' => $validated['section_key'],
            'side' => $validated['side'],
            'shipment_item_id' => $validated['shipment_item_id'] ?? null,
            'field_label' => $validated['field_label'] ?? null,
            'author_type' => 'CUSTOMER',
            'author_name' => $authorName,
            'comment' => $validated['comment'],
            'status' => \App\Models\DocumentReviewComment::STATUS_OPEN,
        ]);

        $checklist = is_array($shipment->doc_review_checklist) ? $shipment->doc_review_checklist : [];
        if (!empty($validated['checklist_key'])) {
            $checklist[$validated['checklist_key']] = [
                'status' => 'rejected',
                'updated_by' => $authorName,
                'updated_at' => now()->toIso8601String(),
            ];
        }

        $shipment->update([
            'doc_review_status' => 'CHANGES_REQUESTED',
            'doc_review_approved_at' => null,
            'doc_review_checklist' => $checklist,
        ]);

        \App\Models\ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_REVIEW_CUSTOMER_COMMENT',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'PENDING',
            'actor_id' => null,
            'note' => "Komentar Customer [{$validated['section_key']}/" . ($validated['side'] === 'left' ? 'Kiri' : 'Kanan') . "] {$authorName}: {$validated['comment']}",
            'created_at' => now(),
        ]);

        try {
            app(\App\Services\Shipment\WorkflowStepKpiService::class)->incrementRevision(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_04_CLIENT_APPROVAL',
                "Customer {$authorName} meminta revisi pada {$validated['section_key']}."
            );
        } catch (\Throwable) {
        }

        return back()->with('success', 'Komentar Anda pada preview PIB/PEB berhasil tersimpan & dikirim ke Tim Dokumen.');
    }

    /**
     * Customer menyetujui (Approve) Draft PIB/PEB secara resmi via Portal Link.
     */
    public function approveReviewByToken(string $token, Request $request)
    {
        $shipment = Shipment::with('client')->where('portal_token', $token)->firstOrFail();

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return back()->with('error', 'Tautan pelacakan telah kedaluwarsa.');
        }

        $signer = trim((string) $request->input('signer_name', ''))
            ?: ($shipment->client?->pic_name ?: ($shipment->client?->nama_perusahaan ?? 'Customer'));

        $shipment->update([
            'doc_review_status' => 'APPROVED',
            'doc_review_approved_by_type' => 'CUSTOMER',
            'doc_review_approved_by_name' => $signer,
            'doc_review_approved_at' => now(),
        ]);

        \App\Models\DocumentReviewComment::where('shipment_id', $shipment->id)
            ->where('status', \App\Models\DocumentReviewComment::STATUS_OPEN)
            ->update([
                'status' => \App\Models\DocumentReviewComment::STATUS_RESOLVED,
                'resolved_at' => now(),
                'resolved_by_name' => $signer . ' (Customer Approved)',
            ]);

        \App\Models\ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_REVIEW_CUSTOMER_APPROVED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'APPROVED',
            'actor_id' => null,
            'note' => "Customer Menyetujui Draft PIB/PEB secara resmi via Portal Klien oleh {$signer}.",
            'created_at' => now(),
        ]);

        try {
            app(\App\Services\Shipment\WorkflowStepKpiService::class)->completeStep(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_04_CLIENT_APPROVAL',
                null,
                "Customer menyetujui draft via Portal ({$signer}).",
                true,
                ['approved_by' => 'CUSTOMER', 'signer' => $signer]
            );
        } catch (\Throwable) {
        }

        return back()->with('success', 'Terima kasih! Draft PIB/PEB telah resmi Anda setujui dan proses pengajuan/penagihan dapat dilanjutkan.');
    }

    /**
     * Customer toggle checklist persetujuan per bagian via Portal Token.
     */
    public function toggleReviewChecklistByToken(string $token, Request $request)
    {
        $shipment = Shipment::with('client')->where('portal_token', $token)->firstOrFail();

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => 'Tautan kedaluwarsa.'], 410)
                : back()->with('error', 'Tautan pelacakan telah kedaluwarsa.');
        }

        $validated = $request->validate([
            'item_key' => 'required|string|max:80',
            'status' => 'required|in:approved,rejected,pending',
        ]);

        $signer = $shipment->client?->pic_name ?: ($shipment->client?->nama_perusahaan ?? 'Customer');
        $checklist = is_array($shipment->doc_review_checklist) ? $shipment->doc_review_checklist : [];
        if ($validated['status'] === 'pending') {
            unset($checklist[$validated['item_key']]);
        } else {
            $checklist[$validated['item_key']] = [
                'status' => $validated['status'],
                'updated_by' => $signer,
                'updated_at' => now()->toIso8601String(),
            ];
        }

        $shipment->update(['doc_review_checklist' => $checklist]);

        return $request->wantsJson()
            ? response()->json(['success' => true, 'checklist' => $checklist])
            : back()->with('success', 'Checklist review diperbarui.');
    }

    /**
     * Preview dokumen lampiran pendukung secara aman via Portal Token.
     */
    public function previewDocumentByToken(string $token, string $docId, Request $request)
    {
        $shipment = Shipment::where('portal_token', $token)->firstOrFail();

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            abort(410, 'Tautan pelacakan telah kedaluwarsa.');
        }

        $source = (string) $request->query('source', 'shipment');
        if ($source === 'item') {
            $doc = \App\Models\ShipmentItemDocument::where('shipment_id', $shipment->id)->findOrFail($docId);
            $rawName = (string) ($doc->file_name ?? basename($doc->file_path) ?: 'lampiran.pdf');
        } else {
            $doc = $shipment->documents()->findOrFail($docId);
            $rawName = (string) ($doc->nama_file ?? basename($doc->file_path) ?: 'dokumen.pdf');
        }

        $relPath = (string) $doc->file_path;
        $diskName = null;
        foreach (['private', 'local', 'public'] as $candidate) {
            if ($relPath !== '' && Storage::disk($candidate)->exists($relPath)) {
                $diskName = $candidate;
                break;
            }
        }
        if (!$diskName) {
            abort(404, 'Berkas dokumen tidak ditemukan di penyimpanan.');
        }

        $fullPath = Storage::disk($diskName)->path($relPath);
        $ext = strtolower(pathinfo($rawName, PATHINFO_EXTENSION));
        $safeInlineMimes = [
            'pdf' => ['application/pdf'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
        ];

        $detectedMime = '';
        try {
            if (class_exists(\finfo::class) && is_file($fullPath) && is_readable($fullPath)) {
                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $detectedMime = strtolower((string) (@$finfo->file($fullPath) ?: ''));
            }
        } catch (\Throwable) {
            $detectedMime = '';
        }

        if (isset($safeInlineMimes[$ext]) && in_array($detectedMime, $safeInlineMimes[$ext], true)) {
            return response()->file($fullPath, [
                'Content-Type' => $safeInlineMimes[$ext][0],
                'Content-Disposition' => 'inline; filename="' . addslashes(basename($rawName)) . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
                'Content-Security-Policy' => "frame-ancestors 'self' http://localhost:* http://127.0.0.1:* http://*.test:*",
            ]);
        }

        return response()->download($fullPath, basename($rawName));
    }

    /**
     * Customer mengunggah bukti transfer pembayaran DO langsung (Opsi 2).
     */
    public function uploadDoPaymentProof(string $token, string $reqId, Request $request)
    {
        $shipment = Shipment::where('portal_token', $token)->firstOrFail();

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return back()->with('error', 'Tautan pelacakan telah kedaluwarsa.');
        }

        $request->validate([
            'proof_file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'notes' => 'nullable|string|max:500',
        ]);

        $paymentReq = \App\Models\DoPaymentRequest::where('shipment_id', $shipment->id)->findOrFail($reqId);
        $proofPath = $request->file('proof_file')->store("shipments/{$shipment->id}/do_client_proofs", 'private');

        $paymentReq->update([
            'proof_file_path' => $proofPath,
            'status' => 'PROOF_UPLOADED',
            'paid_by_remark' => $paymentReq->paid_by_remark ?: 'DO DIBAYAR LANGSUNG OLEH CUSTOMER',
            'notes' => trim(($paymentReq->notes ? $paymentReq->notes . ' | ' : '') . 'Bukti Klien: ' . ($request->input('notes') ?: 'Terlampir')),
        ]);

        \App\Models\ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DO_CLIENT_PROOF_UPLOADED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'DO_PROCESSING',
            'actor_id' => null,
            'note' => "Customer mengunggah bukti bayar DO {$paymentReq->request_no} (Remark: DO Dibayar Customer).",
            'created_at' => now(),
        ]);

        // Notifikasi langsung ke tim Finance & DO saat customer upload bukti bayar DO
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('erp_notifications')) {
                $notifyUsers = \App\Models\User::where('is_active', true)
                    ->whereHas('roles', fn ($q) => $q->whereIn('code', ['R-FIN', 'R-DO', 'R-ADM']))
                    ->pluck('id');

                foreach ($notifyUsers as $uid) {
                    \App\Models\ErpNotification::create([
                        'user_id' => $uid,
                        'kind' => 'DO_CLIENT_PROOF_UPLOADED',
                        'channel' => 'ERP_PORTAL',
                        'shipment_id' => $shipment->id,
                        'title' => "Bukti Bayar DO Customer ({$shipment->project_no})",
                        'body' => "Customer mengunggah bukti bayar {$paymentReq->request_no} sebesar Rp " . number_format((float) $paymentReq->amount_idr, 0, ',', '.') . '. Mohon verifikasi di Finance Hub.',
                    ]);
                }
            }
        } catch (\Throwable) {
        }

        return back()->with('success', "Bukti pembayaran DO {$paymentReq->request_no} berhasil dikirim ke tim Finance & DO untuk verifikasi.");
    }

    /**
     * Generate Link Portal Baru & Atur Timer Kedaluwarsa (Admin / Staff Dokumen)
     */
    public function generateToken(Request $request, string $id)
    {
        abort_unless(
            $request->user()?->hasPermission('document.view')
            || $request->user()?->hasPermission('document.edit')
            || Gate::allows('document.view')
            || Gate::allows('document.edit'),
            403
        );

        $request->validate([
            'duration_days' => 'required|integer|min:1|max:90',
        ]);

        $shipment = Shipment::findOrFail($id);
        $durationDays = (int) $request->input('duration_days', 7);

        $token = $shipment->generatePortalToken($durationDays);

        $portalUrl = route('portal.track', $token);
        $expiredFormatted = $shipment->portal_expires_at->format('d/m/Y H:i');

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'token' => $token,
                'portal_url' => $portalUrl,
                'expires_at' => $expiredFormatted,
                'duration_days' => $durationDays,
                'message' => "Tautan portal berhasil dibuat dengan masa aktif {$durationDays} hari.",
            ]);
        }

        return back()->with('success', "Tautan Portal Klien berhasil diperbarui. Masa aktif berlaku hingga {$expiredFormatted} WIB ({$durationDays} hari).");
    }
}
