<?php

namespace App\Http\Controllers;

use App\Models\CeisaReference;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\DoDocument;
use App\Models\DoPaymentRequest;
use App\Models\InspectionPhoto;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\SystemSetting;
use App\Services\Ceisa\CustomsDocumentClassifierService;
use App\Services\Shipment\ShipmentWorkflowService;
use App\Support\CompanyProfile;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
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

    /** @var array<string, array{disk:string,full_path:string}|null> */
    protected array $diskPathCache = [];

    /** @var array<string, bool> */
    protected array $tableExistsCache = [];

    public static function middleware(): array
    {
        return [
            new Middleware('auth', only: ['generateToken']),
            new Middleware('permission:document.create|document.edit', only: ['generateToken']),
        ];
    }

    public function __construct(ShipmentWorkflowService $workflowService)
    {
        $this->workflowService = $workflowService;
    }

    protected function tableExists(string $table): bool
    {
        if (!array_key_exists($table, $this->tableExistsCache)) {
            $this->tableExistsCache[$table] = Schema::hasTable($table);
        }

        return $this->tableExistsCache[$table];
    }

    /**
     * Cari shipment berdasarkan portal_token tanpa terblokir client_access GlobalScope
     * (mis. staf internal yang sedang login namun membuka link portal klien).
     */
    protected function findShipmentByToken(string $token, array $with = []): ?Shipment
    {
        if ($this->tableExists('client_portal_tokens')) {
            $tokenHash = hash('sha256', $token);
            $revoked = DB::table('client_portal_tokens')
                ->where('token_hash', $tokenHash)
                ->whereNotNull('revoked_at')
                ->exists();
            if ($revoked) {
                return null;
            }
        }

        return Shipment::withoutGlobalScope('client_access')
            ->where('portal_token', $token)
            ->with($with)
            ->first();
    }

    /**
     * Pastikan token valid dan belum kedaluwarsa untuk endpoint download / preview berkas.
     */
    protected function resolveActiveShipmentOrAbort(string $token, array $with = []): Shipment
    {
        $shipment = $this->findShipmentByToken($token, $with);
        if (!$shipment) {
            abort(404, 'Tautan pelacakan tidak ditemukan.');
        }

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            abort(410, 'Tautan pelacakan telah kedaluwarsa.');
        }

        return $shipment;
    }

    /**
     * Cek apakah berkas fisik tersedia di salah satu disk penyimpanan (dengan memoization per-request).
     */
    protected function resolveExistingDiskPath(?string $relPath): ?array
    {
        $path = trim((string) $relPath);
        if ($path === '') {
            return null;
        }

        if (array_key_exists($path, $this->diskPathCache)) {
            return $this->diskPathCache[$path];
        }

        foreach (['private', 'local', 'public'] as $disk) {
            try {
                if (Storage::disk($disk)->exists($path)) {
                    return $this->diskPathCache[$path] = ['disk' => $disk, 'full_path' => Storage::disk($disk)->path($path)];
                }
            } catch (\Throwable) {
            }
        }

        $privateRoot = realpath(storage_path('app/private'));
        $resolvedReal = realpath($path);
        if (
            $privateRoot !== false
            && $resolvedReal !== false
            && str_starts_with($resolvedReal, $privateRoot . DIRECTORY_SEPARATOR)
            && is_file($resolvedReal)
        ) {
            return $this->diskPathCache[$path] = ['disk' => 'absolute', 'full_path' => $resolvedReal];
        }

        return $this->diskPathCache[$path] = null;
    }

    /**
     * Stream berkas inline aman (PDF/Image) atau download bila tipe lain.
     */
    protected function streamStoredFile(string $relPath, string $rawName)
    {
        $resolved = $this->resolveExistingDiskPath($relPath);
        if (!$resolved) {
            abort(404, 'Berkas dokumen tidak ditemukan di penyimpanan.');
        }

        $fullPath = $resolved['full_path'];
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

        $safeFilename = preg_replace('/[\r\n"\\\\]+/', '_', basename($rawName)) ?: 'document';

        if (isset($safeInlineMimes[$ext]) && in_array($detectedMime, $safeInlineMimes[$ext], true)) {
            $mtime = @filemtime($fullPath) ?: time();
            $size = @filesize($fullPath) ?: 0;
            $etag = '"' . sha1($fullPath . '|' . $mtime . '|' . $size) . '"';
            $headers = [
                'Content-Type' => $safeInlineMimes[$ext][0],
                'Content-Disposition' => 'inline; filename="' . $safeFilename . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=180, must-revalidate',
                'ETag' => $etag,
                'Last-Modified' => gmdate('D, d M Y H:i:s', $mtime) . ' GMT',
                'Content-Security-Policy' => "frame-ancestors 'self'",
            ];

            if (in_array($etag, request()->getETags(), true)) {
                return response('', 304, $headers);
            }

            return response()->file($fullPath, $headers);
        }

        return response()->download($fullPath, $safeFilename, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Format nomor WhatsApp support resmi perusahaan dari pengaturan sistem / profil perusahaan.
     */
    public static function resolveSupportWhatsappNumber(): string
    {
        $company = CompanyProfile::get();
        $raw = (string) (SystemSetting::get('company_whatsapp', '') ?: ($company['phone'] ?? CompanyProfile::DEFAULT_PHONE));
        $digits = preg_replace('/[^0-9]/', '', $raw) ?: '622138882136';

        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (!str_starts_with($digits, '62')) {
            $digits = '62' . $digits;
        }

        return $digits;
    }

    /**
     * Index router (Redirects only when a valid token is explicitly provided; never exposes latest shipment)
     */
    public function index(Request $request, ?string $token = null)
    {
        if ($token) {
            $shipment = $this->findShipmentByToken($token);
            if ($shipment) {
                return redirect()->route('portal.track', $token);
            }
        }

        return response()->view('portal.expired', [
            'reason' => 'NOT_FOUND',
            'title' => 'Tautan Pelacakan Tidak Ditemukan',
            'message' => 'Gunakan tautan pelacakan unik resmi dari tim kami.',
            'shipment' => null,
            'supportWhatsappNumber' => self::resolveSupportWhatsappNumber(),
        ], 404);
    }

    /**
     * Halaman Pelacakan Kargo Proyek Mandiri Klien (Dedicated Per Proyek)
     */
    public function track(string $token)
    {
        $shipment = $this->findShipmentByToken($token, [
            'client',
            'shippingVendor',
            'ceisaDocument',
            'documents',
            'items.customsDocuments',
            'itemCustomsDocuments',
            'reviewComments',
            'doDocuments',
            'doExtensions',
            'inspectionPhotos',
            'events',
        ]);

        // 1. Token tidak ditemukan
        if (!$shipment) {
            return response()->view('portal.expired', [
                'reason' => 'NOT_FOUND',
                'title' => 'Tautan Pelacakan Tidak Ditemukan',
                'message' => 'Tautan pelacakan kargo yang Anda buka tidak terdaftar dalam sistem GENIE ERP atau telah diperbarui oleh Tim Operasional.',
                'shipment' => null,
                'supportWhatsappNumber' => self::resolveSupportWhatsappNumber(),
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
                'supportWhatsappNumber' => self::resolveSupportWhatsappNumber(),
            ], 403);
        }

        // 3. Update waktu akses terakhir (throttled agar tidak memicu write-lock & mengubah updated_at pada F5 berulang)
        if ($shipment->portal_last_accessed_at === null || $shipment->portal_last_accessed_at->lt(now()->subMinutes(2))) {
            DB::table('shipments')
                ->where('id', $shipment->id)
                ->update(['portal_last_accessed_at' => now()]);
        }

        try {
            $tokenId = null;
            if ($this->tableExists('client_portal_tokens')) {
                $tokenHash = hash('sha256', $token);
                $tokenRecord = DB::table('client_portal_tokens')
                    ->where('token_hash', $tokenHash)
                    ->first(['id', 'last_used_at']);
                if ($tokenRecord) {
                    $tokenId = $tokenRecord->id;
                    $lastUsed = $tokenRecord->last_used_at ? Carbon::parse($tokenRecord->last_used_at) : null;
                    if ($lastUsed === null || $lastUsed->lt(now()->subMinutes(2))) {
                        DB::table('client_portal_tokens')
                            ->where('id', $tokenRecord->id)
                            ->update(['last_used_at' => now(), 'updated_at' => now()]);
                    }
                }
            }

            if ($this->tableExists('client_portal_activity')) {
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

        // Map tahapan internal (0 - 11) ke 6 fase perjalanan kargo ramah klien
        $stageIndex = (int) $shipment->stage_index;
        $activePhase = $this->mapStageToPhase($stageIndex);

        $structuredDraft = DocumentReviewController::buildStructuredDraft($shipment);

        // Hanya tampilkan invoice aktif dengan eager-loading lines untuk mencegah N+1 pada hasJasaItems()/hasRembesItems()
        $clientInvoices = ClientInvoice::with('lines:id,invoice_id,line_kind')
            ->where('shipment_id', $shipment->id)
            ->whereNotIn('status', ['DRAFT', 'VOID', 'CANCELLED'])
            ->orderByDesc('tanggal')
            ->orderByDesc('created_at')
            ->get();

        $doPaymentRequests = DoPaymentRequest::where('shipment_id', $shipment->id)
            ->where('payment_option', DoPaymentRequest::OPTION_CLIENT_PAY)
            ->latest()
            ->get();

        $portalSummary = $this->buildPortalSummary($shipment, $token, $clientInvoices, $doPaymentRequests);
        $liveSnapshot = $this->buildLiveSnapshot($shipment, $portalSummary, $clientInvoices, $doPaymentRequests);

        return view('portal.track', compact(
            'shipment',
            'client',
            'activePhase',
            'remainingHuman',
            'diffHours',
            'diffDays',
            'structuredDraft',
            'clientInvoices',
            'doPaymentRequests',
            'portalSummary',
            'liveSnapshot'
        ));
    }

    /**
     * Endpoint JSON ringan untuk auto-refresh status pelacakan portal klien (tanpa menulis activity spam).
     */
    public function liveStatus(string $token): JsonResponse
    {
        $shipment = $this->findShipmentByToken($token, [
            'shippingVendor',
            'ceisaDocument',
            'documents',
            'doDocuments',
            'inspectionPhotos',
            'events',
        ]);

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'reason' => 'NOT_FOUND',
                'message' => 'Tautan pelacakan tidak ditemukan.',
            ], 404, ['Cache-Control' => 'no-store, max-age=0']);
        }

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return response()->json([
                'success' => false,
                'reason' => 'EXPIRED',
                'message' => 'Tautan pelacakan telah kedaluwarsa.',
            ], 410, ['Cache-Control' => 'no-store, max-age=0']);
        }

        $clientInvoices = ClientInvoice::where('shipment_id', $shipment->id)
            ->whereNotIn('status', ['DRAFT', 'VOID', 'CANCELLED'])
            ->get(['id', 'status', 'total_tagihan_idr', 'paid_amount_idr', 'deposit_deducted_idr', 'sisa_tagihan_idr', 'note_type']);

        $doPaymentRequests = DoPaymentRequest::where('shipment_id', $shipment->id)
            ->where('payment_option', DoPaymentRequest::OPTION_CLIENT_PAY)
            ->get(['id', 'status', 'amount_idr']);

        $isExport = $shipment->is_export;
        $statusLabels = $this->resolvePortalStatusLabels($isExport);
        $rawStatus = (string) ($shipment->status_tahap ?: 'DOC_COLLECTING');
        $cleanStatus = $statusLabels[$rawStatus] ?? ucwords(strtolower(str_replace('_', ' ', $rawStatus)));
        $ceisa = $shipment->ceisaDocument;
        $raw = is_array($ceisa?->raw_payload) ? $ceisa->raw_payload : [];

        $officialAju = $ceisa?->nomor_aju ?: ($raw['nomorAju'] ?? null);
        $nomorDaftar = $ceisa?->nomor_daftar ?: ($raw['nomorDaftar'] ?? null);
        $tanggalDaftar = $ceisa?->tanggal_daftar
            ? $ceisa->tanggal_daftar->format('d/m/Y')
            : (!empty($raw['tanggalDaftar']) && strtotime((string) $raw['tanggalDaftar']) ? date('d/m/Y', strtotime((string) $raw['tanggalDaftar'])) : null);
        $nomorSppbNpe = $ceisa?->nomor_sppb_npe ?: ($raw['nomorSppb'] ?? ($raw['nomorNpe'] ?? null));
        $tanggalSppbNpe = $ceisa?->tanggal_sppb_npe ? $ceisa->tanggal_sppb_npe->format('d/m/Y') : null;
        $billingCode = trim((string) ($ceisa?->kode_billing ?: ($shipment->billing_code ?: '')));

        $partialSummary = [
            'clean_status' => $cleanStatus,
            'channel' => strtoupper((string) ($shipment->customs_channel ?: ($ceisa?->jalur ?: ''))),
            'nomor_aju' => $officialAju,
            'nomor_daftar' => $nomorDaftar,
            'tanggal_daftar' => $tanggalDaftar,
            'nomor_sppb_npe' => $nomorSppbNpe,
            'tanggal_sppb_npe' => $tanggalSppbNpe,
            'billing_code' => $billingCode !== '' ? $billingCode : null,
            'is_billing_paid' => $shipment->isBillingPaid(),
            'do_is_released' => (bool) $shipment->do_is_released,
            'do_number' => $shipment->nomor_do,
            'timeline_events' => $this->buildClientTimelineEvents($shipment, $statusLabels),
            'documents_count' => ($shipment->documents ?? collect())->count(),
            'photos_count' => ($shipment->inspectionPhotos ?? collect())->filter(fn ($p) => $this->resolveExistingDiskPath($p->file_path) !== null)->count(),
        ];

        $snapshot = $this->buildLiveSnapshot($shipment, $partialSummary, $clientInvoices, $doPaymentRequests);

        return response()->json([
            'success' => true,
            'snapshot' => $snapshot,
        ], 200, ['Cache-Control' => 'no-store, max-age=0']);
    }

    protected function mapStageToPhase(int $stageIndex): int
    {
        return match (true) {
            $stageIndex >= 10 => 5,
            $stageIndex >= 8  => 4,
            $stageIndex >= 5  => 3,
            $stageIndex === 4 => 2,
            $stageIndex >= 2  => 1,
            default           => 0,
        };
    }

    /**
     * @return array<string, string>
     */
    protected function resolvePortalStatusLabels(bool $isExport): array
    {
        $docKind = $isExport ? 'PEB' : 'PIB';

        return [
            'DOC_COLLECTING' => 'Pengumpulan Berkas',
            'DRAFT' => 'Draft Proyek',
            'DOCUMENT_RECEIVED' => 'Berkas Diterima',
            'P01_INTAKE' => 'Penerimaan Berkas',
            'DOC_COLLECTED' => 'Berkas Terkumpul',
            'DOC_READY' => 'Berkas Siap Klasifikasi',
            'P02_DOCS_VERIFIED' => 'Berkas Terverifikasi',
            'HS_DETECTED' => 'Klasifikasi HS & Lartas',
            'P03_HS_DETECTED' => 'Klasifikasi HS Selesai',
            'DRAFT_REVIEW' => "Review Draft {$docKind}",
            'DRAFT_PIB' => "Draft {$docKind} Siap",
            'P04_CEISA_DRAFT' => "Draft {$docKind} CEISA",
            'CEISA_SUBMITTED' => "Terkirim ke CEISA ({$docKind})",
            'P05_CEISA_SUBMITTED' => 'Terkirim ke CEISA',
            'BILLING_ISSUED' => 'Billing MPN G3 Terbit',
            'BILLING_PAID' => 'Billing Pabean Lunas',
            'DO_PROCESSING' => 'Proses Penebusan DO',
            'DO_PENDING' => 'Proses Penebusan DO',
            'P07_DO_RELEASE' => 'Proses Rilis DO',
            'DO_RELEASED' => 'DO Pelayaran Rilis',
            'STUFFING' => 'Proses Stuffing & Depo',
            'GATE_IN' => 'Gate In Pelabuhan (CY)',
            'GATE_IN_CY' => 'Gate In Pelabuhan (CY)',
            'ARRIVED' => 'Kapal Sandar / Tiba',
            'P06_CUSTOMS_CLEARANCE' => 'Proses Kepabeanan',
            'TRAFFIC_HOLD' => $isExport ? 'Pemeriksaan Fisik Ekspor (PPB)' : 'Pemeriksaan Fisik (SPJM / Hold)',
            'INSPECTION_CUSTOMS' => 'Pemeriksaan Fisik Bea Cukai',
            'PPB_INSPECTION' => 'Pemeriksaan Fisik Ekspor (PPB)',
            'TRAFFIC_SPPB' => $isExport ? 'Proses NPE Bea Cukai' : 'Proses SPPB Bea Cukai',
            'SPPB_ISSUED' => 'SPPB Bea Cukai Terbit',
            'SPPB_RELEASED' => 'SPPB Bea Cukai Terbit',
            'NPE_ISSUED' => 'NPE Ekspor Terbit',
            'NPE_RELEASED' => 'NPE Ekspor Terbit',
            'TRAFFIC_GATE_OUT' => 'Kargo Keluar TPS (Gate Out)',
            'GATE_OUT' => 'Kargo Keluar TPS (Gate Out)',
            'VESSEL_LOADING' => 'Pemuatan ke Kapal',
            'VESSEL_DEPARTED' => 'Kapal Berangkat (ATD)',
            'P08_TRAFFIC_DELIVERY' => 'Pengiriman Kargo',
            'ON_DELIVERY' => 'Truk Menuju Gudang',
            'DELIVERY' => 'Dalam Pengiriman Darat',
            'ATD_DEPARTED' => 'Kapal Berangkat (ATD)',
            'DELIVERED' => 'Kargo Tiba di Gudang',
            'DELIVERED_POD' => 'Tiba di Gudang (POD Terverifikasi)',
            'FINAL_BL_ISSUED' => 'Final B/L Terbit',
            'INVOICED_P19' => 'Penagihan & Selesai',
            'COMPLETED' => 'Proyek Selesai',
            'P09_COMPLETED' => 'Proyek Selesai',
            'CLOSED' => 'Proyek Ditutup (Selesai)',
        ];
    }

    /**
     * @param  array<string, string>  $statusLabels
     * @return array<int, array<string, mixed>>
     */
    protected function buildClientTimelineEvents(Shipment $shipment, array $statusLabels): array
    {
        $hiddenInternalCodes = [
            'INTERNAL_MEMO',
            'COST_ADDED',
            'VENDOR_BILL_CREATED',
            'EXPENSE_REQUEST_CREATED',
            'EXPENSE_REQUEST_APPROVED',
            'JOURNAL_POSTED',
            'ROLLBACK_STAGE',
            'JUMP_STAGE_REQUESTED',
            'JUMP_STAGE_APPROVED',
        ];

        return ($shipment->events ?? collect())
            ->reject(fn ($ev) => in_array(strtoupper((string) $ev->process_code), $hiddenInternalCodes, true))
            ->take(15)
            ->map(function ($ev) use ($statusLabels) {
                $toStatus = (string) ($ev->to_status ?: '');
                return [
                    'code' => (string) ($ev->process_code ?: 'UPDATE'),
                    'status_label' => $statusLabels[$toStatus] ?? ($toStatus !== '' ? ucwords(strtolower(str_replace('_', ' ', $toStatus))) : null),
                    'note' => (string) ($ev->note ?: 'Pembaruan status pengapalan'),
                    'created_at' => $ev->created_at ? Carbon::parse($ev->created_at)->format('d M Y, H:i') : '-',
                ];
            })->values()->all();
    }

    /**
     * Susun grup katalog jenis dokumen dinamis persis seperti Form PIB (BC 2.0) & PEB (BC 3.0)
     * dari CeisaReference (72+ kode resmi CEISA 4.0 + referensi kustom database).
     *
     * @return array<string, array<string, string>>
     */
    protected function buildPortalDocumentTypeGroups(): array
    {
        $groups = [
            'Pembayaran Pajak & Billing Pabean' => [
                'BUKTI_BAYAR_BILLING' => 'BPN / Bukti Bayar Billing Pabean (NTPN)',
            ],
        ];

        $grouped = CeisaReference::groupedDokumenCatalog();
        $nameMap = CeisaReference::dokumenNameMap();
        $seen = [];

        foreach ($grouped as $groupLabel => $items) {
            $groupOptions = [];
            foreach ($items as $code => $defaultName) {
                $k = (string) $code;
                $label = $nameMap[$k] ?? $defaultName;
                $groupOptions[$k] = "{$k} - {$label}";
                $seen[$k] = true;
            }
            if (!empty($groupOptions)) {
                $groups[$groupLabel] = $groupOptions;
            }
        }

        $customOptions = [];
        foreach ($nameMap as $code => $name) {
            $k = (string) $code;
            if (!isset($seen[$k])) {
                $customOptions[$k] = "{$k} - {$name}";
            }
        }
        if (!empty($customOptions)) {
            $groups['Referensi Dokumen Kustom CEISA'] = $customOptions;
        }

        return $groups;
    }

    /**
     * Snapshot ringkas status real-time untuk sinkronisasi otomatis portal.
     *
     * @param  array<string, mixed>  $portalSummary
     * @return array<string, mixed>
     */
    protected function buildLiveSnapshot(Shipment $shipment, array $portalSummary, $clientInvoices, $doPaymentRequests): array
    {
        $stageIndex = (int) $shipment->stage_index;
        $activePhase = $this->mapStageToPhase($stageIndex);
        $documentsCount = $portalSummary['documents_count'] ?? count($portalSummary['documents_list'] ?? []);
        $photosCount = $portalSummary['photos_count'] ?? count($portalSummary['gallery_photos'] ?? []);
        $invoicesCount = $clientInvoices->count();
        $doPayRequestsCount = $doPaymentRequests->count();
        $timelineEvents = $portalSummary['timeline_events'] ?? [];

        $payload = [
            'status_tahap' => (string) ($shipment->status_tahap ?: 'DOC_COLLECTING'),
            'clean_status' => (string) ($portalSummary['clean_status'] ?? ''),
            'stage_index' => $stageIndex,
            'active_phase' => $activePhase,
            'phase_number' => min(6, $activePhase + 1),
            'is_completed_all' => $activePhase >= 5 && $stageIndex >= 11,
            'channel' => (string) ($portalSummary['channel'] ?? ''),
            'nomor_aju' => $portalSummary['nomor_aju'] ?? null,
            'nomor_daftar' => $portalSummary['nomor_daftar'] ?? null,
            'tanggal_daftar' => $portalSummary['tanggal_daftar'] ?? null,
            'nomor_sppb_npe' => $portalSummary['nomor_sppb_npe'] ?? null,
            'tanggal_sppb_npe' => $portalSummary['tanggal_sppb_npe'] ?? null,
            'billing_code' => $portalSummary['billing_code'] ?? null,
            'is_billing_paid' => (bool) ($portalSummary['is_billing_paid'] ?? false),
            'do_is_released' => (bool) ($portalSummary['do_is_released'] ?? false),
            'do_number' => $portalSummary['do_number'] ?? null,
            'trucking_vendor_name' => $shipment->trucking_vendor_name ?: '-',
            'truck_plate_number' => $shipment->truck_plate_number ?: '-',
            'driver_name' => $shipment->driver_name ?: '-',
            'driver_phone' => $shipment->driver_phone ?: '-',
            'surat_jalan_gate_out' => ($shipment->surat_jalan_number ?: '-') . ($shipment->gate_out_at ? ' · ' . $shipment->gate_out_at->format('d/m/Y H:i') : ''),
            'pod_status' => $shipment->pod_signed_at ? ('Diterima ' . $shipment->pod_signed_at->format('d/m/Y H:i')) : 'Belum POD',
            'pod_signed' => $shipment->pod_signed_at !== null,
            'doc_review_status' => (string) ($shipment->doc_review_status ?? 'PENDING'),
            'documents_count' => $documentsCount,
            'photos_count' => $photosCount,
            'invoices_count' => $invoicesCount,
            'do_payment_requests_count' => $doPayRequestsCount,
            'timeline_events' => $timelineEvents,
        ];

        $payload['reload_signature'] = sha1(json_encode([
            'docs' => $documentsCount,
            'photos' => $photosCount,
            'invoices' => $invoicesCount,
            'do_reqs' => $doPayRequestsCount,
            'review' => $payload['doc_review_status'],
            'billing_code' => $payload['billing_code'],
            'do_released' => $payload['do_is_released'],
            'invoice_statuses' => $clientInvoices->pluck('status')->values()->all(),
        ]));
        $payload['state_hash'] = sha1(json_encode($payload));
        $payload['checked_at'] = now()->format('H:i:s') . ' WIB';

        return $payload;
    }

    /**
     * Konsolidasi seluruh data real lintas modul (Shipment, CEISA, Items, DO, Traffic, Finance)
     * menjadi 1 sumber kebenaran agar tidak ada angka fiktif atau perbedaan antar-tab.
     */
    protected function buildPortalSummary(Shipment $shipment, string $token, $clientInvoices, $doPaymentRequests = null): array
    {
        $ceisa = $shipment->ceisaDocument;
        $raw = is_array($ceisa?->raw_payload) ? $ceisa->raw_payload : [];
        $items = $shipment->items ?? collect();
        $isExport = $shipment->is_export;
        $docKind = $isExport ? 'PEB' : 'PIB';

        $statusLabels = $this->resolvePortalStatusLabels($isExport);
        $rawStatus = (string) ($shipment->status_tahap ?: 'DOC_COLLECTING');
        $cleanStatus = $statusLabels[$rawStatus] ?? ucwords(strtolower(str_replace('_', ' ', $rawStatus)));

        $phases = $isExport
            ? [
                ['title' => 'Pengumpulan Dokumen', 'desc' => 'Booking, SI, Commercial Invoice & Packing List diverifikasi.'],
                ['title' => 'Pabean PEB (BC 3.0)', 'desc' => 'Draft PEB disetujui, diajukan ke CEISA 4.0 & Billing (jika ada).'],
                ['title' => 'Stuffing & Depo', 'desc' => 'Pengambilan kontainer kosong & proses muat di gudang.'],
                ['title' => 'Gate In CY & NPE', 'desc' => 'Kontainer masuk pelabuhan & Nota Pelayanan Ekspor terbit.'],
                ['title' => 'Pemuatan & Kapal', 'desc' => 'Loading ke sarana pengangkut hingga keberangkatan kapal.'],
                ['title' => 'Final B/L & Selesai', 'desc' => 'Original B/L terbit & penyelesaian administrasi ekspor.'],
            ]
            : [
                ['title' => 'Pengumpulan Dokumen', 'desc' => 'Invoice, Packing List, B/L & dokumen fasilitas diterima.'],
                ['title' => 'Pabean & Pajak (PIB)', 'desc' => 'Draft PIB disetujui, diajukan ke CEISA & Billing MPN terbit.'],
                ['title' => 'DO Pelayaran', 'desc' => 'Penebusan & penerbitan Delivery Order agen pelayaran.'],
                ['title' => 'Kedatangan & SPPB', 'desc' => 'Kapal sandar, penetapan jalur & SPPB resmi terbit.'],
                ['title' => 'Pengiriman Darat', 'desc' => 'Gate Out TPS & pengantaran armada truk ke gudang penerima.'],
                ['title' => 'POD & Selesai', 'desc' => 'Kargo tiba di gudang penerima & dokumen POD terverifikasi.'],
            ];

        // Konsolidasi Identitas CEISA
        $officialAju = $ceisa?->nomor_aju ?: ($raw['nomorAju'] ?? null);
        $nomorDaftar = $ceisa?->nomor_daftar ?: ($raw['nomorDaftar'] ?? null);
        $tanggalDaftar = $ceisa?->tanggal_daftar
            ? $ceisa->tanggal_daftar->format('d/m/Y')
            : (!empty($raw['tanggalDaftar']) && strtotime((string) $raw['tanggalDaftar']) ? date('d/m/Y', strtotime((string) $raw['tanggalDaftar'])) : null);
        $nomorSppbNpe = $ceisa?->nomor_sppb_npe ?: ($raw['nomorSppb'] ?? ($raw['nomorNpe'] ?? null));
        $tanggalSppbNpe = $ceisa?->tanggal_sppb_npe ? $ceisa->tanggal_sppb_npe->format('d/m/Y') : null;
        $channel = strtoupper((string) ($shipment->customs_channel ?: ($ceisa?->jalur ?: '')));

        // Konsolidasi Kontainer, Berat, Kemasan & Valuasi
        $rawContainers = is_array($raw['kontainer'] ?? null) ? $raw['kontainer'] : [];
        $totalKontainer = (int) ($shipment->total_kontainer ?: ($ceisa?->total_kontainer ?: count($rawContainers)));
        $nomorKontainer = trim((string) ($shipment->nomor_kontainer ?: ''));
        if ($nomorKontainer === '' && !empty($rawContainers)) {
            $nomorKontainer = collect($rawContainers)
                ->map(fn ($c) => is_array($c) ? trim((string) ($c['nomorKontainer'] ?? $c['nomor'] ?? '')) : '')
                ->filter()
                ->implode(', ');
        }

        $totalNetto = (float) ($shipment->total_netto ?: 0);
        if ($totalNetto <= 0) {
            $totalNetto = (float) ($ceisa?->total_netto ?: ($raw['netto'] ?? 0));
        }
        if ($totalNetto <= 0 && $items->isNotEmpty()) {
            $totalNetto = (float) $items->sum('berat_netto');
        }

        $totalBruto = (float) ($shipment->total_bruto ?: 0);
        if ($totalBruto <= 0) {
            $totalBruto = (float) ($ceisa?->total_bruto ?: ($raw['bruto'] ?? 0));
        }
        if ($totalBruto <= 0 && $items->isNotEmpty()) {
            $totalBruto = (float) $items->sum('berat_bruto');
        }

        $totalKemasan = (int) ($shipment->total_kemasan ?: 0);
        if ($totalKemasan <= 0) {
            $totalKemasan = (int) ($ceisa?->total_kemasan ?: 0);
        }
        if ($totalKemasan <= 0 && !empty($raw['kemasan']) && is_array($raw['kemasan'])) {
            $totalKemasan = (int) collect($raw['kemasan'])->sum(fn ($k) => (int) ($k['jumlahKemasan'] ?? 0));
        }
        if ($totalKemasan <= 0 && $items->isNotEmpty()) {
            $totalKemasan = (int) $items->sum('jumlah_kemasan');
        }

        $jenisKemasan = trim((string) ($shipment->jenis_kemasan ?: ''));
        if ($jenisKemasan === '' && !empty($raw['kemasan'][0]['kodeJenisKemasan'])) {
            $jenisKemasan = (string) $raw['kemasan'][0]['kodeJenisKemasan'];
        }
        if ($jenisKemasan === '' && $items->isNotEmpty()) {
            $jenisKemasan = (string) ($items->first()->jenis_kemasan ?: 'PKG');
        }
        if ($jenisKemasan === '') {
            $jenisKemasan = 'PKG';
        }

        $kodeValuta = strtoupper((string) ($shipment->kode_valuta ?: ($ceisa?->kode_valuta ?: ($raw['kodeValuta'] ?? 'USD'))));
        $totalNilaiValuta = (float) ($shipment->total_nilai_valuta ?: 0);
        if ($totalNilaiValuta <= 0) {
            $totalNilaiValuta = (float) ($ceisa?->total_nilai ?: ($raw['cif'] ?? ($raw['fob'] ?? 0)));
        }
        if ($totalNilaiValuta <= 0 && $items->isNotEmpty()) {
            $totalNilaiValuta = (float) $items->sum('nilai_fob');
        }

        $ndbmKurs = (float) ($shipment->ndbm_kurs ?: ($ceisa?->ndbm_kurs ?: ($raw['ndpbm'] ?? 0)));
        $totalNilaiIdr = (float) ($shipment->total_nilai_idr ?: ($ceisa?->total_nilai_idr ?: 0));
        if ($totalNilaiIdr <= 0 && $totalNilaiValuta > 0 && $ndbmKurs > 0) {
            $totalNilaiIdr = round($totalNilaiValuta * $ndbmKurs);
        }

        // Konsolidasi Pelabuhan & Kapal
        $angkut0 = is_array($raw['pengangkut'][0] ?? null) ? $raw['pengangkut'][0] : [];
        $pelabuhanMuat = trim((string) ($shipment->pelabuhan_muat ?: ($raw['kodePelMuat'] ?? '')));
        $pelabuhanBongkar = trim((string) ($shipment->pelabuhan_bongkar ?: ($raw['kodePelTujuan'] ?? '')));
        $namaKapal = trim((string) ($shipment->nama_kapal ?: ($angkut0['namaPengangkut'] ?? '')));
        $voyageNo = trim((string) ($shipment->voyage_no ?: ($angkut0['nomorPengangkut'] ?? '')));
        $tpsLocation = trim((string) ($shipment->tps_location ?: ($ceisa?->kode_tps ?: ($raw['kodeTps'] ?? ''))));

        // Konsolidasi Billing Pabean (STRICT: tidak pernah mengarang 11% dari nilai IDR)
        $billingCode = trim((string) ($ceisa?->kode_billing ?: ($shipment->billing_code ?: '')));
        $officialBillingTotal = (float) ($ceisa?->total_billing ?? 0);
        if ($officialBillingTotal <= 0 && !empty($raw['pungutan']) && is_array($raw['pungutan'])) {
            $officialBillingTotal = (float) collect($raw['pungutan'])->sum(fn ($p) => (float) ($p['dibayar'] ?? $p['nilai'] ?? 0));
        }
        $isBillingOfficial = $officialBillingTotal > 0;
        $totalBilling = $isBillingOfficial
            ? $officialBillingTotal
            : (!$isExport && $items->isNotEmpty() ? (float) ($shipment->estimated_taxes['total_billing'] ?? 0) : 0.0);
        $billingDueDate = $ceisa?->tgl_jatuh_tempo_billing
            ? Carbon::parse($ceisa->tgl_jatuh_tempo_billing)->format('d/m/Y H:i') . ' WIB'
            : null;
        $isBillingPaid = $shipment->isBillingPaid();

        // Konsolidasi Valid DO & Berkas DO
        $validDoDoc = ($shipment->doDocuments ?? collect())
            ->filter(fn ($d) => in_array($d->doc_category, [DoDocument::CATEGORY_VALID_DO, DoDocument::CATEGORY_EXT_DO], true))
            ->first(fn ($d) => $this->resolveExistingDiskPath($d->file_path) !== null);

        // Konsolidasi POD & Surat Jalan
        $podDoc = ($shipment->documents ?? collect())
            ->where('jenis_dokumen', 'POD_SURAT_JALAN')
            ->sortByDesc('created_at')
            ->first(fn ($d) => $this->resolveExistingDiskPath($d->file_path) !== null);

        $podExt = $podDoc ? strtolower(pathinfo((string) ($podDoc->nama_file ?: $podDoc->file_path), PATHINFO_EXTENSION)) : '';
        $podIsImage = $podDoc !== null && in_array($podExt, ['jpg', 'jpeg', 'png', 'webp'], true);

        // Galeri Foto Lapangan (Inspection Photos + POD Image jika ada)
        $galleryPhotos = [];
        foreach (($shipment->inspectionPhotos ?? collect()) as $photo) {
            if ($this->resolveExistingDiskPath($photo->file_path) === null) {
                continue;
            }
            $galleryPhotos[] = [
                'id' => (string) $photo->id,
                'url' => route('portal.photo', ['token' => $token, 'photoId' => $photo->id]),
                'stage' => (string) $photo->stage_label,
                'caption' => (string) ($photo->caption ?: $photo->file_name ?: 'Dokumentasi Lapangan'),
                'seal_number' => (string) ($photo->seal_number ?: ''),
                'taken_at' => $photo->taken_at ? $photo->taken_at->format('d/m/Y H:i') : ($photo->created_at ? $photo->created_at->format('d/m/Y H:i') : '-'),
                'type' => 'INSPECTION',
            ];
        }
        if ($podDoc && $podIsImage) {
            $galleryPhotos[] = [
                'id' => 'pod-' . $podDoc->id,
                'url' => route('portal.pod-file', ['token' => $token]),
                'stage' => 'Bukti Serah Terima (POD / Surat Jalan)',
                'caption' => (string) ($podDoc->catatan ?: $podDoc->nama_file ?: 'Bukti POD Surat Jalan'),
                'seal_number' => (string) ($shipment->surat_jalan_number ?: ''),
                'taken_at' => $shipment->pod_signed_at ? $shipment->pod_signed_at->format('d/m/Y H:i') : ($podDoc->created_at ? $podDoc->created_at->format('d/m/Y H:i') : '-'),
                'type' => 'POD',
            ];
        }

        // Berkas Terlampir (dengan status file fisik & URL preview aman)
        $documentsList = ($shipment->documents ?? collect())->map(function ($doc) use ($token) {
            $hasFile = $this->resolveExistingDiskPath($doc->file_path) !== null;
            return [
                'id' => (string) $doc->id,
                'jenis_dokumen' => (string) $doc->jenis_dokumen,
                'nama_file' => (string) ($doc->nama_file ?: $doc->jenis_dokumen),
                'status' => (string) ($doc->status ?: 'DITERIMA'),
                'created_at' => $doc->created_at ? $doc->created_at->format('d/m/Y H:i') : '-',
                'has_file' => $hasFile,
                'preview_url' => $hasFile ? route('portal.preview-doc', ['token' => $token, 'docId' => $doc->id, 'source' => 'shipment']) : null,
            ];
        })->values()->all();

        // Riwayat Milestone / Aktivitas Klien (saring event internal sensitif)
        $timelineEvents = $this->buildClientTimelineEvents($shipment, $statusLabels);

        // Ringkasan Tagihan Aktif (memperhitungkan Credit Note negatif)
        $totalInvoiced = 0.0;
        $totalPaid = 0.0;
        $totalOutstanding = 0.0;
        foreach ($clientInvoices as $inv) {
            $sign = strtoupper((string) ($inv->note_type ?? '')) === 'CREDIT_NOTE' ? -1.0 : 1.0;
            $gross = (float) ($inv->total_tagihan_idr ?? 0);
            $paid = (float) ($inv->paid_amount_idr ?? 0) + (float) ($inv->deposit_deducted_idr ?? 0);
            $sisa = $inv->status === 'PAID'
                ? 0.0
                : max(0.0, (float) ($inv->sisa_tagihan_idr ?? max(0.0, $gross - $paid)));

            $totalInvoiced += $sign * $gross;
            $totalPaid += $sign * min($gross, $paid);
            $totalOutstanding += $sign * $sisa;
        }

        $company = CompanyProfile::get();
        $rawSupportPhone = (string) (SystemSetting::get('company_whatsapp', '') ?: ($company['phone'] ?? CompanyProfile::DEFAULT_PHONE));
        $supportDigits = preg_replace('/[^0-9]/', '', $rawSupportPhone) ?: '622138882136';
        if (str_starts_with($supportDigits, '0')) {
            $supportDigits = '62' . substr($supportDigits, 1);
        } elseif (!str_starts_with($supportDigits, '62')) {
            $supportDigits = '62' . $supportDigits;
        }

        // Konsolidasi tindakan yang menunggu konfirmasi/pembayaran klien
        $pendingActions = [];
        if ($shipment->doc_review_sent_at !== null && ($shipment->doc_review_status ?? 'PENDING') !== 'APPROVED') {
            $pendingActions[] = [
                'key' => 'review',
                'tab' => 'review',
                'anchor' => '#pib-review',
                'tone' => ($shipment->doc_review_status ?? '') === 'CHANGES_REQUESTED' ? 'amber' : 'sky',
                'label' => "Review Draft {$docKind} Menunggu Persetujuan Anda",
            ];
        }
        if ($billingCode !== '' && !$isBillingPaid && empty($shipment->billing_bpn_file_path)) {
            $pendingActions[] = [
                'key' => 'billing',
                'tab' => 'documents',
                'anchor' => '#billing-bpn',
                'tone' => 'indigo',
                'label' => 'Billing MPN G3 Terbit · Upload BPN Setelah Setor',
            ];
        }
        if ($doPaymentRequests !== null && $doPaymentRequests->contains(fn ($dp) => !in_array((string) $dp->status, ['PAID', 'APPROVED', 'PROOF_UPLOADED'], true))) {
            $pendingActions[] = [
                'key' => 'do_pay',
                'tab' => 'documents',
                'anchor' => '#do-payment',
                'tone' => 'sky',
                'label' => 'Bukti Pembayaran DO Pelayaran Menunggu Unggahan',
            ];
        }
        if ($totalOutstanding > 0) {
            $pendingActions[] = [
                'key' => 'invoice',
                'tab' => 'documents',
                'anchor' => '#do-payment',
                'tone' => 'amber',
                'label' => 'Sisa Tagihan Aktif: Rp ' . number_format($totalOutstanding, 0, ',', '.'),
            ];
        }

        return [
            'is_export' => $isExport,
            'doc_kind' => $docKind,
            'bc_label' => $isExport ? 'EKSPOR BC 3.0' : 'IMPOR BC 2.0',
            'is_air_freight' => $shipment->is_air_freight,
            'clean_status' => $cleanStatus,
            'phases' => $phases,
            'channel' => $channel,
            'nomor_aju' => $officialAju,
            'nomor_daftar' => $nomorDaftar,
            'tanggal_daftar' => $tanggalDaftar,
            'nomor_sppb_npe' => $nomorSppbNpe,
            'tanggal_sppb_npe' => $tanggalSppbNpe,
            'total_kontainer' => $totalKontainer,
            'nomor_kontainer' => $nomorKontainer,
            'total_netto' => $totalNetto,
            'total_bruto' => $totalBruto,
            'total_kemasan' => $totalKemasan,
            'jenis_kemasan' => $jenisKemasan,
            'kode_valuta' => $kodeValuta,
            'total_nilai_valuta' => $totalNilaiValuta,
            'ndbm_kurs' => $ndbmKurs,
            'total_nilai_idr' => $totalNilaiIdr,
            'pelabuhan_muat' => $pelabuhanMuat,
            'pelabuhan_bongkar' => $pelabuhanBongkar,
            'nama_kapal' => $namaKapal,
            'voyage_no' => $voyageNo,
            'tps_location' => $tpsLocation,
            'eta_info' => $shipment->eta_status_info,
            'free_time_days' => $shipment->free_time_days,
            'free_time_expired_at' => $shipment->free_time_expired_at,
            'days_left_free_time' => $shipment->days_left_free_time,
            'billing_code' => $billingCode !== '' ? $billingCode : null,
            'total_billing' => $totalBilling,
            'is_billing_official' => $isBillingOfficial,
            'billing_due_date' => $billingDueDate,
            'is_billing_paid' => $isBillingPaid,
            'do_is_released' => $shipment->do_is_released,
            'do_number' => $shipment->nomor_do,
            'do_expired_at' => $shipment->do_expired_at,
            'valid_do_doc' => $validDoDoc,
            'pod_doc' => $podDoc,
            'pod_is_image' => $podIsImage,
            'has_surat_jalan' => !empty($shipment->surat_jalan_number) || $shipment->gate_out_at !== null || $shipment->pod_signed_at !== null,
            'gallery_photos' => $galleryPhotos,
            'documents_list' => $documentsList,
            'timeline_events' => $timelineEvents,
            'invoice_totals' => [
                'count' => $clientInvoices->count(),
                'invoiced' => $totalInvoiced,
                'paid' => $totalPaid,
                'outstanding' => max(0.0, $totalOutstanding),
            ],
            'company_name' => $company['name'] ?? CompanyProfile::DEFAULT_NAME,
            'company_phone' => $company['phone'] ?? CompanyProfile::DEFAULT_PHONE,
            'support_whatsapp_number' => $supportDigits,
            'pending_actions' => $pendingActions,
            'doc_type_groups' => $this->buildPortalDocumentTypeGroups(),
            'documents_count' => count($documentsList),
            'photos_count' => count($galleryPhotos),
        ];
    }

    /**
     * Unduh / Cetak PDF Resmi Kepabeanan & Operasional secara aman via Portal Token
     * (PIB, PEB, Billing MPN G3, Permohonan DO, Surat Jalan).
     */
    public function downloadPdfByToken(string $token, string $type, Request $request)
    {
        $shipment = $this->resolveActiveShipmentOrAbort($token, [
            'client',
            'shippingVendor',
            'ceisaDocument',
            'items.customsDocuments',
            'itemCustomsDocuments',
            'documents',
        ]);

        $docType = strtolower($type);
        $safeRef = trim((string) preg_replace('/[^A-Za-z0-9\-_]+/', '-', (string) ($shipment->project_no ?: $shipment->id)), '-') ?: 'DOC';

        if ($docType === 'pib') {
            if ($shipment->is_export) {
                abort(404, 'Dokumen PIB tidak tersedia untuk proyek Ekspor BC 3.0.');
            }
            if ($request->boolean('download', false)) {
                $pdf = Pdf::loadView('pdf.pib', ['shipment' => $shipment, 'isPdf' => true])->setPaper('a4', 'portrait');
                return $pdf->download("PIB-BC20-{$safeRef}.pdf");
            }
            return view('pdf.pib', ['shipment' => $shipment, 'isPdf' => true]);
        }

        if ($docType === 'peb') {
            if (!$shipment->is_export) {
                abort(404, 'Dokumen PEB tidak tersedia untuk proyek Impor BC 2.0.');
            }
            if ($request->boolean('download', false)) {
                $pdf = Pdf::loadView('pdf.peb', ['shipment' => $shipment, 'isPdf' => true])->setPaper('a4', 'portrait');
                return $pdf->download("PEB-BC30-{$safeRef}.pdf");
            }
            return view('pdf.peb', ['shipment' => $shipment, 'isPdf' => true]);
        }

        if ($docType === 'billing') {
            if ($request->boolean('download', false)) {
                $pdf = Pdf::loadView('pdf.billing_mpn', ['shipment' => $shipment, 'isPdf' => true])->setPaper('a4', 'portrait');
                return $pdf->download("BILLING-MPN-{$safeRef}.pdf");
            }
            return view('pdf.billing_mpn', ['shipment' => $shipment, 'isPdf' => true]);
        }

        if ($docType === 'do-request') {
            if ($request->boolean('download', false)) {
                $pdf = Pdf::loadView('pdf.do_request', ['shipment' => $shipment, 'isPdf' => true])->setPaper('a4', 'portrait');
                return $pdf->download("DO-REQUEST-{$safeRef}.pdf");
            }
            return view('pdf.do_request', ['shipment' => $shipment, 'isPdf' => true]);
        }

        if ($docType === 'surat-jalan') {
            $template = strtolower((string) $request->query('template', 'fcl'));
            $viewMap = [
                'fcl' => 'pdf.surat_jalan_fcl',
                'lcl' => 'pdf.surat_jalan_lcl',
                'inter_factory' => 'pdf.surat_jalan_inter_factory',
                'empty_depo' => 'pdf.surat_jalan_empty_depo',
            ];
            $viewName = $viewMap[$template] ?? 'pdf.surat_jalan_fcl';
            $docNumber = trim((string) preg_replace('/[^A-Za-z0-9\-_]+/', '-', (string) ($shipment->surat_jalan_number ?: $safeRef)), '-') ?: 'SJ';

            if ($request->boolean('download', false)) {
                $pdf = Pdf::loadView($viewName, ['shipment' => $shipment, 'template' => $template, 'isPdf' => true])->setPaper('a4', 'portrait');
                return $pdf->download("SURAT-JALAN-{$docNumber}.pdf");
            }
            return view($viewName, ['shipment' => $shipment, 'template' => $template, 'isPdf' => true]);
        }

        abort(404);
    }

    /**
     * Unduh / Lihat Invoice Klien aktif milik proyek secara aman via Portal Token.
     */
    public function downloadInvoicePdfByToken(string $token, string $invoiceId, Request $request)
    {
        $shipment = $this->resolveActiveShipmentOrAbort($token);

        $invoice = ClientInvoice::with(['client', 'lines', 'taxInvoices', 'shipment.ceisaDocument'])
            ->where('shipment_id', $shipment->id)
            ->whereNotIn('status', [ClientInvoice::STATUS_DRAFT, ClientInvoice::STATUS_VOID, 'CANCELLED'])
            ->findOrFail($invoiceId);

        $scope = strtolower(trim((string) $request->query('scope', 'all')));
        $printable = $invoice->buildPrintableBreakdown($scope);
        if ($printable['scope'] !== 'all' && empty($printable['rows'])) {
            abort(404, 'Rincian invoice untuk kategori ini tidak tersedia.');
        }
        $invoiceScope = $printable['scope'];

        if ($request->boolean('download', false)) {
            $pdf = Pdf::loadView('pdf.invoice', [
                'invoice' => $invoice,
                'isPdf' => true,
                'bundleAttachments' => [],
                'printable' => $printable,
                'invoiceScope' => $invoiceScope,
            ])->setPaper('a4', 'portrait');
            $safeInv = trim((string) preg_replace('/[^A-Za-z0-9\-_]+/', '-', (string) $invoice->invoice_no), '-') ?: 'INVOICE';
            return $pdf->download("{$printable['file_prefix']}-{$safeInv}.pdf");
        }

        return view('pdf.invoice', [
            'invoice' => $invoice,
            'isPdf' => true,
            'bundleAttachments' => [],
            'printable' => $printable,
            'invoiceScope' => $invoiceScope,
        ]);
    }

    /**
     * Unduh / Preview berkas Valid DO atau dokumen DO lainnya secara aman via Portal Token.
     */
    public function downloadDoDocumentByToken(string $token, string $docId)
    {
        $shipment = $this->resolveActiveShipmentOrAbort($token);

        $doDoc = DoDocument::where('shipment_id', $shipment->id)->findOrFail($docId);
        $rawName = (string) ($doDoc->original_filename ?: basename((string) $doDoc->file_path) ?: 'valid-do.pdf');

        return $this->streamStoredFile((string) $doDoc->file_path, $rawName);
    }

    /**
     * Preview / Unduh berkas POD Surat Jalan secara aman via Portal Token.
     */
    public function showPodFileByToken(string $token)
    {
        $shipment = $this->resolveActiveShipmentOrAbort($token);

        $podDoc = $shipment->documents()
            ->where('jenis_dokumen', 'POD_SURAT_JALAN')
            ->latest()
            ->firstOrFail();

        $rawName = (string) ($podDoc->nama_file ?: basename((string) $podDoc->file_path) ?: 'pod-surat-jalan.pdf');

        return $this->streamStoredFile((string) $podDoc->file_path, $rawName);
    }

    /**
     * Tampilkan foto dokumentasi lapangan (Behandle / Stuffing / Segel) secara aman via Portal Token.
     */
    public function showInspectionPhotoByToken(string $token, string $photoId)
    {
        $shipment = $this->resolveActiveShipmentOrAbort($token);

        $photo = InspectionPhoto::where('shipment_id', $shipment->id)->findOrFail($photoId);
        $rawName = (string) ($photo->file_name ?: basename((string) $photo->file_path) ?: 'foto-lapangan.jpg');

        return $this->streamStoredFile((string) $photo->file_path, $rawName);
    }

    /**
     * Klien Mengunggah Berkas Tambahan Mandiri via Token
     */
    public function uploadDocumentByToken(string $token, Request $request)
    {
        $shipment = $this->findShipmentByToken($token);
        if (!$shipment) {
            abort(404);
        }

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return back()->with('error', 'Tautan pelacakan telah kedaluwarsa. Tidak dapat mengunggah berkas baru.');
        }

        if ($shipment->closed_at !== null) {
            return back()->with('error', 'Proyek sudah ditutup dan tidak dapat menerima unggahan dokumen baru.');
        }

        $request->validate([
            'document_type' => 'required|string|max:60',
            'custom_doc_name' => 'nullable|string|max:150',
            'document_file' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,xlsx,xls|max:15360',
            'bpn_number' => 'nullable|string|max:80',
        ]);

        $file = $request->file('document_file');
        $rawDocType = strtoupper(trim((string) $request->document_type));
        $dokumenMap = CeisaReference::dokumenNameMap();
        $legacySlots = [
            'BUKTI_BAYAR_BILLING', 'INVOICE', 'PACKING_LIST', 'BL_AWB', 'COO_FORME',
            'SC_PO', 'INSURANCE', 'PERIJINAN_LARTAS', 'DO_ORIGINAL', 'BOOKING_RECEIPT', 'ETC',
        ];
        $existingShipmentSlots = $shipment->documents()->pluck('jenis_dokumen')
            ->map(fn ($s) => strtoupper(trim((string) $s)))
            ->filter()
            ->all();

        $isCeisaCode = array_key_exists($rawDocType, $dokumenMap);
        $isKnownSlot = in_array($rawDocType, $legacySlots, true) || in_array($rawDocType, $existingShipmentSlots, true);
        if (!$isCeisaCode && !$isKnownSlot) {
            return back()->withErrors([
                'document_type' => 'Jenis dokumen tidak valid atau tidak terdaftar pada referensi CEISA 4.0.',
            ]);
        }

        if ($rawDocType === 'BUKTI_BAYAR_BILLING') {
            if ($shipment->ceisaDocument?->status_billing === 'PAID' || $shipment->billing_paid_at !== null) {
                return back()->with('error', 'Billing pabean untuk proyek ini sudah tercatat lunas/terverifikasi.');
            }
            if (empty($shipment->ceisaDocument?->kode_billing) && !in_array((string) $shipment->status_tahap, ['CEISA_SUBMITTED', 'BILLING_ISSUED'], true)) {
                return back()->with('error', 'Kode Billing CEISA belum diterbitkan sehingga BPN belum dapat diunggah.');
            }
        }

        if ($isCeisaCode) {
            $targetSlot = match ($rawDocType) {
                '315', '331' => 'SC_PO',
                '640' => $shipment->documents()->where('jenis_dokumen', 'DO_ORIGINAL')->exists() ? 'DO_ORIGINAL' : 'DO',
                default => CustomsDocumentClassifierService::mapKodeToShipmentSlot($rawDocType),
            };
            $customName = trim((string) $request->input('custom_doc_name', ''));
            $ceisaLabel = ($rawDocType === '999' && $customName !== '') ? $customName : (string) $dokumenMap[$rawDocType];
            $note = "[{$rawDocType} - {$ceisaLabel}] Diunggah mandiri oleh Klien via Portal Pelacakan Proyek.";
        } else {
            $targetSlot = $rawDocType;
            $note = 'Diunggah mandiri oleh Klien via Portal Pelacakan Proyek.';
        }

        $replaceSlot = !in_array($targetSlot, ['ETC', 'PERIJINAN_LARTAS'], true);
        $doc = $this->workflowService->uploadDocument(
            $shipment,
            $targetSlot,
            $file,
            $note,
            $replaceSlot
        );

        if ($rawDocType === 'BUKTI_BAYAR_BILLING') {
            $this->finalizeCustomerBpnUpload($shipment, $doc->file_path, $request->input('bpn_number'));
        } else {
            try {
                app(\App\Services\Shipment\WorkflowStepKpiService::class)->incrementRevision(
                    $shipment,
                    \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                    'DRAFTER_11_MONITOR_DOCS',
                    "Customer unggah dokumen [{$rawDocType} -> {$targetSlot}] via Portal."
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
        $shipment = $this->findShipmentByToken($token, ['ceisaDocument', 'client']);
        if (!$shipment) {
            abort(404);
        }

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return back()->with('error', 'Tautan pelacakan telah kedaluwarsa. Tidak dapat mengunggah BPN.');
        }

        $validated = $request->validate([
            'bpn_file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:15360',
            'bpn_number' => 'nullable|string|max:80',
            'paid_at' => 'nullable|date',
        ]);

        if ($shipment->closed_at !== null) {
            return back()->with('error', 'Proyek sudah ditutup dan tidak dapat mengunggah BPN baru.');
        }
        if ($shipment->ceisaDocument?->status_billing === 'PAID' || $shipment->billing_paid_at !== null) {
            return back()->with('error', 'Billing pabean untuk proyek ini sudah tercatat lunas/terverifikasi.');
        }
        if (empty($shipment->ceisaDocument?->kode_billing) && !in_array((string) $shipment->status_tahap, ['CEISA_SUBMITTED', 'BILLING_ISSUED'], true)) {
            return back()->with('error', 'Kode Billing CEISA belum diterbitkan sehingga BPN belum dapat diunggah.');
        }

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

        return back()->with('success', 'BPN Billing Pabean berhasil diunggah ke sistem & menunggu verifikasi Tim Dokumen/Finance.');
    }

    protected function finalizeCustomerBpnUpload(Shipment $shipment, ?string $bpnFilePath, ?string $bpnNumber = null, ?string $paidAt = null): void
    {
        $oldStatus = $shipment->status_tahap;
        $paidTimestamp = $paidAt ? \Carbon\Carbon::parse($paidAt) : now();
        $updates = [
            'billing_payment_by' => 'CUSTOMER',
            'billing_paid_at' => $paidTimestamp,
            'billing_bpn_file_path' => $bpnFilePath,
        ];
        if (!empty($bpnNumber)) {
            $updates['billing_bpn_number'] = trim($bpnNumber);
        }
        if (in_array((string) $shipment->status_tahap, ['CEISA_SUBMITTED', 'BILLING_ISSUED'], true)) {
            $updates['status_tahap'] = 'BPN_PENDING_VERIFICATION';
        }
        $shipment->update($updates);

        if ($shipment->ceisaDocument) {
            $ceisaUpdates = ['status_billing' => 'PENDING_VERIFICATION'];
            $shipment->ceisaDocument->update($ceisaUpdates);
        }

        \App\Models\ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'BILLING_BPN_CUSTOMER_UPLOADED',
            'from_status' => $oldStatus,
            'to_status' => $shipment->fresh()->status_tahap ?? 'BPN_PENDING_VERIFICATION',
            'actor_id' => null,
            'note' => 'Customer mengunggah BPN Pembayaran Billing Pabean via Portal (menunggu verifikasi internal)' . (!empty($bpnNumber) ? " (NTPN/BPN: {$bpnNumber})" : '') . '.',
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
        $shipment = $this->findShipmentByToken($token, ['client', 'ceisaDocument']);
        if (!$shipment) {
            abort(404);
        }

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return back()->with('error', 'Tautan pelacakan telah kedaluwarsa.');
        }

        if ($shipment->closed_at !== null || in_array((string) $shipment->status_tahap, ['SPPB_APPROVED', 'SPPB_RELEASED', 'TRAFFIC_SPPB', 'GATE_OUT', 'DELIVERED_POD', 'INVOICED_P19', 'COMPLETED', 'CLOSED'], true)) {
            return back()->with('error', 'Draft dokumen pada tahap ini sudah difinalisasi.');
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

        if ($shipment->closed_at !== null || in_array((string) $shipment->status_tahap, ['SPPB_APPROVED', 'SPPB_RELEASED', 'TRAFFIC_SPPB', 'GATE_OUT', 'DELIVERED_POD', 'INVOICED_P19', 'COMPLETED', 'CLOSED'], true)) {
            return back()->with('error', 'Draft dokumen pada tahap ini sudah difinalisasi dan tidak dapat diubah status review-nya.');
        }

        $scopedItemId = null;
        if (!empty($validated['shipment_item_id'])) {
            $scopedItemId = \App\Models\ShipmentItem::where('shipment_id', $shipment->id)
                ->where('id', $validated['shipment_item_id'])
                ->value('id');
            if (!$scopedItemId) {
                return back()->with('error', 'Item barang tidak termasuk dalam proyek ini.');
            }
        }

        $isExport = $shipment->is_export;
        $authorName = trim((string) ($validated['author_name'] ?? ''))
            ?: ($shipment->client?->pic_name ?: ($shipment->client?->nama_perusahaan ?? 'Customer'));

        \App\Models\DocumentReviewComment::create([
            'shipment_id' => $shipment->id,
            'ceisa_document_id' => $shipment->ceisa_document_id,
            'document_kind' => $isExport ? 'PEB' : 'PIB',
            'revision_no' => (int) ($shipment->doc_review_revision ?? 1),
            'section_key' => $validated['section_key'],
            'side' => $validated['side'],
            'shipment_item_id' => $scopedItemId,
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
        $shipment = $this->findShipmentByToken($token, ['client']);
        if (!$shipment) {
            abort(404);
        }

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return back()->with('error', 'Tautan pelacakan telah kedaluwarsa.');
        }

        if ($shipment->closed_at !== null || in_array((string) $shipment->status_tahap, ['SPPB_APPROVED', 'SPPB_RELEASED', 'TRAFFIC_SPPB', 'GATE_OUT', 'DELIVERED_POD', 'INVOICED_P19', 'COMPLETED', 'CLOSED'], true)) {
            return back()->with('error', 'Draft dokumen pada tahap ini sudah difinalisasi.');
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
        $shipment = $this->findShipmentByToken($token, ['client']);
        if (!$shipment) {
            abort(404);
        }

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => 'Tautan kedaluwarsa.'], 410)
                : back()->with('error', 'Tautan pelacakan telah kedaluwarsa.');
        }

        if ($shipment->closed_at !== null || in_array((string) $shipment->status_tahap, ['SPPB_APPROVED', 'SPPB_RELEASED', 'TRAFFIC_SPPB', 'GATE_OUT', 'DELIVERED_POD', 'INVOICED_P19', 'COMPLETED', 'CLOSED'], true)) {
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => 'Dokumen proyek sudah difinalisasi atau ditutup.'], 422)
                : back()->with('error', 'Dokumen proyek sudah difinalisasi atau ditutup sehingga checklist review terkunci.');
        }

        $validated = $request->validate([
            'item_key' => ['required', 'string', 'max:80', 'regex:/^[a-zA-Z0-9_\-\.]+$/'],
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
        $shipment = $this->resolveActiveShipmentOrAbort($token);

        $source = (string) $request->query('source', 'shipment');
        if ($source === 'item') {
            $doc = \App\Models\ShipmentItemDocument::where('shipment_id', $shipment->id)->findOrFail($docId);
            $rawName = (string) ($doc->file_name ?? basename($doc->file_path) ?: 'lampiran.pdf');
        } else {
            $doc = $shipment->documents()->findOrFail($docId);
            $rawName = (string) ($doc->nama_file ?? basename($doc->file_path) ?: 'dokumen.pdf');
        }

        return $this->streamStoredFile((string) $doc->file_path, $rawName);
    }

    /**
     * Customer mengunggah bukti transfer pembayaran DO langsung (Opsi 2).
     */
    public function uploadDoPaymentProof(string $token, string $reqId, Request $request)
    {
        $shipment = $this->findShipmentByToken($token);
        if (!$shipment) {
            abort(404);
        }

        if ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast()) {
            return back()->with('error', 'Tautan pelacakan telah kedaluwarsa.');
        }

        if ($shipment->closed_at !== null || in_array((string) $shipment->status_tahap, ['SPPB_APPROVED', 'SPPB_RELEASED', 'TRAFFIC_SPPB', 'GATE_OUT', 'DELIVERED_POD', 'INVOICED_P19', 'COMPLETED', 'CLOSED'], true)) {
            return back()->with('error', 'Draft dokumen pada tahap ini sudah difinalisasi.');
        }

        $request->validate([
            'proof_file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'notes' => 'nullable|string|max:500',
        ]);

        $paymentReq = \App\Models\DoPaymentRequest::where('shipment_id', $shipment->id)->findOrFail($reqId);
        if (($paymentReq->payment_option ?? 'CLIENT_PAY') !== 'CLIENT_PAY' || in_array((string) $paymentReq->status, ['PAID', 'APPROVED', 'REJECTED', 'CANCELLED'], true)) {
            return back()->with('error', "Pengajuan pembayaran DO {$paymentReq->request_no} tidak dapat menerima bukti bayar pada status saat ini.");
        }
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
            if ($this->tableExists('erp_notifications')) {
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
            $request->user()?->hasAnyPermission(['document.create', 'document.edit'])
            || Gate::any(['document.create', 'document.edit']),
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
