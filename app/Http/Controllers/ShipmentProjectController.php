<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentItem;
use App\Models\ShippingVendor;
use App\Services\Shipment\ShipmentWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ShipmentProjectController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:document.view|do.view', only: ['show', 'downloadDocument', 'previewDocument', 'previewItemDocument']),
            new Middleware('permission:document.view', only: ['index', 'systemSources', 'loadModal', 'loadShowModal', 'discrepancies']),
            new Middleware('permission:document.create|document.edit|document.verify', only: ['verifyPackingList']),
            new Middleware('permission:document.delete|document.create|document.edit', only: ['destroy']),
            new Middleware('permission:document.verify', only: ['verifyDocument', 'verifyAllDocuments', 'verifyItemDocument']),
            new Middleware('permission:document.verify|document.edit', only: ['resolveDiscrepancy']),
            new Middleware('permission:document.submit|ceisa.submit', only: ['generateAndSubmitCeisa']),
            new Middleware('permission:workflow.rollback_stage', only: ['rollbackStage']),
            new Middleware('permission:document.create|document.edit|crm.manage', only: ['quickCreateClient']),
            new Middleware('permission:document.create|document.edit', except: ['index', 'show', 'destroy', 'downloadDocument', 'previewDocument', 'previewItemDocument', 'systemSources', 'loadModal', 'loadShowModal', 'verifyPackingList', 'discrepancies', 'verifyDocument', 'verifyAllDocuments', 'verifyItemDocument', 'resolveDiscrepancy', 'generateAndSubmitCeisa', 'rollbackStage', 'quickCreateClient']),
        ];
    }
    protected ShipmentWorkflowService $workflowService;

    public function __construct(ShipmentWorkflowService $workflowService)
    {
        $this->workflowService = $workflowService;
    }

    /**
     * Hapus proyek berstatus DRAFT beserta seluruh aset file dokumen dan draft BC terkait.
     */
    public function destroy(Request $request, string $id)
    {
        $user = auth()->user();
        if (!$user || (!$user->isSuperAdmin() && !$user->hasAnyPermission(['document.create', 'document.edit', 'document.delete']))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus draft dokumen.');
        }

        $shipment = Shipment::findOrFail($id);

        try {
            $result = $this->workflowService->deleteDraftProjectAndAssets($shipment, true);
        } catch (\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
            }
            return redirect()->back()->with('error', $e->getMessage());
        }

        $msg = "Draft proyek {$result['project_no']} dan {$result['deleted_files']} berkas aset dokumen berhasil dihapus permanen.";
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => $msg, 'data' => $result]);
        }

        return redirect()->route('core.document.index')->with('success', $msg);
    }

    /**
     * Tampilan gabungan seluruh Proyek Pengapalan + Dokumen BC 2.0 (PIB Impor) + Dokumen BC 3.0 (PEB Ekspor)
     * Hak Akses: document.view
     */
    public function index(Request $request)
    {
        Gate::authorize('document.view');

        $shipmentsList = Shipment::with(['client', 'shippingVendor', 'documents', 'ceisaDocument', 'items.customsDocuments'])
            ->latest()
            ->get();

        $user = auth()->user();
        $canSeeAllCeisaDocs = $user && (
            $user->isSuperAdmin()
            || $user->hasRole(['R-ADM', 'R-OWN', 'R-MGR', 'R-DOC', 'R-DOC-SPV', 'R-DO', 'R-TRF', 'R-SYS'])
            || $user->hasAnyPermission(['document.view', 'document.edit', 'document.edit_after_ceisa', 'workflow.rollback_stage'])
        );

        $linkedCeisaIds = Shipment::withoutGlobalScopes()
            ->whereNotNull('ceisa_document_id')
            ->pluck('ceisa_document_id')
            ->all();

        $standaloneCeisaDocs = $canSeeAllCeisaDocs
            ? \App\Models\CeisaDocument::whereIn('jenis_dokumen', ['20', '30'])
                ->whereNotIn('id', $linkedCeisaIds)
                ->latest()
                ->get()
            : collect();

        $allEntries = collect();
        foreach ($shipmentsList as $shp) {
            $allEntries->push($this->buildUnifiedDocumentEntry($shp, $shp->ceisaDocument));
        }
        foreach ($standaloneCeisaDocs as $ceisaDoc) {
            $allEntries->push($this->buildUnifiedDocumentEntry(null, $ceisaDoc));
        }

        $allEntries = $allEntries->sortByDesc('sort_timestamp')->values();

        // Statistik KPI Gabungan (Proyek + BC 2.0 Impor + BC 3.0 Ekspor)
        $totalCount = $allEntries->count();
        $bc20Total = $allEntries->where('flow', 'IMPORT')->count();
        $bc30Total = $allEntries->where('flow', 'EXPORT')->count();
        $draftCount = $allEntries->filter(function ($e) {
            if ($e->ceisa) {
                return $e->ceisa_status === 'DRAFT';
            }
            return in_array($e->shipment_status, ['DOC_COLLECTING', 'DOC_READY', 'HS_DETECTED', 'DRAFT_REVIEW'], true);
        })->count();
        $billingProsesCount = $allEntries->filter(function ($e) {
            return in_array($e->ceisa_status, ['SUBMITTED', 'PROSES', 'BILLING'], true)
                || in_array($e->shipment_status, ['CEISA_SUBMITTED', 'BILLING_ISSUED', 'DO_PROCESSING'], true);
        })->count();
        $sppbCount = $allEntries->filter(function ($e) {
            return $e->flow === 'IMPORT' && (
                $e->ceisa_status === 'SPPB'
                || in_array($e->shipment_status, ['TRAFFIC_SPPB', 'SPPB_RELEASED', 'TRAFFIC_GATE_OUT', 'DELIVERED_POD', 'COMPLETED'], true)
            );
        })->count();
        $npeCount = $allEntries->filter(function ($e) {
            return $e->flow === 'EXPORT' && (
                $e->ceisa_status === 'NPE'
                || in_array($e->shipment_status, ['TRAFFIC_SPPB', 'COMPLETED'], true)
            );
        })->count();

        // Filter search, type (IMPORT=BC20 / EXPORT=BC30), status (CEISA atau Siklus)
        $filtered = $allEntries;

        if ($request->filled('search')) {
            $needle = mb_strtolower(trim((string) $request->search));
            $filtered = $filtered->filter(fn ($e) => str_contains($e->search_haystack, $needle))->values();
        }

        if ($request->filled('type')) {
            $type = strtoupper((string) $request->type);
            if (in_array($type, ['IMPORT', 'EXPORT'], true)) {
                $filtered = $filtered->where('flow', $type)->values();
            }
        }

        if ($request->filled('status')) {
            $statusFilter = strtoupper((string) $request->status);
            $filtered = $filtered->filter(function ($e) use ($statusFilter) {
                return $e->ceisa_status === $statusFilter || $e->shipment_status === $statusFilter;
            })->values();
        }

        // Hitung statistik Lartas pada scope aktif
        $lartasShipmentsCount = 0;
        $lartasProductsCount = 0;
        $nonLartasShipmentsCount = 0;

        foreach ($filtered as $entry) {
            $info = $entry->lartas_info;
            if (!empty($info['has_lartas'])) {
                $lartasShipmentsCount++;
                $lartasProductsCount += (int) ($info['lartas_count'] ?? 0);
            } else {
                $nonLartasShipmentsCount++;
            }
        }

        // Filter berdasarkan status Lartas
        if ($request->filled('lartas')) {
            $filterLartas = $request->lartas;
            if ($filterLartas === 'yes' || $filterLartas === '1') {
                $filtered = $filtered->filter(fn ($e) => !empty($e->lartas_info['has_lartas']))->values();
            } elseif ($filterLartas === 'no' || $filterLartas === '0') {
                $filtered = $filtered->filter(fn ($e) => empty($e->lartas_info['has_lartas']))->values();
            }
        }

        // Manual pagination
        $page = \Illuminate\Pagination\Paginator::resolveCurrentPage() ?: 1;
        $perPage = 10;
        $currentPageItems = $filtered->slice(($page - 1) * $perPage, $perPage)->values();
        $shipments = new \Illuminate\Pagination\LengthAwarePaginator(
            $currentPageItems,
            $filtered->count(),
            $perPage,
            $page,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(), 'query' => $request->query()]
        );

        $clients = Client::orderBy('name')->get();
        $vendors = ShippingVendor::where('is_active', true)->orderBy('name')->get();

        // Statistik Proyek & Dokumen Gabungan (BC 2.0 + BC 3.0)
        $stats = [
            'total' => $totalCount,
            'bc20_total' => $bc20Total,
            'bc30_total' => $bc30Total,
            'draft' => $draftCount,
            'collecting' => Shipment::where('status_tahap', 'DOC_COLLECTING')->count(),
            'ready' => Shipment::whereIn('status_tahap', ['DOC_READY', 'HS_DETECTED', 'DRAFT_REVIEW'])->count(),
            'billing' => $billingProsesCount,
            'sppb' => $sppbCount,
            'npe' => $npeCount,
            'released' => $sppbCount + $npeCount,
            'lartas_shipments' => $lartasShipmentsCount,
            'lartas_products' => $lartasProductsCount,
            'non_lartas_shipments' => $nonLartasShipmentsCount,
        ];

        $systemSources = app(\App\Services\Shipment\EnterpriseCoreService::class)->getSystemPullSources();

        return view('core.document_index', compact('shipments', 'clients', 'vendors', 'stats', 'systemSources'));
    }

    /**
     * Normalisasi baris gabungan Shipment + CeisaDocument (BC 2.0 / BC 3.0) untuk tampilan terpadu /core/document.
     */
    protected function buildUnifiedDocumentEntry(?Shipment $shp, ?\App\Models\CeisaDocument $ceisa): object
    {
        $ceisa = $ceisa ?? $shp?->ceisaDocument;
        $flow = $shp ? $shp->type : (($ceisa?->jenis_dokumen === '30') ? 'EXPORT' : 'IMPORT');
        $docCode = $flow === 'EXPORT' ? '30' : '20';

        $lartasInfo = $shp
            ? $shp->lartas_info
            : ($ceisa ? $ceisa->lartas_info : [
                'has_lartas' => false,
                'total_products' => 0,
                'lartas_count' => 0,
                'primary_lartas' => null,
            ]);

        $ceisaStatus = strtoupper((string) ($ceisa?->status ?? ''));
        $shipmentStatus = strtoupper((string) ($shp ? ($shp->status ?? $shp->status_tahap) : ''));

        $kodeValuta = $ceisa?->kode_valuta ?? $shp?->kode_valuta ?? $shp?->currency ?? 'USD';
        $totalNilai = (float) ($ceisa?->total_nilai ?? $shp?->total_cif ?? $shp?->total_nilai_valuta ?? 0);
        $kurs = (float) ($ceisa?->ndbm_kurs ?? $shp?->ndbm_kurs ?? 16000);
        $totalNilaiIdr = (float) ($ceisa?->total_nilai_idr ?? $shp?->total_nilai_idr ?? ($totalNilai * $kurs));

        $localName = $shp?->client?->name ?? ($ceisa?->nama_perusahaan_lokal ?: '-');
        $localNpwp = $shp?->client?->npwp ?? ($ceisa?->npwp_perusahaan_lokal ?: '-');
        $partnerName = $ceisa?->nama_mitra_luar_negeri ?: null;
        $partnerCountry = $ceisa?->negara_mitra_luar_negeri ?: null;
        $kodeKantor = $ceisa?->kode_kantor ?: null;
        $namaKantor = $ceisa?->nama_kantor ?: null;

        $haystack = mb_strtolower(implode(' ', array_filter([
            $shp?->project_no,
            $shp?->shipment_number,
            $shp?->nomor_bl_awb,
            $shp?->nama_kapal,
            $shp?->nomor_kontainer,
            $localName,
            $localNpwp,
            $partnerName,
            $partnerCountry,
            $ceisa?->nomor_aju,
            $ceisa?->nomor_daftar,
            $kodeKantor,
            $namaKantor,
            $shp?->billing_code,
            $ceisa?->kode_billing,
            $ceisa?->nomor_sppb_npe,
        ])));

        $isDraftDeletable = $shp
            ? $shp->isDraftDeletable()
            : ($ceisa ? $ceisa->isDraftDeletable() : false);

        return (object) [
            'row_type' => $shp ? 'shipment' : 'ceisa',
            'shipment' => $shp,
            'ceisa' => $ceisa,
            'flow' => $flow,
            'doc_code' => $docCode,
            'sort_timestamp' => ($shp?->created_at ?? $ceisa?->created_at)?->timestamp ?? 0,
            'created_at' => $shp?->created_at ?? $ceisa?->created_at,
            'search_haystack' => $haystack,
            'lartas_info' => $lartasInfo,
            'ceisa_status' => $ceisaStatus,
            'shipment_status' => $shipmentStatus,
            'kode_kantor' => $kodeKantor,
            'nama_kantor' => $namaKantor,
            'local_name' => $localName,
            'local_npwp' => $localNpwp,
            'partner_name' => $partnerName,
            'partner_country' => $partnerCountry,
            'valuation_label' => $flow === 'EXPORT' ? 'FOB' : 'CIF',
            'kode_valuta' => $kodeValuta,
            'total_nilai' => $totalNilai,
            'total_nilai_idr' => $totalNilaiIdr,
            'is_draft_deletable' => $isDraftDeletable,
        ];
    }

    /**
     * AJAX: Pindai & Ekstrak Data dari Berkas Dokumen yang Diunggah (Smart Document Parser)
     * Hak Akses: document.create
     */
    public function parseDocuments(Request $request)
    {
        Gate::authorize('document.create');

        $docRule = 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xlsx,xls,csv,txt,zip|max:20480';
        $request->validate([
            'bl_file' => $docRule,
            'invoice_file' => $docRule,
            'packing_list_file' => $docRule,
            'coo_file' => $docRule,
            'sc_po_file' => $docRule,
            'insurance_file' => $docRule,
            'booking_file' => $docRule,
            'lartas_file' => $docRule,
            'etc_file' => $docRule,
            'bundle_files' => 'nullable|array|max:30',
            'bundle_files.*' => $docRule,
            'documents' => 'nullable|array|max:30',
            'documents.*' => $docRule,
        ]);

        $files = [];
        foreach (['bl_file', 'invoice_file', 'packing_list_file', 'coo_file', 'sc_po_file', 'insurance_file', 'booking_file', 'lartas_file', 'etc_file'] as $singleKey) {
            if ($request->hasFile($singleKey)) {
                $files[$singleKey] = $request->file($singleKey);
            }
        }
        foreach (['bundle_files', 'documents'] as $multiKey) {
            if ($request->hasFile($multiKey)) {
                $files[$multiKey] = $request->file($multiKey);
            }
        }

        if (empty($files)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ada berkas dokumen yang diunggah untuk dipindai.',
            ], 422);
        }

        $clientId = $request->input('client_id');
        $aiModel = $request->input('ai_model') ?? $request->input('model');
        $rawUseAi = $request->input('use_ai', false);
        $useAi = is_string($rawUseAi) && in_array(strtolower(trim($rawUseAi)), ['auto', 'if_available'], true)
            ? 'auto'
            : filter_var($rawUseAi, FILTER_VALIDATE_BOOLEAN);
        $preferredType = strtoupper(trim((string) $request->input('type', '')));

        if (!in_array($preferredType, ['IMPORT', 'EXPORT'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tipe kepabeanan (Impor atau Ekspor) wajib dipilih salah satu sebelum memindai dokumen.',
            ], 422);
        }

        try {
            $extracted = $this->workflowService->parseDocumentsForPreview($files, $clientId, $aiModel, $useAi, $preferredType);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'data' => $extracted,
        ]);
    }

    /**
     * Form & Pembuatan Project Baru (P01) oleh Tim Dokumen
     * Mendukung Bundle Upload (100% Tanpa AI maupun AI opsional) + Auto-Fill Form BC 2.0/3.0 / Post CEISA.
     * Hak Akses: document.create
     */
    public function store(Request $request)
    {
        Gate::authorize('document.create');

        $hasFiles = $request->hasFile('bundle_files')
            || $request->hasFile('bl_file')
            || $request->hasFile('invoice_file')
            || $request->hasFile('packing_list_file')
            || $request->hasFile('coo_file')
            || $request->hasFile('sc_po_file')
            || $request->hasFile('insurance_file')
            || $request->hasFile('booking_file')
            || $request->hasFile('lartas_file')
            || $request->hasFile('etc_file')
            || $request->hasFile('documents');

        if (!$request->filled('client_id') && $request->filled('client_id_manual')) {
            $request->merge(['client_id' => $request->input('client_id_manual')]);
        }
        if (!$request->filled('type') && $request->filled('type_manual')) {
            $request->merge(['type' => $request->input('type_manual')]);
        }

        $validated = $request->validate([
            'client_id' => $hasFiles ? 'nullable|uuid|exists:clients,id' : 'required|uuid|exists:clients,id',
            'shipping_vendor_id' => 'nullable|uuid|exists:shipping_vendors,id',
            'type' => 'required|in:IMPORT,EXPORT',
            'bl_number' => $hasFiles ? 'nullable|string|max:100' : 'required|string|max:100',
            'tgl_bl' => 'nullable|date',
            'etd_date' => 'nullable|date',
            'vessel_name' => 'nullable|string|max:150',
            'voyage_number' => 'nullable|string|max:50',
            'port_of_loading' => 'nullable|string|max:100',
            'port_of_discharge' => 'nullable|string|max:100',
            'eta' => 'nullable|date',
            'free_time_days' => 'nullable|integer|min:0|max:60',
            'total_kontainer' => 'nullable|integer|min:0',
            'nomor_kontainer' => 'nullable|string|max:100',
            'total_kemasan' => 'nullable|integer|min:0',
            'jenis_kemasan' => 'nullable|string|max:50',
            'total_bruto' => 'nullable|numeric|min:0',
            'total_netto' => 'nullable|numeric|min:0',
            'total_cif' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|size:3',
            'ndbm_kurs' => 'nullable|numeric|min:0',
            'commodity_summary' => 'nullable|string|max:255',
            'catatan' => 'nullable|string|max:500',
            'use_ai' => 'nullable',
            'ai_model' => 'nullable|string|max:100',
            'after_action' => 'nullable|in:project,fill_bc_form,post_ceisa',
            'bundle_classifications' => 'nullable|array',
            'bl_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            'invoice_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            'packing_list_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            'coo_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            'sc_po_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            'insurance_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            'booking_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            'lartas_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            'etc_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            'bundle_files.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,zip,xlsx,xls,csv,txt|max:51200',
            'documents.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
        ]);

        try {
            if ($hasFiles) {
                $files = [];
                foreach (['bl_file', 'invoice_file', 'packing_list_file', 'coo_file', 'sc_po_file', 'insurance_file', 'booking_file', 'lartas_file', 'etc_file', 'bundle_files', 'documents'] as $fk) {
                    if ($request->hasFile($fk)) {
                        $files[$fk] = $request->file($fk);
                    }
                }

                $shipment = $this->workflowService->createProjectFromUploadedDocuments($files, $validated, auth()->id());
                $rawAiOpt = strtolower(trim((string) ($validated['use_ai'] ?? '0')));
                $modeLabel = in_array($rawAiOpt, ['auto', 'if_available'], true)
                    ? (($shipment->ai_confidence_score ?? 0) > 0 && app(\App\Services\Ai\OpenAiCustomsService::class)->isAvailable()
                        ? 'AI Otomatis + Rule Engine'
                        : 'Rule Engine Offline (AI fallback aman)')
                    : (filter_var($validated['use_ai'] ?? false, FILTER_VALIDATE_BOOLEAN)
                        ? 'AI + Rule Engine'
                        : 'Rule Engine Offline (Tanpa AI)');
                $msg = "Proyek {$shipment->project_no} & antrian DO otomatis dibuat dari bundle dokumen ({$modeLabel}).";
            } else {
                $shipment = $this->workflowService->createProject($validated, auth()->id());
                $msg = "Proyek {$shipment->project_no} & antrian DO berhasil dibuat. Slot checklist dokumen wajib telah diinisialisasi.";
            }
        } catch (\InvalidArgumentException|\DomainException|\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'success' => false, 'message' => $e->getMessage()], 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        }

        $afterAction = $validated['after_action'] ?? 'project';
        $isBulkOrFileUpload = $request->hasFile('bundle_files')
            || $request->hasFile('documents')
            || collect(['bl_file', 'invoice_file', 'packing_list_file', 'coo_file', 'sc_po_file', 'insurance_file', 'booking_file', 'lartas_file', 'etc_file'])
                ->contains(fn($fk) => $request->hasFile($fk));

        $skMissingDraftNote = ($hasFiles && $shipment->client && !$shipment->client->hasValidSuratKuasa(30))
            ? ' Catatan Draft: ' . $shipment->client->suratKuasaFailureReason(30)
            : '';

        if (in_array($afterAction, ['fill_bc_form', 'post_ceisa'], true)) {
            $hsCodeService = app(\App\Services\Ceisa\CeisaHsCodeService::class);
            $shipment->load(['documents', 'items', 'client', 'vendor']);
            if ($shipment->items->isEmpty()) {
                $this->workflowService->detectHsCodeFromPackingList($shipment);
                $shipment->refresh()->load(['documents', 'items', 'client', 'vendor']);
            }
            $ceisaDoc = $hsCodeService->generatePibOrPebFromPackingList($shipment);
            $canEditBc = auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.edit', 'document.edit_after_ceisa']);
            $routeName = ($ceisaDoc->jenis_dokumen === '30')
                ? ($canEditBc ? 'bc30.edit' : 'bc30.show')
                : ($canEditBc ? 'bc20.edit' : 'bc20.show');

            // Semua proses unggah dokumen massal (bulk upload) wajib tersimpan sebagai DRAFT untuk ditinjau terlebih dahulu
            if ($isBulkOrFileUpload) {
                $flashType = ($afterAction === 'post_ceisa' || $skMissingDraftNote !== '') ? 'warning' : 'success';
                return redirect()->route($routeName, $ceisaDoc->id)
                    ->with($flashType, "{$msg} Seluruh proses unggah dokumen massal otomatis disimpan sebagai DRAFT Form BC {$ceisaDoc->jenis_dokumen} ({$ceisaDoc->nomor_aju}) agar dapat ditinjau & diedit sebelum dikirim ke CEISA.{$skMissingDraftNote}");
            }

            if ($afterAction === 'post_ceisa') {
                if ((bool) config('ceisa.api.read_only', true)) {
                    return redirect()->route($routeName, $ceisaDoc->id)
                        ->with('warning', "{$msg} Form BC {$ceisaDoc->jenis_dokumen} ({$ceisaDoc->nomor_aju}) sudah terisi otomatis, tetapi pengiriman ke CEISA ditahan karena Mode Read-Only (Tarik Data Saja) sedang aktif.");
                }

                if (Gate::allows('document.submit')) {
                    try {
                        $submittedDoc = $this->workflowService->submitCeisaAndAdvanceToDo($shipment);
                        return redirect()->route($routeName, $submittedDoc->id)
                            ->with('success', "{$msg} Form BC {$submittedDoc->jenis_dokumen} ({$submittedDoc->nomor_aju}) terisi otomatis & berhasil diposting ke CEISA API.");
                    } catch (\Throwable $e) {
                        return redirect()->route($routeName, $ceisaDoc->id)
                            ->with('warning', "{$msg} Form BC {$ceisaDoc->jenis_dokumen} ({$ceisaDoc->nomor_aju}) sudah terisi otomatis, namun posting CEISA gagal: " . $e->getMessage());
                    }
                }
            }

            return redirect()->route($routeName, $ceisaDoc->id)
                ->with('success', "{$msg} Form BC {$ceisaDoc->jenis_dokumen} ({$ceisaDoc->nomor_aju}) telah terisi otomatis & siap ditinjau.");
        }

        return redirect()->route('core.document.show', $shipment->id)
            ->with(
                $skMissingDraftNote !== '' ? 'warning' : 'success',
                $isBulkOrFileUpload ? "{$msg} Proyek & aset dokumen tersimpan sebagai DRAFT untuk ditinjau.{$skMissingDraftNote}" : $msg
            );
    }

    /**
     * Sinkronisasi Ulang Data Shipment dari Dokumen Terunggah
     * Hak Akses: document.create
     */
    public function reSyncFromDocs(string $id)
    {
        Gate::authorize('document.create');

        $shipment = Shipment::findOrFail($id);

        $hasUploadedDocs = $shipment->documents()
            ->where(function ($q) {
                $q->whereIn('status', ['UPLOADED', 'VERIFIED'])
                  ->orWhereNotNull('file_path');
            })
            ->exists();

        if (!$hasUploadedDocs) {
            $msg = 'Tidak ada dokumen terunggah untuk disinkronkan ulang.';
            if (request()->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'success' => false,
                    'message' => $msg,
                ], 422);
            }
            return back()->with('error', $msg);
        }

        $extracted = $this->workflowService->reSyncShipmentFromDocuments($shipment);

        return redirect()->route('core.document.show', $shipment->id)
            ->with('success', "Data proyek {$shipment->shipment_number} berhasil disinkronkan & diperbarui dari dokumen terlampir.");
    }

    /**
     * Daftar sumber data sistem (Sales Order, Quotation, Proyek Terdahulu) untuk ditarik ke Proyek Baru.
     */
    public function systemSources()
    {
        Gate::authorize('document.view');

        return response()->json([
            'status' => 'success',
            'data' => app(\App\Services\Shipment\EnterpriseCoreService::class)->getSystemPullSources(),
        ]);
    }

    /**
     * Tarik data dari sistem (Sales Order / Quotation / Clone Shipment) menjadi Proyek Pengapalan baru.
     */
    public function createFromSystemSource(Request $request)
    {
        Gate::authorize('document.create');

        $validated = $request->validate([
            'source_type' => 'required|in:sales_order,quotation,shipment',
            'source_id' => 'required|uuid',
            'bl_number' => 'required|string|max:100',
            'type' => 'required|in:IMPORT,EXPORT',
        ]);

        try {
            $shipment = app(\App\Services\Shipment\EnterpriseCoreService::class)->createShipmentFromSystemSource(
                $validated['source_type'],
                $validated['source_id'],
                $validated['bl_number'],
                $validated['type']
            );
        } catch (\DomainException $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'success' => false, 'message' => $e->getMessage()], 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('core.document.show', $shipment->id)
            ->with('success', "Proyek {$shipment->project_no} berhasil dibuat dengan menarik data dari {$validated['source_type']}.");
    }

    /**
     * Lanjutkan proyek ke tahap berikutnya secara fleksibel dengan validasi mitigasi risiko.
     */
    public function advanceStage(string $id, Request $request)
    {
        Gate::authorize('document.create');

        $validated = $request->validate([
            'target_stage' => 'nullable|string|max:50',
            'override_reason' => 'nullable|string|max:500',
        ]);

        $shipment = Shipment::findOrFail($id);

        try {
            $updated = app(\App\Services\Shipment\EnterpriseCoreService::class)->advanceToNextStage(
                $shipment,
                $validated['target_stage'] ?? null,
                $validated['override_reason'] ?? null
            );
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('core.document.show', $updated->id)
            ->with('success', "Proyek {$updated->project_no} berhasil dilanjutkan ke tahap {$updated->status_tahap}.");
    }

    /**
     * Detail Project Shipment: Tracking 9 Slot Dokumen, HS Code, 3-Way Matching
     * Hak Akses: document.view
     */
    public function show(string $id)
    {
        if (!Gate::any(['document.view', 'do.view'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat detail proyek.');
        }

        $relations = [
            'client',
            'shippingVendor',
            'documents.verifier',
            'items.customsDocuments.verifier',
            'itemCustomsDocuments.verifier',
            'itemCustomsDocuments.item',
            'ceisaDocument.logs',
            'inspectionPhotos.uploader',
            'operationCosts',
            'invoice',
            'stepLogs',
            'doDocuments',
            'doPaymentRequests',
            'doExtensions',
        ];

        $shipment = Shipment::with($relations)->find($id);

        if (!$shipment) {
            $ceisaDoc = \App\Models\CeisaDocument::find($id);
            if ($ceisaDoc) {
                $shipment = $ceisaDoc->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($ceisaDoc);
                $shipment->load($relations);
            }
        }

        if ($shipment && $shipment->stepLogs->isEmpty()) {
            try {
                app(\App\Services\Shipment\WorkflowStepKpiService::class)->ensureInitialized($shipment);
                $shipment->load('stepLogs');
            } catch (\Throwable) {
            }
        }

        if (!$shipment) {
            abort(404, 'Proyek shipment kepabeanan tidak ditemukan.');
        }

        $completionRate = $shipment->document_completion_rate;
        $threeWay = $shipment->three_way_matching;
        $taxes = $shipment->estimated_taxes;
        $riskAssessment = app(\App\Services\Shipment\EnterpriseCoreService::class)->assessShipmentRisk($shipment);

        return view('core.document_show', compact('shipment', 'completionRate', 'threeWay', 'taxes', 'riskAssessment'));
    }

    /**
     * Lazy-Load Modal Fragment (FR-UI-01) untuk halaman show Tim Document
     * Hak Akses: document.view
     */
    public function loadShowModal(Request $request, string $id, string $modal)
    {
        return $this->loadModal($request, $modal, $id);
    }

    /**
     * Lazy-Load Modal Fragment (FR-UI-01) untuk index maupun show Tim Document
     * Hak Akses: document.view
     */
    public function loadModal(Request $request, string $modal, ?string $id = null)
    {
        Gate::authorize('document.view');

        if ($id === null) {
            return match ($modal) {
                'pull-system-source' => view('core.partials.index._modal_pull_source', [
                    'systemSources' => app(\App\Services\Shipment\EnterpriseCoreService::class)->getSystemPullSources(),
                ]),
                'portal-share' => view('core.partials.index._modal_portal_share'),
                'ai-hs-matcher' => view('core.partials.index._modal_ai_hs_matcher'),
                'sync-ceisa' => auth()->user()?->can('setting.manage')
                    ? view('core.partials.index._modal_sync_ceisa')
                    : abort(403, 'Akses ditolak.'),
                'create-project' => view('core.components.smart_document_create_modal', [
                    'modalId' => 'modal-create-project',
                    'pfx' => 'core_gen_',
                    'defaultType' => '',
                    'lockType' => false,
                    'defaultAfterAction' => 'fill_bc_form',
                    'title' => 'Buka Proyek Pengapalan & Dokumen Pabean Baru',
                    'subtitle' => 'Unggah berkas kargo (B/L, Invoice, Packing List). Sistem mengekstrak informasi dan mencocokkan pos tarif HS Code secara otomatis.',
                    'clients' => Client::orderBy('name')->get(),
                    'vendors' => ShippingVendor::where('is_active', true)->orderBy('name')->get(),
                ]),
                'create-bc20-core' => view('core.components.smart_document_create_modal', [
                    'modalId' => 'modal-create-bc20-core',
                    'pfx' => 'core_bc20_',
                    'defaultType' => 'IMPORT',
                    'lockType' => true,
                    'defaultAfterAction' => 'fill_bc_form',
                    'title' => 'Buat Pengajuan Impor BC 2.0 (PIB)',
                    'subtitle' => 'Unggah berkas kargo (B/L, Commercial Invoice, Packing List). Sistem mengekstrak informasi dan membuat draft dokumen PIB BC 2.0 secara otomatis.',
                    'clients' => Client::orderBy('name')->get(),
                    'vendors' => ShippingVendor::where('is_active', true)->orderBy('name')->get(),
                ]),
                'create-bc30-core' => view('core.components.smart_document_create_modal', [
                    'modalId' => 'modal-create-bc30-core',
                    'pfx' => 'core_bc30_',
                    'defaultType' => 'EXPORT',
                    'lockType' => true,
                    'defaultAfterAction' => 'fill_bc_form',
                    'title' => 'Buat Pengajuan Ekspor BC 3.0 (PEB)',
                    'subtitle' => 'Unggah berkas kargo (Booking Confirmation, Commercial Invoice, Packing List). Sistem mengekstrak informasi dan membuat draft dokumen PEB BC 3.0 secara otomatis.',
                    'clients' => Client::orderBy('name')->get(),
                    'vendors' => ShippingVendor::where('is_active', true)->orderBy('name')->get(),
                ]),
                default => abort(404, 'Modal tidak ditemukan.'),
            };
        }

        $shipment = Shipment::with([
            'client',
            'shippingVendor',
            'documents.verifier',
            'items.customsDocuments.verifier',
            'itemCustomsDocuments.verifier',
            'itemCustomsDocuments.item',
            'ceisaDocument',
        ])->find($id);

        if (!$shipment) {
            $ceisaDoc = \App\Models\CeisaDocument::find($id);
            if ($ceisaDoc) {
                $shipment = $ceisaDoc->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($ceisaDoc);
                $shipment->load([
                    'client',
                    'shippingVendor',
                    'documents.verifier',
                    'items.customsDocuments.verifier',
                    'itemCustomsDocuments.verifier',
                    'itemCustomsDocuments.item',
                    'ceisaDocument',
                ]);
            }
        }

        if (!$shipment) {
            abort(404, 'Proyek shipment kepabeanan tidak ditemukan.');
        }

        $taxes = $shipment->estimated_taxes;

        return match ($modal) {
            'submit-ceisa' => view('core.partials.show._modal_submit_ceisa', compact('shipment', 'taxes')),
            'add-item' => view('core.partials.show._modal_add_item', compact('shipment')),
            'edit-item' => view('core.partials.show._modal_edit_item', compact('shipment')),
            'fulfill-item-doc' => view('core.partials.show._modal_fulfill_item_doc', compact('shipment')),
            'ai-ocr-scan' => view('core.partials.show._modal_ai_ocr_scan', compact('shipment')),
            'add-item-customs-doc' => view('core.partials.show._modal_add_item_customs_doc', compact('shipment')),
            'portal-share-show' => view('core.partials.show._modal_portal_share_show', compact('shipment')),
            'doc-preview' => view('core.partials.show._modal_doc_preview', compact('shipment')),
            default => abort(404, 'Modal tidak ditemukan.'),
        };
    }

    /**
     * Upload Dokumen (Invoice, Packing List, BL, COO, dll)
     * Hak Akses: document.create
     */
    public function uploadDocument(string $id, Request $request)
    {
        Gate::authorize('document.create');

        $request->validate([
            'document_type' => 'required|string',
            'document_file' => 'required|file|mimes:pdf,jpg,jpeg,png,xlsx,xls|max:10240',
            'catatan' => 'nullable|string|max:255',
        ]);

        $shipment = Shipment::findOrFail($id);
        $file = $request->file('document_file');

        $this->workflowService->uploadDocument($shipment, $request->document_type, $file, $request->catatan);

        // Jika yang diupload adalah PACKING_LIST, jalankan otomatis deteksi HS Code AI / BTKI
        if ($request->document_type === 'PACKING_LIST') {
            $this->workflowService->detectHsCodeFromPackingList($shipment);
            return back()->with('success', 'Packing List berhasil diunggah dan item HS Code (BTKI) terdeteksi otomatis.');
        }

        return back()->with('success', "Dokumen [{$request->document_type}] berhasil diunggah.");
    }

    protected function resolveDocumentDisk(?string $filePath): ?string
    {
        if (empty($filePath)) {
            return null;
        }
        if (Storage::disk('private')->exists($filePath)) {
            return 'private';
        }
        if (Storage::disk('public')->exists($filePath)) {
            return 'public';
        }
        return null;
    }

    /**
     * Download Berkas Dokumen yang Diunggah
     * Hak Akses: document.view
     */
    public function downloadDocument(string $id, string $docId)
    {
        Gate::authorize('document.view');

        $shipment = Shipment::findOrFail($id);
        $doc = $shipment->documents()->findOrFail($docId);
        $diskName = $this->resolveDocumentDisk($doc->file_path);

        if (!$diskName) {
            return back()->with('error', 'Berkas fisik tidak ditemukan di penyimpanan server.');
        }

        return Storage::disk($diskName)->download($doc->file_path, $doc->nama_file ?? 'dokumen.pdf');
    }

    /**
     * Preview Inline Berkas Dokumen (PDF, JPG, PNG, WEBP) untuk Split-Screen & Modal;
     * Tipe lain dipaksa download (attachment + application/octet-stream) untuk cegah Stored XSS.
     * Hak Akses: document.view
     */
    public function previewDocument(string $id, string $docId)
    {
        Gate::authorize('document.view');

        $shipment = Shipment::findOrFail($id);
        $doc = $shipment->documents()->findOrFail($docId);
        $diskName = $this->resolveDocumentDisk($doc->file_path);

        if (!$diskName) {
            abort(404, 'Berkas fisik tidak ditemukan di penyimpanan server.');
        }

        $disk = Storage::disk($diskName);
        $fullPath = $disk->path($doc->file_path);
        $fileName = (string) ($doc->nama_file ?? basename($doc->file_path) ?: 'dokumen.pdf');
        $diskMime = null;
        try {
            $diskMime = $disk->mimeType($doc->file_path) ?: null;
        } catch (\Throwable) {
            $diskMime = null;
        }

        return $this->buildSafePreviewResponse($fullPath, $fileName, $diskMime, true);
    }

    /**
     * Preview / Download Dokumen Lampiran Item (Lartas) secara aman dari disk private.
     * Hak Akses: document.view
     */
    public function previewItemDocument(string $id, string $docId)
    {
        Gate::authorize('document.view');

        $shipment = Shipment::findOrFail($id);
        $doc = \App\Models\ShipmentItemDocument::where('shipment_id', $shipment->id)->findOrFail($docId);
        $diskName = $this->resolveDocumentDisk($doc->file_path);

        if (!$diskName) {
            abort(404, 'Berkas dokumen item tidak ditemukan di penyimpanan server.');
        }

        $disk = Storage::disk($diskName);
        $fullPath = $disk->path($doc->file_path);
        $fileName = (string) ($doc->file_name ?? basename($doc->file_path) ?: 'dokumen_item.pdf');
        $diskMime = null;
        try {
            $diskMime = $disk->mimeType($doc->file_path) ?: null;
        } catch (\Throwable) {
            $diskMime = null;
        }

        return $this->buildSafePreviewResponse($fullPath, $fileName, $diskMime, true);
    }

    /**
     * Bangun respons file yang hanya mengizinkan Content-Disposition: inline
     * untuk tipe gambar/PDF aman dengan MIME terverifikasi; selain itu paksa attachment.
     */
    protected function buildSafePreviewResponse(string $fullPath, string $fileName, ?string $diskMime = null, bool $includeFrameCsp = false)
    {
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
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

        if ($detectedMime === '' && !empty($diskMime)) {
            $detectedMime = strtolower((string) $diskMime);
        }

        $isSafeInline = isset($safeInlineMimes[$ext])
            && in_array($detectedMime, $safeInlineMimes[$ext], true);

        $safeName = addslashes(basename($fileName) ?: 'dokumen');

        if ($isSafeInline) {
            $headers = [
                'Content-Type' => $safeInlineMimes[$ext][0],
                'Content-Disposition' => 'inline; filename="' . $safeName . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
            ];
            if ($includeFrameCsp) {
                $headers['Content-Security-Policy'] = "frame-ancestors 'self' http://localhost:* http://127.0.0.1:* http://*.test:*";
            }

            return response()->file($fullPath, $headers);
        }

        return response()->file($fullPath, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . $safeName . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Verifikasi Kelengkapan Dokumen oleh Supervisor Dokumen
     * Hak Akses: document.verify
     */
    public function verifyDocument(string $id, string $docId, Request $request)
    {
        Gate::authorize('document.verify');

        $validated = $request->validate([
            'status' => 'nullable|string|in:VERIFIED,REJECTED,PENDING,UPLOADED',
            'notes' => 'nullable|string|max:1000',
        ]);

        $shipment = Shipment::findOrFail($id);
        $doc = $shipment->documents()->findOrFail($docId);
        $status = $validated['status'] ?? 'VERIFIED';
        $notes = $validated['notes'] ?? null;

        $this->workflowService->verifyDocument($doc, auth()->id(), $status, $notes);

        return back()->with('success', "Status dokumen berhasil diperbarui menjadi {$status}.");
    }

    /**
     * Verifikasi Massal Seluruh Dokumen Terunggah (Bulk Verify Supervisor)
     * Hak Akses: document.verify
     */
    public function verifyAllDocuments(string $id)
    {
        Gate::authorize('document.verify');

        $shipment = Shipment::findOrFail($id);
        $count = $this->workflowService->verifyAllDocuments($shipment, auth()->id());

        return back()->with('success', "{$count} berkas berhasil disetujui (VERIFIED) oleh Supervisor. Status proyek: DOC_READY.");
    }

    /**
     * Jalankan Ulang Deteksi Cerdas Pos Tarif HS Code & BTKI (Mendukung Upload File / OCR Text / AI)
     * Hak Akses: document.create
     */
    public function detectHsCode(string $id, Request $request)
    {
        Gate::authorize('document.create');

        $request->validate([
            'packing_list_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt|max:20480',
            'raw_text' => 'nullable|string|max:100000',
        ]);

        $shipment = Shipment::findOrFail($id);
        $file = $request->file('packing_list_file');
        $rawText = $request->input('raw_text');

        // Jika ada file packing list baru diupload, simpan juga ke slot dokumen PACKING_LIST
        if ($file) {
            $this->workflowService->uploadDocument($shipment, 'PACKING_LIST', $file, "Diunggah saat pemindaian ulang AI / OCR Packing List.");
        }

        $items = $this->workflowService->detectHsCodeFromPackingList($shipment, $rawText, $file);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => count($items) . ' pos tarif barang berhasil diekstraksi dan dicocokkan dengan database BTKI.',
                'items_count' => count($items),
                'items' => $items,
            ]);
        }

        return back()->with('success', count($items) . ' pos tarif barang berhasil diekstraksi dan dicocokkan dengan database BTKI.');
    }

    /**
     * Tambah Item Kargo Manual
     * Hak Akses: document.create
     */
    public function addItem(string $id, Request $request)
    {
        Gate::authorize('document.create');

        $validated = $request->validate([
            'kode_hs' => 'required|string|max:20',
            'uraian_barang' => 'required|string|max:255',
            'hs_legal_basis' => 'nullable|string|max:255',
            'negara_asal' => 'nullable|string|size:2',
            'jumlah_kemasan' => 'required|integer|min:1',
            'jenis_kemasan' => 'nullable|string|max:20',
            'berat_bruto' => 'required|numeric|min:0',
            'berat_netto' => 'required|numeric|min:0',
            'nilai_fob' => 'required|numeric|min:0',
            'tarif_bm_persen' => 'nullable|numeric|min:0|max:100',
            'tarif_ppn_persen' => 'nullable|numeric|min:0|max:100',
            'tarif_pph_persen' => 'nullable|numeric|min:0|max:100',
        ]);

        $shipment = Shipment::findOrFail($id);
        $this->workflowService->addCargoItem($shipment, $validated);

        return back()->with('success', 'Item kargo berhasil ditambahkan ke daftar manifes pabean.');
    }

    /**
     * Edit Item Kargo
     * Hak Akses: document.create
     */
    public function updateItem(string $id, string $itemId, Request $request)
    {
        Gate::authorize('document.create');

        $validated = $request->validate([
            'kode_hs' => 'required|string|max:20',
            'uraian_barang' => 'required|string|max:255',
            'hs_legal_basis' => 'nullable|string|max:255',
            'negara_asal' => 'nullable|string|size:2',
            'jumlah_kemasan' => 'required|integer|min:1',
            'jenis_kemasan' => 'nullable|string|max:20',
            'berat_bruto' => 'required|numeric|min:0',
            'berat_netto' => 'required|numeric|min:0',
            'nilai_fob' => 'required|numeric|min:0',
            'tarif_bm_persen' => 'nullable|numeric|min:0|max:100',
            'tarif_ppn_persen' => 'nullable|numeric|min:0|max:100',
            'tarif_pph_persen' => 'nullable|numeric|min:0|max:100',
        ]);

        $shipment = Shipment::findOrFail($id);
        $item = $shipment->items()->findOrFail($itemId);
        $this->workflowService->updateCargoItem($item, $validated);

        return back()->with('success', 'Perubahan rincian item kargo berhasil disimpan.');
    }

    /**
     * Hapus Item Kargo (Soft Delete)
     * Hak Akses: document.create
     */
    public function deleteItem(string $id, string $itemId)
    {
        Gate::authorize('document.create');

        $shipment = Shipment::findOrFail($id);
        $item = $shipment->items()->findOrFail($itemId);
        $this->workflowService->deleteCargoItem($item);

        return back()->with('success', 'Item kargo berhasil dihapus.');
    }

    /**
     * Verifikasi Packing List (3-Way Matching & Estimasi Pungutan Pabean)
     * Hak Akses: document.view
     */
    public function verifyPackingList(string $id, \App\Services\Ceisa\CeisaHsCodeService $hsCodeService)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.create', 'document.edit', 'document.verify'])),
            403
        );

        $shipment = Shipment::with('items')->findOrFail($id);
        $result = $hsCodeService->verifyPackingList($shipment);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        }

        return back()->with('verification_result', $result);
    }

    /**
     * Generate Draft Dokumen Pabean (PIB BC 2.0 / PEB BC 3.0) Otomatis dari Packing List
     * Hak Akses: document.create
     */
    public function generatePibPeb(string $id, \App\Services\Ceisa\CeisaHsCodeService $hsCodeService)
    {
        Gate::authorize('document.create');

        $shipment = Shipment::with(['documents', 'items', 'client', 'vendor', 'ceisaDocument'])->findOrFail($id);

        if ($shipment->items->isEmpty()) {
            $this->workflowService->detectHsCodeFromPackingList($shipment);
            $shipment->refresh();
        }

        $overrides = array_filter(
            request()->only([
                'freight', 'asuransi', 'insurance', 'nomor_bc11', 'tanggal_bc11',
                'pos_bc11', 'subpos_bc11', 'kode_kantor', 'nomor_aju', 'nomor_kontainer',
                'supplier_nama', 'supplier_negara', 'buyer_nama', 'buyer_negara',
            ]),
            fn ($v) => $v !== null && $v !== ''
        );
        if (!isset($overrides['asuransi']) && isset($overrides['insurance'])) {
            $overrides['asuransi'] = $overrides['insurance'];
        }
        if (isset($overrides['freight'])) {
            $overrides['freight'] = (float) $overrides['freight'];
        }
        if (isset($overrides['asuransi'])) {
            $overrides['asuransi'] = (float) $overrides['asuransi'];
        }

        $authService = app(\App\Services\Ceisa\CeisaAuthService::class);
        if (!$authService->isMockMode() && in_array($shipment->jenis_layanan, ['IMPORT_BC20', 'IMPORT'], true)) {
            try {
                $manifestService = app(\App\Services\Ceisa\CeisaManifestService::class);
                $bc11Query = (string) ($overrides['nomor_bc11'] ?? $shipment->nomor_bc11 ?? $shipment->ceisaDocument?->nomor_bc11 ?? $shipment->nomor_bl_awb ?? '');
                $manifestRes = $manifestService->queryInwardManifest(
                    $bc11Query,
                    $overrides['tanggal_bc11'] ?? $shipment->tanggal_bc11 ?? $shipment->ceisaDocument?->tanggal_bc11,
                    $overrides['pos_bc11'] ?? $shipment->pos_bc11 ?? $shipment->ceisaDocument?->pos_bc11
                );

                if (($manifestRes['status'] ?? '') === 'success' && !empty($manifestRes['data']) && is_array($manifestRes['data'])) {
                    $mData = $manifestRes['data'];
                    foreach ([
                        'nomor_bc11' => 'nomor_bc11',
                        'tanggal_bc11' => 'tanggal_bc11',
                        'pos_bc11' => 'pos_bc11',
                        'subpos_bc11' => 'subpos_bc11',
                        'nama_kapal' => 'nama_sarana_pengangkut',
                        'voyage_no' => 'nomor_voyage',
                    ] as $mKey => $oKey) {
                        if (empty($overrides[$oKey]) && empty($shipment->{$mKey}) && empty($shipment->ceisaDocument?->{$mKey}) && !empty($mData[$mKey])) {
                            $overrides[$oKey] = $mData[$mKey];
                        }
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Pre-PIB manifest check failed: ' . $e->getMessage());
            }
        }

        $doc = $hsCodeService->generatePibOrPebFromPackingList($shipment, $overrides);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Draft dokumen BC {$doc->jenis_dokumen} ({$doc->nomor_aju}) berhasil digenerate dari Packing List.",
                'document' => $doc,
            ]);
        }

        $canEditBc20 = auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.edit', 'document.edit_after_ceisa']);
        $routeName = ($doc->jenis_dokumen === '20') ? ($canEditBc20 ? 'bc20.edit' : 'bc20.show') : 'bc30.show';
        return redirect()->route($routeName, $doc->id)
            ->with('success', "Draft dokumen BC {$doc->jenis_dokumen} ({$doc->nomor_aju}) berhasil digenerate dari Packing List.");
    }

    /**
     * Generate Dokumen BC 2.0 / BC 3.0 & Submit ke CEISA hingga terbit Billing
     * Hak Akses: document.submit
     */
    public function generateAndSubmitCeisa(string $id)
    {
        Gate::authorize('document.submit');

        if ((bool) config('ceisa.api.read_only', true)) {
            return back()->with('error', 'Mode Tarik Data Saja (Read-Only) aktif: upload/pengiriman dokumen ke CEISA dinonaktifkan. Gunakan fitur Tarik Data CEISA.');
        }

        $shipment = Shipment::with(['documents', 'items', 'client', 'vendor'])->findOrFail($id);

        if (!$shipment->is_all_mandatory_documents_verified) {
            return back()->with('error', 'Dokumen wajib (Invoice, Packing List, B/L) belum 100% diverifikasi. Lengkapi dan setujui berkas terlebih dahulu.');
        }

        if ($shipment->requiresDocReviewApprovalBlocking()) {
            return back()->with('error', 'Pengajuan CEISA diblokir: Draft PIB/PEB harus disetujui (Approve) oleh Customer atau SPV/Manager terlebih dahulu.');
        }

        try {
            // 1. Pastikan Dokumen Pabean telah dibuat dari Shipment Items / Verified Packing List
            if (!$shipment->ceisaDocument || empty($shipment->ceisaDocument->raw_payload)) {
                $this->workflowService->generateCeisaDocFromShipment($shipment);
                $shipment->refresh();
            }

            // 2. Submit ke CEISA 4.0 & Dapatkan Kode Billing MPN G3
            $ceisaDoc = $this->workflowService->submitCeisaAndAdvanceToDo($shipment);
            $billingCode = $ceisaDoc->kode_billing;
            $billingInfo = $billingCode ? "Kode Billing MPN G3: {$billingCode}." : 'Kode Billing MPN G3 sedang diproses oleh CEISA.';

            return back()->with('success', "Dokumen Pabean {$ceisaDoc->nomor_aju} berhasil disubmit ke CEISA 4.0! {$billingInfo} Tahap Tim Dokumen selesai & otomatis dialihkan ke antrian Tim DO.");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('CEISA Submission Error: ' . $e->getMessage(), ['exception' => $e]);
            return back()->with('error', 'Gagal memproses pengajuan CEISA 4.0: ' . $e->getMessage());
        }
    }

    /**
     * Update / Lengkapi Berkas Dokumen Tambahan & Izin Lartas per Barang
     * Hak Akses: document.create
     */
    public function updateItemDocument(Request $request, string $id, string $docId)
    {
        Gate::authorize('document.create');

        $validated = $request->validate([
            'nomor_dokumen' => 'nullable|string|max:100',
            'tanggal_dokumen' => 'nullable|date',
            'catatan' => 'nullable|string|max:255',
            'status' => 'nullable|in:MISSING,UPLOADED,VERIFIED,REJECTED',
            'document_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,xlsx,xls|max:10240',
        ]);

        $shipment = Shipment::findOrFail($id);
        $doc = \App\Models\ShipmentItemDocument::where('shipment_id', $shipment->id)->findOrFail($docId);

        if ($request->hasFile('document_file')) {
            $file = $request->file('document_file');
            $fileName = $file->getClientOriginalName();
            $path = $file->store('shipment_item_docs', 'private');
            $doc->file_name = $fileName;
            $doc->file_path = $path;
            if (empty($validated['status'])) {
                $doc->status = 'UPLOADED';
            }
        }

        if (array_key_exists('nomor_dokumen', $validated)) {
            $doc->nomor_dokumen = $validated['nomor_dokumen'];
        }
        if (array_key_exists('tanggal_dokumen', $validated)) {
            $doc->tanggal_dokumen = $validated['tanggal_dokumen'];
        }
        if (array_key_exists('catatan', $validated)) {
            $doc->catatan = $validated['catatan'];
        }

        if (!empty($validated['status'])) {
            $doc->status = $validated['status'];
            if ($validated['status'] === 'VERIFIED') {
                $doc->verified_by_user_id = auth()->id();
                $doc->verified_at = now();
            }
        } elseif (!empty($doc->nomor_dokumen) && $doc->status === 'MISSING') {
            $doc->status = 'UPLOADED';
        }

        $doc->save();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Dokumen lampiran {$doc->nama_dokumen} ({$doc->kode_dokumen}) berhasil diperbarui.",
                'data' => $doc,
            ]);
        }

        return back()->with('success', "Dokumen lampiran {$doc->nama_dokumen} ({$doc->kode_dokumen}) berhasil diperbarui.");
    }

    /**
     * Verifikasi Dokumen Tambahan / Izin Lartas oleh Supervisor Dokumen
     * Hak Akses: document.verify
     */
    public function verifyItemDocument(Request $request, string $id, string $docId)
    {
        Gate::authorize('document.verify');

        $shipment = Shipment::findOrFail($id);
        $doc = \App\Models\ShipmentItemDocument::where('shipment_id', $shipment->id)->findOrFail($docId);

        $status = $request->input('status', 'VERIFIED');
        $doc->status = $status;
        $doc->verified_by_user_id = auth()->id();
        $doc->verified_at = now();
        if ($request->filled('catatan')) {
            $doc->catatan = $request->catatan;
        }
        $doc->save();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Status dokumen tambahan {$doc->nama_dokumen} berhasil diubah menjadi {$status}.",
                'data' => $doc,
            ]);
        }

        return back()->with('success', "Status dokumen tambahan {$doc->nama_dokumen} berhasil diubah menjadi {$status}.");
    }

    /**
     * Tambah Dokumen Khusus / Izin Lartas Manual untuk Item Kargo
     * Hak Akses: document.create
     */
    public function addItemCustomsDocument(Request $request, string $id)
    {
        Gate::authorize('document.create');

        $validated = $request->validate([
            'shipment_item_id' => 'required|uuid|exists:shipment_items,id',
            'kode_dokumen' => 'required|string|max:10',
            'nama_dokumen' => 'required|string|max:150',
            'instansi_penerbit' => 'nullable|string|max:150',
            'nomor_dokumen' => 'nullable|string|max:100',
            'tanggal_dokumen' => 'nullable|date',
            'is_mandatory' => 'nullable|boolean',
            'catatan' => 'nullable|string|max:255',
            'document_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,xlsx,xls|max:10240',
        ]);

        $shipment = Shipment::findOrFail($id);
        
        $filePath = null;
        $fileName = null;
        if ($request->hasFile('document_file')) {
            $file = $request->file('document_file');
            $fileName = $file->getClientOriginalName();
            $filePath = $file->store('shipment_item_docs', 'private');
        }

        $doc = \App\Models\ShipmentItemDocument::create([
            'shipment_id' => $shipment->id,
            'shipment_item_id' => $validated['shipment_item_id'],
            'kode_dokumen' => $validated['kode_dokumen'],
            'nama_dokumen' => $validated['nama_dokumen'],
            'instansi_penerbit' => ($validated['instansi_penerbit'] ?? null) ?: 'Kementerian / Lembaga Terkait',
            'nomor_dokumen' => $validated['nomor_dokumen'] ?? null,
            'tanggal_dokumen' => $validated['tanggal_dokumen'] ?? null,
            'file_name' => $fileName,
            'file_path' => $filePath,
            'status' => $filePath ? 'UPLOADED' : (!empty($validated['nomor_dokumen']) ? 'UPLOADED' : 'MISSING'),
            'is_mandatory' => $request->boolean('is_mandatory', true),
            'catatan' => $validated['catatan'] ?? null,
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Dokumen khusus [{$doc->kode_dokumen}] {$doc->nama_dokumen} berhasil ditambahkan.",
                'data' => $doc,
            ]);
        }

        return back()->with('success', "Dokumen khusus [{$doc->kode_dokumen}] {$doc->nama_dokumen} berhasil ditambahkan ke manifes kargo.");
    }

    /**
     * Hapus Dokumen Khusus / Lartas Item
     * Hak Akses: document.create
     */
    public function deleteItemDocument(string $id, string $docId)
    {
        Gate::authorize('document.create');

        $shipment = Shipment::findOrFail($id);
        $doc = \App\Models\ShipmentItemDocument::where('shipment_id', $shipment->id)->findOrFail($docId);
        $doc->delete();

        return back()->with('success', "Dokumen [{$doc->kode_dokumen}] {$doc->nama_dokumen} berhasil dihapus.");
    }

    /**
     * Membuka / Mengembalikan Alur Shipment ke Pos atau Tahap Sebelumnya
     * Hak Akses: workflow.rollback_stage (atau SuperAdmin/Owner/Supervisor)
     */
    public function rollbackStage(Request $request, string $id)
    {
        $user = auth()->user();
        if (!$user->isSuperAdmin() && !$user->hasPermission('workflow.rollback_stage')) {
            abort(403, 'Akses Ditolak: Anda memerlukan hak akses izin "workflow.rollback_stage" untuk membuka atau mengembalikan alur proses shipment ke pos sebelumnya.');
        }

        $validated = $request->validate([
            'target_stage' => 'required|string',
            'alasan' => 'nullable|string|max:500',
            'reason' => 'nullable|string|max:500',
            'reopen_ceisa_draft' => 'nullable|boolean',
        ]);

        $shipment = Shipment::findOrFail($id);
        $oldTahap = $shipment->status_tahap;
        $targetStage = $validated['target_stage'];

        // Definisi tahap yang didukung untuk pembukaan kembali
        $allowedStages = [
            'DOC_COLLECTING' => 'Pos 1: Pengumpulan & Verifikasi Berkas',
            'DOC_READY' => 'Pos 1: Berkas Lengkap (Doc Ready)',
            'HS_DETECTED' => 'Pos 2: Deteksi HS Code & Lartas',
            'DRAFT_REVIEW' => 'Pos 3: Review Draft Dokumen Pabean (PIB/PEB)',
            'CEISA_SUBMITTED' => 'Pos 3: Diajukan ke Gateway CEISA 4.0',
            'BILLING_ISSUED' => 'Pos 4: Billing Kepabeanan Terbit',
            'BILLING_PAID' => 'Pos 5: Pembayaran Billing Lunas',
            'DO_PROCESSING' => 'Pos 5: Proses Rilis DO Pelayaran',
            'DO_RELEASED' => 'Pos 5: Delivery Order (DO) Dirilis',
            'ARRIVED' => 'Pos 6: Kedatangan Kapal & Penentuan Jalur',
            'TRAFFIC_HOLD' => 'Pos 7: Hold / Pemeriksaan Fisik Bea Cukai',
            'SPPB_RELEASED' => 'Pos 8: SPPB / NPE Terbit',
            'GATE_OUT' => 'Pos 9: Pengeluaran Peti Kemas (Gate Out)',
            'DELIVERY' => 'Pos 10: Pengiriman Truk ke Gudang Tujuan',
        ];

        if (!array_key_exists($targetStage, $allowedStages)) {
            return back()->with('error', 'Tahap alur yang dipilih tidak valid.');
        }

        // Kunci alur jika sudah terbit billing: Tidak boleh rollback ke tahap sebelum billing (Pos 1, Pos 2, Pos 3)
        if ($shipment->isBillingLocked() && in_array($targetStage, ['DOC_COLLECTING', 'DOC_READY', 'HS_DETECTED', 'DRAFT_REVIEW', 'CEISA_SUBMITTED'])) {
            $billingCode = $shipment->billing_code ?? $shipment->ceisaDocument?->kode_billing ?? 'MPN G3';
            return back()->with('error', "Pembukaan alur ke tahap sebelum billing ditolak: Proyek telah menerbitkan Billing Kepabeanan (Kode Billing: {$billingCode}). Dokumen pabean terkunci dan tidak dapat diedit atau dikembalikan ke DRAFT. Namun Anda tetap dapat melihat seluruh data proses sebelumnya.");
        }

        $alasan = trim((string) ($validated['alasan'] ?? $validated['reason'] ?? ''));
        $catatanTambahan = "[Buka Proses Sebelumnya: {$allowedStages[$targetStage]}] " 
            . ($alasan !== '' ? $alasan . " " : "")
            . "(Oleh: {$user->name} pada " . now()->format('d/m/Y H:i') . ")\n";

        // Update tahap shipment
        $shipment->update([
            'status_tahap' => $targetStage,
            'catatan' => $catatanTambahan . ($shipment->catatan ?? ''),
        ]);

        // Jika opsi reopen_ceisa_draft diaktifkan atau target adalah tahap pembuatan draft / review
        if ($shipment->ceisaDocument && !$shipment->ceisaDocument->isBillingLocked() && ($request->boolean('reopen_ceisa_draft') || in_array($targetStage, ['DOC_COLLECTING', 'DOC_READY', 'HS_DETECTED', 'DRAFT_REVIEW']))) {
            if ($user->isSuperAdmin() || $user->hasPermission('document.edit_after_ceisa')) {
                $shipment->ceisaDocument->update([
                    'status' => 'DRAFT',
                    'status_description' => "Dokumen pabean dikembalikan ke status DRAFT seiring pembukaan kembali proses ke {$allowedStages[$targetStage]} oleh {$user->name}.",
                    'is_schema_valid' => false,
                    'schema_validation_message' => 'Status dikembalikan ke DRAFT untuk penyesuaian data.',
                ]);
            }
        }

        return back()->with('success', "Alur shipment {$shipment->project_no} berhasil dikembalikan ke {$allowedStages[$targetStage]}. Anda kini dapat melakukan pengeditan atau verifikasi ulang data pada tahap ini.");
    }

    /**
     * Document Discrepancy Center: Scan & tampilkan selisih data antar dokumen BL/Invoice/PL/PIB-PEB
     * Hak Akses: document.view
     */
    public function discrepancies(string $id, \App\Services\Shipment\ShipmentDiscrepancyService $discrepancyService)
    {
        Gate::authorize('document.view');

        $shipment = Shipment::findOrFail($id);
        $discrepancies = $discrepancyService->scanAndPersist($shipment);

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'shipment_id' => $shipment->id,
                'open_count' => $discrepancies->where('status', 'OPEN')->count(),
                'discrepancies' => $discrepancies,
            ]);
        }

        return back()->with('discrepancies_scanned', $discrepancies->count());
    }

    /**
     * Tandai selisih dokumen sebagai RESOLVED atau IGNORED dengan catatan PIC verifikasi
     * Hak Akses: document.verify | document.edit
     */
    public function resolveDiscrepancy(string $id, string $discId, Request $request)
    {
        if (!Gate::any(['document.verify', 'document.edit'])) {
            abort(403, 'Anda tidak memiliki izin untuk menyelesaikan discrepancy dokumen.');
        }

        $validated = $request->validate([
            'status' => 'required|in:RESOLVED,IGNORED',
            'resolution_note' => 'required|string|max:500',
        ]);

        $shipment = Shipment::findOrFail($id);
        $disc = \App\Models\ShipmentDiscrepancy::where('shipment_id', $shipment->id)->findOrFail($discId);

        $disc->update([
            'status' => $validated['status'],
            'resolved_by_id' => auth()->id(),
            'resolved_at' => now(),
            'resolution_note' => $validated['resolution_note'],
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'discrepancy' => $disc->fresh()]);
        }

        return back()->with('success', "Discrepancy [{$disc->field_label}] berhasil ditandai {$validated['status']}.");
    }

    /**
     * Step 1 Tim Dok Drafter: Input Customer Baru + Data & Berkas Legal (NIB, NPWP, KTP, Surat Kuasa) langsung dari Dokumen.
     */
    public function quickCreateClient(Request $request)
    {
        if (!Gate::any(['document.create', 'document.edit', 'crm.manage'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk mendaftarkan data legal customer.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:160',
            'client_type' => 'nullable|in:IMPORTIR_UMUM,IMPORTIR_PRODUSEN,EKSPORTIR,IMPORTIR_EKSPORTIR,PPJK_PARTNER',
            'npwp' => 'nullable|string|max:35',
            'nib' => 'nullable|string|max:35',
            'email' => 'nullable|email|max:160',
            'phone' => 'nullable|string|max:40',
            'pic_name' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:300',
            'surat_kuasa_expired_at' => 'nullable|date',
            'nib_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'npwp_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'ktp_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'surat_kuasa_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'akta_sk_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'api_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $count = Client::withTrashed()->count() + 1;
        $code = 'CLI-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
        while (Client::withTrashed()->where('code', $code)->exists()) {
            $count++;
            $code = 'CLI-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
        }

        $client = Client::create([
            'code' => $code,
            'name' => $validated['name'],
            'client_type' => $validated['client_type'] ?? 'IMPORTIR_UMUM',
            'npwp' => $validated['npwp'] ?? null,
            'nib' => $validated['nib'] ?? null,
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'pic_name' => $validated['pic_name'] ?? null,
            'address' => $validated['address'] ?? null,
            'surat_kuasa_expired_at' => $validated['surat_kuasa_expired_at'] ?? now()->addYear()->toDateString(),
            'is_active' => true,
        ]);

        $client->storeLegalFilesFromRequest($request);
        $kycStatus = $client->refreshKycStatus();

        \App\Models\AuditLog::record('DRAFTER_QUICK_CREATE_CLIENT', 'Client', $client->id, null, [
            'name' => $client->name,
            'npwp' => $client->npwp,
            'nib' => $client->nib,
            'kyc_status' => $kycStatus,
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => "Customer baru [{$client->name}] & legalitas berhasil didaftarkan ({$kycStatus}).",
                'data' => [
                    'id' => $client->id,
                    'code' => $client->code,
                    'name' => $client->name,
                    'npwp' => $client->npwp,
                    'nib' => $client->nib,
                    'kyc_status' => $kycStatus,
                ],
            ]);
        }

        return back()->with('success', "Customer baru {$client->name} ({$client->code}) & berkas legal berhasil ditambahkan (KYC: {$kycStatus}).");
    }

    /**
     * Step 1 Paralel: Lengkapi data & berkas legalitas customer (NIB, NPWP, KTP, Surat Kuasa, Akta/API) langsung dari proyek
     * sembari penyusunan PIB/PEB berjalan paralel.
     */
    public function uploadClientLegal(Request $request, string $id)
    {
        if (!Gate::any(['document.create', 'document.edit', 'crm.manage'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk melengkapi legalitas customer.');
        }

        $shipment = Shipment::with('client')->findOrFail($id);
        $client = $shipment->client;
        if (!$client) {
            return back()->with('error', 'Data customer pada proyek ini belum terhubung.');
        }

        $validated = $request->validate([
            'npwp' => 'nullable|string|max:35',
            'nib' => 'nullable|string|max:35',
            'pic_name' => 'nullable|string|max:120',
            'email' => 'nullable|email|max:160',
            'phone' => 'nullable|string|max:50',
            'surat_kuasa_expired_at' => 'nullable|date',
            'nib_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'npwp_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'ktp_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'surat_kuasa_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'akta_sk_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'api_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $clientUpdates = [];
        foreach (['npwp', 'nib', 'pic_name', 'email', 'phone', 'surat_kuasa_expired_at'] as $attr) {
            if (array_key_exists($attr, $validated) && $validated[$attr] !== null && $validated[$attr] !== '') {
                $clientUpdates[$attr] = $validated[$attr];
            }
        }
        if (!empty($clientUpdates)) {
            $client->update($clientUpdates);
        }

        $savedFiles = $client->storeLegalFilesFromRequest($request);
        $actorId = $request->user()?->id ? (string) $request->user()->id : null;
        $kycStatus = $client->syncDrafterLegalKpiAcrossShipments($actorId);

        \App\Models\AuditLog::record('SHIPMENT_CLIENT_LEGAL_UPDATED', 'Client', $client->id, null, [
            'shipment_id' => $shipment->id,
            'saved_files' => $savedFiles,
            'kyc_status' => $kycStatus,
        ]);

        return back()->with('success', "Legalitas customer [{$client->name}] diperbarui (KYC: {$kycStatus}, Kelengkapan: {$client->legal_completeness['score_pct']}%).");
    }

    /**
     * Step 8 Tim Dok Drafter: Kirim info Kode Billing MPN G3 ke Customer + minta upload BPN di Portal Link.
     */
    public function sendBillingEmailToCustomer(Request $request, string $id, \App\Services\Email\EmailCenterService $emailCenter)
    {
        $shipment = Shipment::with(['client', 'ceisaDocument'])->findOrFail($id);
        $validated = $request->validate([
            'recipient_email' => 'nullable|email|max:160',
            'cc_emails' => 'nullable|string|max:2000',
            'custom_notes' => 'nullable|string|max:1500',
        ]);

        $recipient = trim((string) ($validated['recipient_email'] ?? $shipment->client?->email ?? ''));
        if ($recipient === '') {
            return back()->with('error', 'Alamat email customer belum diisi. Lengkapi di Master Client atau ketik email tujuan.');
        }

        if (empty($shipment->portal_token) || ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast())) {
            $shipment->generatePortalToken(30);
            $shipment->refresh();
        }

        $portalUploadUrl = route('portal.track', $shipment->portal_token) . '#billing-bpn';
        $ceisaDoc = $shipment->ceisaDocument;
        $billingCode = $shipment->billing_code ?? $ceisaDoc?->kode_billing ?? 'MENUNGGU_KODE_BILLING';
        $totalBilling = (float) ($ceisaDoc?->total_billing ?? ($shipment->estimated_taxes['total_billing'] ?? 0));
        $ccList = $emailCenter->normalizeEmailList($validated['cc_emails'] ?? '');
        $notes = trim((string) ($validated['custom_notes'] ?? ''));

        $rawAttachments = [];
        try {
            $pdfBytes = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.billing_mpn', compact('shipment'))->setPaper('a4')->output();
            $rawAttachments[] = [
                'filename' => 'Billing_MPNG3_' . ($shipment->project_no ?: 'doc') . '.pdf',
                'content' => $pdfBytes,
                'mime_type' => 'application/pdf',
            ];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Billing PDF generation skipped: ' . $e->getMessage());
        }

        $account = \App\Models\EmailAccount::where('code', 'document')->where('is_active', true)->first()
            ?? \App\Models\EmailAccount::where('code', 'finance')->where('is_active', true)->first()
            ?? \App\Models\EmailAccount::where('is_active', true)->first();

        $subject = "[Info Billing Pabean & Upload BPN] {$shipment->project_no} - Kode Billing: {$billingCode}";
        $bodyHtml = view('emails.customs_billing_notice', [
            'shipment' => $shipment,
            'billingCode' => $billingCode,
            'totalBilling' => $totalBilling,
            'portalUploadUrl' => $portalUploadUrl,
            'customNotes' => $notes,
        ])->render();

        $emailSent = false;
        $emailError = null;
        $sentNotice = "Link upload BPN portal disiapkan untuk {$recipient}.";
        if (!$account) {
            $emailError = 'Akun email divisi (document/finance) belum aktif.';
            $sentNotice = "Info Billing & link portal BPN dicatat, NAMUN email ke {$recipient} gagal dikirim ({$emailError}).";
        } else {
            try {
                $emailCenter->compose($request->user(), $account, [
                    'to' => [$recipient],
                    'cc' => $ccList,
                    'subject' => $subject,
                    'body_html' => $bodyHtml,
                    'shipment_id' => $shipment->id,
                    'append_signature' => true,
                    'raw_attachments' => $rawAttachments,
                ]);
                $emailSent = true;
                $sentNotice = "Email info Kode Billing ({$billingCode}) & link upload BPN berhasil dikirim ke {$recipient}.";
            } catch (\Throwable $e) {
                $emailError = $e->getMessage();
                \Illuminate\Support\Facades\Log::warning('Billing email dispatch fallback notice: ' . $emailError);
                $sentNotice = "Info Billing & link portal BPN dicatat untuk {$recipient}, NAMUN email gagal dikirim ({$emailError}).";
            }
        }

        $shipment->update([
            'billing_email_sent_at' => $emailSent ? now() : $shipment->billing_email_sent_at,
            'billing_payment_by' => $shipment->billing_payment_by ?: 'CUSTOMER',
        ]);

        \App\Models\ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'BILLING_INFO_SENT_TO_CUSTOMER',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'BILLING_ISSUED',
            'actor_id' => auth()->id(),
            'note' => "Info Kode Billing {$billingCode} (Rp " . number_format($totalBilling, 0, ',', '.') . ") "
                . ($emailSent ? "dikirim ke {$recipient}" : "dicatat untuk {$recipient} [EMAIL GAGAL: {$emailError}]")
                . ". Portal BPN: {$portalUploadUrl}",
            'created_at' => now(),
        ]);

        try {
            $kpi = app(\App\Services\Shipment\WorkflowStepKpiService::class);
            $actorId = auth()->id() ? (string) auth()->id() : null;
            $kpi->startStep(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_08_BILLING_BPN',
                $actorId,
                $emailSent ? "Email billing dikirim ke {$recipient}, menunggu upload BPN." : "Info billing dicatat (email tertunda/gagal), menunggu upload BPN.",
                \App\Models\ShipmentStepLog::STATUS_WAITING_EXTERNAL
            );
        } catch (\Throwable) {
        }

        return back()->with($emailSent ? 'success' : 'warning', $sentNotice);
    }

    /**
     * Step 10 Tim Dok Drafter: Tandai tahapan Tim Dok (Drafter) selesai setelah penjaluran diterima.
     */
    public function completeDrafterStage(Request $request, string $id)
    {
        $shipment = Shipment::findOrFail($id);
        $actorId = auth()->id() ? (string) auth()->id() : null;

        try {
            $kpi = app(\App\Services\Shipment\WorkflowStepKpiService::class);
            $kpi->completeStep($shipment, \App\Models\ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_09_CHANNEL_RESPONSE', $actorId, 'Respon penjaluran dikonfirmasi.');
            $kpi->completeStep($shipment, \App\Models\ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_10_DONE', $actorId, 'Tahap Tim Dok Drafter ditandai Done.');
        } catch (\Throwable) {
        }

        \App\Models\ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DRAFTER_DONE',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'BILLING_PAID',
            'actor_id' => auth()->id(),
            'note' => trim((string) $request->input('notes', '')) ?: 'Proses Tim Dok (Drafter) selesai setelah penjaluran.',
            'created_at' => now(),
        ]);

        return back()->with('success', "Proses Tim Dok (Drafter) untuk {$shipment->project_no} ditandai Selesai (Done).");
    }

    /**
     * Step 11 Tim Dok Drafter: Pantau proses & upload dokumen tambahan / respon NPD ke sistem & CEISA.
     */
    public function uploadSupportingToCeisa(Request $request, string $id, \App\Services\Ceisa\CeisaDocumentService $ceisaDocService)
    {
        $shipment = Shipment::with('ceisaDocument')->findOrFail($id);
        $validated = $request->validate([
            'jenis_dokumen' => 'nullable|string|max:50',
            'seri_dokumen' => 'nullable|integer|min:1',
            'document_file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:15360',
            'push_to_ceisa' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $docSlot = strtoupper(trim((string) ($validated['jenis_dokumen'] ?? 'ETC')));
        if (!in_array($docSlot, ['PERIJINAN_LARTAS', 'COO_FORME', 'ETC', 'INVOICE', 'PACKING_LIST', 'BL_AWB'], true)) {
            $docSlot = 'ETC';
        }

        $doc = $this->workflowService->uploadDocument(
            $shipment,
            $docSlot,
            $request->file('document_file'),
            trim((string) ($validated['notes'] ?? '')) ?: 'Dokumen tambahan pemantauan pasca-penjaluran.'
        );

        $ceisaMsg = '';
        if ($request->boolean('push_to_ceisa', true) && $shipment->ceisaDocument && !(bool) config('ceisa.api.read_only', true)) {
            $diskPath = $this->workflowService->resolveDiskFilePath($doc->file_path);
            if ($diskPath && file_exists($diskPath)) {
                try {
                    $res = $ceisaDocService->uploadSupportingDocument(
                        $shipment->ceisaDocument,
                        (int) ($validated['seri_dokumen'] ?? 1),
                        $diskPath
                    );
                    $ceisaMsg = ($res['success'] ?? false)
                        ? ' Berkas juga berhasil di-push ke CEISA (/file/dokumen).'
                        : ' Disimpan lokal (CEISA info: ' . ($res['message'] ?? 'pending') . ').';
                } catch (\Throwable $e) {
                    $ceisaMsg = ' Disimpan lokal (push CEISA gagal: ' . $e->getMessage() . ').';
                }
            }
        }

        try {
            $kpi = app(\App\Services\Shipment\WorkflowStepKpiService::class);
            $actorId = auth()->id() ? (string) auth()->id() : null;
            $kpi->completeStep(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_11_MONITOR_DOCS',
                $actorId,
                "Dokumen tambahan [{$docSlot}] diunggah." . $ceisaMsg,
                false
            );
            $kpi->incrementRevision($shipment, \App\Models\ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_11_MONITOR_DOCS', null, $actorId, false);
        } catch (\Throwable) {
        }

        return back()->with('success', "Dokumen tambahan [{$doc->nama_file}] berhasil diunggah." . $ceisaMsg);
    }
}
