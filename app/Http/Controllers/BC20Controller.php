<?php

namespace App\Http\Controllers;

use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\Shipment;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\CeisaPayloadSerializer;
use App\Services\Ceisa\DocumentBC20Service;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;

class BC20Controller extends Controller implements HasMiddleware
{
    protected CeisaDocumentService $documentService;
    protected \App\Services\Ceisa\CeisaKursService $kursService;
    protected \App\Services\Shipment\ShipmentWorkflowService $workflowService;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:document.view', only: ['index', 'show', 'exportJson']),
            new Middleware('permission:document.create', only: ['create', 'store', 'cloneDraft']),
            new Middleware('permission:document.create|document.edit|document.delete', only: ['destroy']),
            new Middleware('permission:document.edit|document.edit_after_ceisa', only: ['edit', 'update', 'uploadWizardDocument', 'uploadWizardBundle', 'resyncExtraction', 'complianceCheck']),
            new Middleware('permission:document.edit_after_ceisa', only: ['reopenDraft']),
            new Middleware('permission:ceisa.submit', only: ['submit', 'retrySubmit', 'checkSchema', 'checkStatus', 'fetchResponse']),
        ];
    }

    /**
     * Pastikan dokumen yang diakses benar-benar berjenis BC 2.0 (kode 20).
     */
    protected function ensureBc20(CeisaDocument $bc20): void
    {
        if ((string) $bc20->jenis_dokumen !== '20') {
            abort(404, 'Dokumen BC 2.0 tidak ditemukan.');
        }
    }

    public function __construct(
        CeisaDocumentService $documentService,
        \App\Services\Ceisa\CeisaKursService $kursService,
        \App\Services\Shipment\ShipmentWorkflowService $workflowService
    ) {
        $this->documentService = $documentService;
        $this->kursService = $kursService;
        $this->workflowService = $workflowService;
    }

    /**
     * Hapus dokumen BC 2.0 berstatus DRAFT beserta proyek & aset file dokumen terkait.
     */
    public function destroy(Request $request, CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);

        try {
            $result = $this->workflowService->deleteDraftCeisaDocumentAndAssets($bc20, true);
        } catch (\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
            }
            return redirect()->back()->with('error', $e->getMessage());
        }

        $label = $result['project_no'] ?? ($result['nomor_aju'] ?? $bc20->nomor_aju);
        $msg = "Draft BC 2.0 ({$label}) dan {$result['deleted_files']} aset file dokumen berhasil dihapus permanen.";

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => $msg, 'data' => $result]);
        }

        return redirect()->route('bc20.index')->with('success', $msg);
    }

    public function index(Request $request)
    {
        // Sinkronkan hanya jika benar-benar ada proyek shipment impor yang belum memiliki dokumen CEISA
        $hasUnlinked = \App\Models\Shipment::where(function ($q) {
            $q->whereIn('jenis_layanan', ['IMPORT_BC20', 'IMPORT', 'IMPOR'])
                ->orWhereNull('jenis_layanan');
        })->whereNull('ceisa_document_id')->exists();

        if ($hasUnlinked) {
            $unlinkedShipments = \App\Models\Shipment::where(function ($q) {
                $q->whereIn('jenis_layanan', ['IMPORT_BC20', 'IMPORT', 'IMPOR'])
                    ->orWhereNull('jenis_layanan');
            })->whereNull('ceisa_document_id')->latest()->take(25)->get();

            foreach ($unlinkedShipments as $shp) {
                try {
                    $this->workflowService->generateCeisaDocFromShipment($shp);
                } catch (\Throwable $e) {
                    // Abaikan jika berkas shipment belum lengkap, query tetap berjalan
                }
            }
        }

        $query = CeisaDocument::where('jenis_dokumen', '20');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('nomor_aju', 'like', "%{$search}%")
                    ->orWhere('nomor_daftar', 'like', "%{$search}%")
                    ->orWhere('nama_mitra_luar_negeri', 'like', "%{$search}%")
                    ->orWhere('nama_perusahaan_lokal', 'like', "%{$search}%")
                    ->orWhere('kode_billing', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('jalur')) {
            $query->where('jalur', strtoupper((string) $request->jalur));
        }

        // Hitung statistik Lartas produk & dokumen dengan 1 batch lookup (hindari N+1 query)
        $statsRows = CeisaDocument::where('jenis_dokumen', '20')->get(['id', 'raw_payload']);
        CeisaDocument::preloadLartasCache($statsRows);

        $lartasDocsCount = 0;
        $lartasProductsCount = 0;
        $nonLartasDocsCount = 0;

        foreach ($statsRows as $statDoc) {
            $info = $statDoc->lartas_info;
            if ($info['has_lartas']) {
                $lartasDocsCount++;
                $lartasProductsCount += $info['lartas_count'];
            } else {
                $nonLartasDocsCount++;
            }
        }

        $filterLartas = $request->lartas;
        if ($filterLartas === 'yes' || $filterLartas === '1' || $filterLartas === 'no' || $filterLartas === '0') {
            $wantLartas = ($filterLartas === 'yes' || $filterLartas === '1');
            $filtered = $query->with([
                'shipment',
                'shipment.client',
            ])->latest()->get();
            CeisaDocument::preloadLartasCache($filtered);
            $filtered = $filtered->filter(fn ($d) => $wantLartas ? $d->lartas_info['has_lartas'] : !$d->lartas_info['has_lartas'])->values();

            $page = \Illuminate\Pagination\Paginator::resolveCurrentPage() ?: 1;
            $perPage = 10;
            $currentPageItems = $filtered->slice(($page - 1) * $perPage, $perPage)->values();
            $documents = new \Illuminate\Pagination\LengthAwarePaginator(
                $currentPageItems,
                $filtered->count(),
                $perPage,
                $page,
                ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(), 'query' => $request->query()]
            );
        } else {
            $documents = $query->with([
                'shipment',
                'shipment.client',
            ])
                ->latest()
                ->paginate(10)
                ->withQueryString();
            CeisaDocument::preloadLartasCache($documents->getCollection());
        }

        // Konsolidasi 4 statistik status dalam 1 query agregasi SQL
        $kpiRow = CeisaDocument::where('jenis_dokumen', '20')
            ->selectRaw("
                COUNT(*) as total_count,
                SUM(CASE WHEN status = 'DRAFT' THEN 1 ELSE 0 END) as draft_count,
                SUM(CASE WHEN status = 'BILLING' THEN 1 ELSE 0 END) as billing_count,
                SUM(CASE WHEN status = 'SPPB' THEN 1 ELSE 0 END) as sppb_count
            ")
            ->first();

        $stats = [
            'total' => (int) ($kpiRow->total_count ?? 0),
            'draft' => (int) ($kpiRow->draft_count ?? 0),
            'billing' => (int) ($kpiRow->billing_count ?? 0),
            'sppb' => (int) ($kpiRow->sppb_count ?? 0),
            'lartas_docs' => $lartasDocsCount,
            'lartas_products' => $lartasProductsCount,
            'non_lartas_docs' => $nonLartasDocsCount,
        ];

        $clients = \App\Models\Client::orderBy('name')->get();
        $vendors = \App\Models\ShippingVendor::orderBy('name')->get();

        return view('bc20.index', compact('documents', 'stats', 'clients', 'vendors'));
    }

    public function create(Request $request)
    {
        $defaultNomorAju = DocumentBC20Service::generateNomorAju();
        $kantorList = \App\Models\CeisaReference::options('kantor_pabean') ?: config('ceisa.kantor_pabean', []);
        $refOptions = $this->buildReferenceOptions();

        $shipments = \App\Models\Shipment::with(['client', 'items'])
            ->where('jenis_layanan', 'IMPORT_BC20')
            ->latest()
            ->take(20)
            ->get();

        $selectedShipment = null;
        if ($request->filled('shipment_id')) {
            $selectedShipment = \App\Models\Shipment::with(['client', 'items'])->find($request->shipment_id);
        }

        $activeValuta = $selectedShipment->currency ?? 'USD';
        $activeKurs = $this->kursService->getActiveKurs($activeValuta);

        $clients = \App\Models\Client::orderBy('name')->get();
        $vendors = \App\Models\ShippingVendor::orderBy('name')->get();

        return view('bc20.create', compact('defaultNomorAju', 'kantorList', 'shipments', 'selectedShipment', 'activeKurs', 'clients', 'vendors', 'refOptions'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'shipment_id' => 'nullable|uuid|exists:shipments,id',
            'kode_kantor' => 'required|string|max:10',
            'ndbm_kurs' => 'required|numeric|gt:0',
            'kode_valuta' => 'required|string|max:5',
            'fob' => 'required|numeric|min:0',
            'freight' => 'required|numeric|min:0',
            'asuransi' => 'required|numeric|min:0',
            'bruto' => 'required|numeric|gt:0|gte:netto',
            'netto' => 'required|numeric|gt:0',
            'supplier_nama' => 'required|string|max:255',
            'supplier_negara' => 'required|string|max:5',
            'supplier_alamat' => 'nullable|string|max:500',
            'importir_nama' => 'nullable|string|max:255',
            'importir_npwp' => 'nullable|string|max:30',
            'invoice_no' => 'required|string|max:100',
            'invoice_date' => 'required|date',
            'bl_no' => 'nullable|string|max:100',
            'bl_date' => 'nullable|date',
            'pl_no' => 'nullable|string|max:100',
            'pl_date' => 'nullable|date',
            'nama_sarana_pengangkut' => 'required|string|max:255',
            'cara_angkut' => 'nullable|string|max:5',
            'pelabuhan_muat' => 'required|string|max:10',
            'pelabuhan_bongkar' => 'required|string|max:10',
            'nomor_kontainer' => 'nullable|string|max:100',
            'ukuran_kontainer' => 'nullable|string|max:10',
            'jumlah_kemasan' => 'nullable|integer|min:1',
            'kode_kemasan' => 'nullable|string|max:10',
            'nomor_bc11' => 'nullable|string|max:50',
            'tanggal_bc11' => 'nullable|date',
            'pos_bc11' => 'nullable|string|max:20',
            'subpos_bc11' => 'nullable|string|max:20',
            'kode_tps' => 'nullable|string|max:20',
            'tanggal_tiba' => 'nullable|date',
            'barang' => 'required|array|min:1',
        ]);

        $nomorAju = DocumentBC20Service::generateNomorAju($validated['kode_kantor']);
        $validated['nomor_aju'] = $nomorAju;

        // Susun Payload CEISA
        $payload = DocumentBC20Service::buildPayload($validated);

        $cif = $payload['header']['cif'];
        $cifRupiah = $payload['header']['cifRupiah'];
        $kantorName = (\App\Models\CeisaReference::options('kantor_pabean')[$validated['kode_kantor']] ?? null)
            ?? config('ceisa.kantor_pabean.' . $validated['kode_kantor'], 'KPU Tanjung Priok');
        $totalKemasan = (int) collect($payload['kemasan'] ?? [])->sum('jumlahKemasan') ?: (int) ($validated['jumlah_kemasan'] ?? 1);
        $totalKontainer = count($payload['kontainer'] ?? []);
        $totalPungutan = (float) ($payload['header']['totalPungutan'] ?? 0);

        $doc = CeisaDocument::create([
            'nomor_aju' => $nomorAju,
            'jenis_dokumen' => '20',
            'kode_kantor' => $validated['kode_kantor'],
            'nama_kantor' => $kantorName,
            'status' => 'DRAFT',
            'status_description' => 'Draft dokumen pabean BC 2.0 (PIB) siap diajukan ke CEISA 4.0 DJBC.',
            'kode_valuta' => $validated['kode_valuta'],
            'ndbm_kurs' => $validated['ndbm_kurs'],
            'total_nilai' => $cif,
            'total_nilai_idr' => $cifRupiah,
            'total_bruto' => $validated['bruto'],
            'total_netto' => $validated['netto'],
            'total_kemasan' => $totalKemasan,
            'total_kontainer' => $totalKontainer,
            'total_barang' => count($payload['barang'] ?? $validated['barang']),
            'total_billing' => $totalPungutan,
            'nama_perusahaan_lokal' => $payload['entitas'][0]['namaEntitas'] ?? config('ceisa.company.name'),
            'npwp_perusahaan_lokal' => $payload['entitas'][0]['nomorIdentitas'] ?? config('ceisa.company.npwp'),
            'nama_mitra_luar_negeri' => $validated['supplier_nama'],
            'negara_mitra_luar_negeri' => $validated['supplier_negara'],
            'nomor_bc11' => $validated['nomor_bc11'] ?? null,
            'tanggal_bc11' => $validated['tanggal_bc11'] ?? null,
            'pos_bc11' => $validated['pos_bc11'] ?? null,
            'subpos_bc11' => $validated['subpos_bc11'] ?? null,
            'kode_tps' => $validated['kode_tps'] ?? null,
            'tanggal_tiba' => $validated['tanggal_tiba'] ?? null,
            'raw_payload' => $payload,
        ]);

        if (!empty($validated['shipment_id'])) {
            $shipment = \App\Models\Shipment::find($validated['shipment_id']);
            if ($shipment) {
                $shipment->update([
                    'ceisa_document_id' => $doc->id,
                    'status_tahap' => 'DRAFT_REVIEW',
                ]);
            }
        }

        return redirect()->route('bc20.show', $doc->id)
            ->with('success', "Dokumen BC 2.0 (PIB) berhasil dibuat dengan Nomor Aju: {$nomorAju}");
    }

    public function checkSchema(CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);
        try {
            $result = $this->documentService->checkSchema($bc20);
            $isValid = ($result['success'] ?? false) && (($result['data']['status'] ?? '') !== 'error');
            $msg = $result['data']['message'] ?? ($result['data']['error'] ?? ($result['message'] ?? ($isValid ? 'JSON Schema Valid dan sesuai spesifikasi CEISA 4.0 DJBC' : 'Validasi skema gagal')));

            $bc20->update([
                'is_schema_valid' => $isValid,
                'schema_validation_message' => $msg,
            ]);

            if ($isValid) {
                return back()->with('success', 'Pre-Check Berhasil: ' . $msg);
            } else {
                return back()->with('error', 'Pre-Check Gagal: ' . $msg);
            }
        } catch (\Throwable $e) {
            $bc20->update([
                'is_schema_valid' => false,
                'schema_validation_message' => $e->getMessage(),
            ]);
            return back()->with('error', 'Pre-Check Gagal: ' . $e->getMessage());
        }
    }

    public function show(CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);
        $bc20->load(['logs', 'versions']);
        $shipment = $bc20->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc20);
        $shipment->load([
            'client',
            'shippingVendor',
            'documents.verifier',
            'items.customsDocuments.verifier',
            'itemCustomsDocuments.verifier',
            'itemCustomsDocuments.item',
            'ceisaDocument.logs',
            'invoice'
        ]);

        $completionRate = $shipment->document_completion_rate;
        $threeWay = $shipment->three_way_matching;
        $taxes = $shipment->estimated_taxes;
        $payload = $bc20->raw_payload ?? [];
        $compliance = DocumentBC20Service::validateCompliance($payload);
        $serializedCeisaPayload = CeisaPayloadSerializer::serialize($payload, '20');
        $officialSchemaValidation = CeisaPayloadSerializer::validateOfficialSchema($serializedCeisaPayload, '20');

        $latestFailedLog = $bc20->logs->firstWhere('is_success', false);
        $errorDiagnosis = ($latestFailedLog || in_array(strtoupper((string) $bc20->status), ['REJECT', 'SUBMISSION_PENDING_RETRY'], true))
            ? CeisaDocumentService::diagnoseApiError(
                $latestFailedLog?->status_code,
                $latestFailedLog?->response_body ?? $bc20->last_response,
                $bc20->status
            )
            : null;

        $isBillingLocked = $bc20->isBillingLocked();
        $isFromCeisaPull = $bc20->isFromCeisaPull();
        $canEditData = $bc20->canEditData();
        $canSubmitCeisa = $bc20->canSubmitCeisa();

        return view('bc20.show', compact(
            'bc20',
            'shipment',
            'completionRate',
            'threeWay',
            'taxes',
            'compliance',
            'serializedCeisaPayload',
            'officialSchemaValidation',
            'errorDiagnosis',
            'isBillingLocked',
            'isFromCeisaPull',
            'canEditData',
            'canSubmitCeisa'
        ));
    }

    public function submit(CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);
        if (!$bc20->canSubmitCeisa()) {
            return back()->with('error', "Dokumen tidak dapat disubmit ulang ke CEISA karena Kode Billing / SPPB resmi telah diterbitkan oleh DJBC.");
        }

        try {
            $result = $this->documentService->submit($bc20);
            if (!($result['success'] ?? false)) {
                return back()->with('error', $result['message'] ?? 'Pengiriman ke CEISA dibatalkan/diblokir.');
            }

            return back()->with('success', 'Dokumen berhasil dikirim ke gateway CEISA 4.0 DJBC!');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal kirim ke CEISA: ' . $e->getMessage());
        }
    }

    /**
     * Pengiriman ulang (Retry) yang aman untuk dokumen BC 2.0 berstatus SUBMISSION_PENDING_RETRY, REJECT, atau DRAFT.
     * Menolak keras jika dokumen sudah SUBMITTED/SPPB/BILLING untuk mencegah duplikasi transaksi.
     */
    public function retrySubmit(Request $request, CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);

        $currentStatus = strtoupper((string) $bc20->status);
        $retryableStatuses = ['SUBMISSION_PENDING_RETRY', 'REJECT', 'DRAFT', 'SIAP_KIRIM'];
        if (!in_array($currentStatus, $retryableStatuses, true) || $bc20->isBillingLocked()) {
            $msg = "Retry diblokir untuk mencegah transaksi ganda: status dokumen saat ini adalah {$currentStatus}.";
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 409);
            }
            return back()->with('error', $msg);
        }

        try {
            $result = $this->documentService->submit($bc20);
            $ok = (bool) ($result['success'] ?? false);
            $msg = $ok
                ? "Kirim ulang (Retry) BC 2.0 ({$bc20->nomor_aju}) ke CEISA 4.0 berhasil!"
                : ($result['message'] ?? 'Kirim ulang (Retry) gagal.');

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => $ok,
                    'message' => $msg,
                    'status' => $bc20->fresh()->status,
                    'data' => $result['data'] ?? [],
                ], $ok ? 200 : ((int) ($result['status_code'] ?? 502) ?: 502));
            }

            return back()->with($ok ? 'success' : 'error', $msg);
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Gagal retry kirim ke CEISA: ' . $e->getMessage()], 500);
            }
            return back()->with('error', 'Gagal retry kirim ke CEISA: ' . $e->getMessage());
        }
    }

    public function checkStatus(CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);
        try {
            $result = $this->documentService->checkStatus($bc20);
            if (!($result['success'] ?? false)) {
                return back()->with('error', $result['message'] ?? 'Gagal cek status dari server CEISA 4.0.');
            }
            return back()->with('success', 'Status dokumen berhasil diperbarui dari server CEISA 4.0!');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal cek status: ' . $e->getMessage());
        }
    }

    public function fetchResponse(CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);
        try {
            $result = $this->documentService->fetchResponse($bc20);
            if (!($result['success'] ?? false)) {
                return back()->with('error', $result['message'] ?? 'Gagal menarik respon dari CEISA 4.0.');
            }
            return back()->with('success', 'Respon resmi (Billing / SPPB) berhasil diunduh dari CEISA 4.0!');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal ambil respon: ' . $e->getMessage());
        }
    }

    /**
     * Tampilan form edit 9 tahap (PIB BC 2.0) dengan Live Split-Screen Document Preview
     * Hak Akses:
     * - Status DRAFT: document.edit atau document.edit_after_ceisa
     * - Status setelah kirim CEISA: document.edit_after_ceisa
     */
    public function edit(CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);
        $isBillingLocked = $bc20->isBillingLocked();
        $isFromCeisaPull = $bc20->isFromCeisaPull();
        $canEditData = $bc20->canEditData();
        $canSubmitCeisa = $bc20->canSubmitCeisa();
        $isReadOnly = !$canEditData;
        $isDraft = ($bc20->status === 'DRAFT');

        $user = auth()->user();
        if ($canEditData && $user) {
            if ($isDraft) {
                if (!$user->isSuperAdmin() && !$user->hasAnyPermission(['document.edit', 'document.edit_after_ceisa'])) {
                    abort(403, 'Akses Ditolak: Anda memerlukan hak akses izin "document.edit" untuk mengubah draft dokumen ini.');
                }
            } else {
                if (!$user->isSuperAdmin() && !$user->hasPermission('document.edit_after_ceisa') && !$isFromCeisaPull) {
                    abort(403, 'Dokumen telah diajukan ke CEISA 4.0. Anda memerlukan hak akses izin "document.edit_after_ceisa" untuk merevisi data dokumen yang sudah terkirim.');
                }
            }
        }

        $kantorList = \App\Models\CeisaReference::options('kantor_pabean') ?: config('ceisa.kantor_pabean', []);
        $activeValuta = $bc20->kode_valuta ?? 'USD';
        $activeKurs = $this->kursService->getActiveKurs($activeValuta);
        $payload = $bc20->raw_payload ?? [];
        $header = $payload['header'] ?? [];
        $barangList = $payload['barang'] ?? [];

        $shipment = $bc20->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc20);
        $shipment->load(['documents', 'items', 'client']);

        $refOptions = $this->buildReferenceOptions();
        [$previewFiles, $dokumenList] = $this->buildPreviewAndLinkedDocs($shipment, $payload);
        $wizardState = $this->buildInitialWizardState($bc20, $payload, $header, $barangList, $dokumenList, $shipment);
        $initialCompliance = DocumentBC20Service::validateCompliance($payload);
        $aiOptions = $this->buildWizardAiOptions();

        return view('bc20.edit', compact(
            'bc20',
            'kantorList',
            'activeKurs',
            'payload',
            'header',
            'barangList',
            'shipment',
            'isDraft',
            'isBillingLocked',
            'isFromCeisaPull',
            'canEditData',
            'canSubmitCeisa',
            'isReadOnly',
            'refOptions',
            'previewFiles',
            'wizardState',
            'initialCompliance',
            'aiOptions'
        ));
    }

    /**
     * Simpan pembaruan data dokumen BC 2.0 (mendukung form klasik & payload 9 tahap JSON)
     */
    public function update(Request $request, CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);
        if (!$bc20->canEditData()) {
            $msg = "Dokumen BC 2.0 (Nomor Aju: {$bc20->nomor_aju}) telah berstatus Billing / Respon Resmi dan terkunci permanen untuk menjaga integritas data pabean.";
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            return redirect()->route('bc20.show', $bc20->id)->with('error', $msg);
        }

        $user = auth()->user();
        $isDraft = ($bc20->status === 'DRAFT');

        $wizardInput = $request->input('wizard_payload');
        if (is_string($wizardInput)) {
            $decoded = json_decode($wizardInput, true);
            $wizardInput = is_array($decoded) ? $decoded : null;
        }

        if (is_array($wizardInput)) {
            $inputData = $this->mergeWizardPayloadToBuildInput($wizardInput, $bc20);
            $barangArray = $inputData['barang'];
        } else {
            $validated = $request->validate([
                'kode_kantor' => 'required|string|max:10',
                'ndbm_kurs' => 'required|numeric|gt:0',
                'kode_valuta' => 'required|string|max:5',
                'fob' => 'required|numeric|min:0',
                'freight' => 'required|numeric|min:0',
                'asuransi' => 'required|numeric|min:0',
                'bruto' => 'required|numeric|gt:0|gte:netto',
                'netto' => 'required|numeric|gt:0',
                'supplier_nama' => 'required|string|max:255',
                'supplier_negara' => 'required|string|max:5',
                'invoice_no' => 'required|string|max:100',
                'invoice_date' => 'required|date',
                'nama_sarana_pengangkut' => 'required|string|max:255',
                'pelabuhan_muat' => 'required|string|max:10',
                'pelabuhan_bongkar' => 'required|string|max:10',
                'nomor_bc11' => 'nullable|string|max:50',
                'tanggal_bc11' => 'nullable|date',
                'pos_bc11' => 'nullable|string|max:20',
                'subpos_bc11' => 'nullable|string|max:20',
                'kode_tps' => 'nullable|string|max:20',
                'tanggal_tiba' => 'nullable|date',
                'barang' => 'required|array|min:1',
            ]);
            $inputData = $validated;
            $inputData['jumlah_kemasan'] = $request->input('jumlah_kemasan', $bc20->total_kemasan);
            $barangArray = $validated['barang'];
        }

        $inputData['nomor_aju'] = $bc20->nomor_aju;
        \App\Models\CeisaReference::syncFromData($inputData);

        // Susun Payload CEISA 9 Tahap
        $payload = DocumentBC20Service::buildPayload($inputData);
        $compliance = DocumentBC20Service::validateCompliance($payload);

        $cif = $payload['header']['cif'];
        $cifRupiah = $payload['header']['cifRupiah'];
        $kodeKantor = $inputData['kode_kantor'] ?? $bc20->kode_kantor;
        $kantorName = (\App\Models\CeisaReference::options('kantor_pabean')[$kodeKantor] ?? null)
            ?? config('ceisa.kantor_pabean.' . $kodeKantor, $bc20->nama_kantor);

        $desc = $isDraft
            ? 'Draft dokumen pabean BC 2.0 (PIB) diperbarui oleh ' . $user->name . '.'
            : 'Dokumen pabean BC 2.0 direvisi pasca-kirim CEISA oleh ' . $user->name . ' pada ' . now()->format('d/m/Y H:i') . '.';

        $totalKemasan = (int) (collect($payload['kemasan'] ?? [])->sum('jumlahKemasan') ?: ($inputData['jumlah_kemasan'] ?? $bc20->total_kemasan));
        $totalKontainer = count($payload['kontainer'] ?? []);
        $totalPungutan = (float) ($payload['header']['totalPungutan'] ?? $bc20->total_billing);

        $bc20->update([
            'kode_kantor' => $kodeKantor,
            'nama_kantor' => $kantorName,
            'status_description' => $desc,
            'kode_valuta' => $inputData['kode_valuta'] ?? $bc20->kode_valuta,
            'ndbm_kurs' => $inputData['ndbm_kurs'] ?? $bc20->ndbm_kurs,
            'total_nilai' => $cif,
            'total_nilai_idr' => $cifRupiah,
            'total_bruto' => $inputData['bruto'] ?? $bc20->total_bruto,
            'total_netto' => $inputData['netto'] ?? $bc20->total_netto,
            'total_kemasan' => $totalKemasan,
            'total_kontainer' => $totalKontainer,
            'total_barang' => count($payload['barang'] ?? $barangArray),
            'total_billing' => $totalPungutan,
            'nama_perusahaan_lokal' => $inputData['importir_nama'] ?? $bc20->nama_perusahaan_lokal,
            'npwp_perusahaan_lokal' => $inputData['importir_npwp'] ?? $bc20->npwp_perusahaan_lokal,
            'nama_mitra_luar_negeri' => $inputData['supplier_nama'] ?? $bc20->nama_mitra_luar_negeri,
            'negara_mitra_luar_negeri' => $inputData['supplier_negara'] ?? $bc20->negara_mitra_luar_negeri,
            'nomor_bc11' => $inputData['nomor_bc11'] ?? null,
            'tanggal_bc11' => !empty($inputData['tanggal_bc11']) ? $inputData['tanggal_bc11'] : null,
            'pos_bc11' => $inputData['pos_bc11'] ?? null,
            'subpos_bc11' => $inputData['subpos_bc11'] ?? null,
            'kode_tps' => $inputData['kode_tps'] ?? null,
            'tanggal_tiba' => !empty($inputData['tanggal_tiba']) ? $inputData['tanggal_tiba'] : null,
            'raw_payload' => $payload,
            'is_schema_valid' => false,
            'schema_validation_message' => 'Data diperbarui. Silakan lakukan validasi skema sebelum pengajuan CEISA.',
        ]);

        // Audit Trail ke CeisaApiLog
        CeisaApiLog::create([
            'nomor_aju' => $bc20->nomor_aju,
            'endpoint' => '/document/bc-20/update',
            'method' => 'PUT',
            'status_code' => 200,
            'request_header' => ['user_id' => $user->id, 'user_name' => $user->name],
            'request_body' => ['status' => $bc20->status, 'barang_count' => count($payload['barang'] ?? $barangArray)],
            'response_body' => ['message' => $desc],
            'duration_ms' => 0,
            'is_success' => true,
        ]);

        // Sinkronkan ke shipment jika ada relasi
        if ($bc20->shipment) {
            $bc20->shipment->update([
                'kode_valuta' => $inputData['kode_valuta'] ?? $bc20->kode_valuta,
                'ndbm_kurs' => $inputData['ndbm_kurs'] ?? $bc20->ndbm_kurs,
                'total_nilai_valuta' => $cif,
                'total_nilai_idr' => $cifRupiah,
                'total_bruto' => $inputData['bruto'] ?? $bc20->total_bruto,
                'total_netto' => $inputData['netto'] ?? $bc20->total_netto,
                'total_kemasan' => $totalKemasan,
                'total_kontainer' => $totalKontainer,
                'pelabuhan_muat' => $inputData['pelabuhan_muat'] ?? $bc20->shipment->pelabuhan_muat,
                'pelabuhan_bongkar' => $inputData['pelabuhan_bongkar'] ?? $bc20->shipment->pelabuhan_bongkar,
            ]);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Draft BC 2.0 ({$bc20->nomor_aju}) berhasil disimpan.",
                'pungutan' => $payload['pungutan'] ?? [],
                'header' => $payload['header'] ?? [],
                'compliance' => $compliance,
            ]);
        }

        return redirect()->route('bc20.show', $bc20->id)
            ->with('success', "Dokumen BC 2.0 (Nomor Aju: {$bc20->nomor_aju}) berhasil diperbarui!");
    }

    /**
     * Unggah PDF/Gambar langsung dari Wizard BC 2.0 (Tab Dokumen / Re-upload per baris / NOA / Freight)
     */
    public function uploadWizardDocument(Request $request, CeisaDocument $bc20, \App\Services\Shipment\DocumentExtractionService $extractionService)
    {
        $this->ensureBc20($bc20);
        $validated = $request->validate([
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,txt,csv|max:10240',
            'kode_dokumen' => 'nullable|string|max:10',
            'nomor_dokumen' => 'nullable|string|max:100',
            'tanggal_dokumen' => 'nullable|date',
            'purpose' => 'nullable|string|in:dokumen,noa,freight',
            'doc_index' => 'nullable|integer',
            'use_ai' => 'nullable',
            'ai_model' => 'nullable|string|max:100',
        ]);

        $shipment = $bc20->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc20);
        $kodeDok = $validated['kode_dokumen'] ?? '380';
        $purpose = $validated['purpose'] ?? 'dokumen';

        $slot = match ($kodeDok) {
            '380' => 'INVOICE',
            '705', '740' => 'BL_AWB',
            '217' => 'PACKING_LIST',
            '861' => 'COO_FORME',
            '430' => 'INSURANCE',
            default => 'PERIJINAN_LARTAS',
        };

        $notePrefix = match ($purpose) {
            'noa' => 'Notice of Arrival (NOA)',
            'freight' => 'Bukti Freight',
            default => "Lampiran CEISA 2.0 Kode {$kodeDok}",
        };

        $file = $request->file('file');
        $doc = $this->workflowService->uploadDocument(
            $shipment,
            $slot,
            $file,
            "{$notePrefix}: " . ($validated['nomor_dokumen'] ?? $file->getClientOriginalName())
        );

        $previewEntry = $this->formatPreviewFileEntry($shipment, $doc);
        $docEntry = [
            'kodeDokumen' => $kodeDok,
            'nomorDokumen' => ($validated['nomor_dokumen'] ?? null) ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            'tanggalDokumen' => ($validated['tanggal_dokumen'] ?? null) ?: date('Y-m-d'),
            'shipmentDocumentId' => $doc->id,
            'ecooStatus' => $kodeDok === '861' ? 'Valid / Linked' : '-',
            'linkedSeri' => '',
        ];

        $syncPayload = ['sync_data' => null, 'summary' => null];
        $aiUsed = false;
        $extractionMode = 'RULE_ENGINE_NO_AI';

        if ($purpose === 'dokumen') {
            $shipment->refresh();
            $filePaths = $this->getCurrentExtractionFilePaths($shipment);
            if (!empty($filePaths)) {
                $useAi = $request->boolean('use_ai', false) && ($this->buildWizardAiOptions()['configured'] ?? false);
                $aiModel = trim((string) $request->input('ai_model', '')) ?: null;
                try {
                    $extracted = $extractionService->extractFromDocuments($filePaths, $shipment->client_id, $aiModel, $useAi, 'IMPORT');
                    $syncPayload = $this->buildBc20WizardSyncPayload($extracted);
                    $aiUsed = (bool) ($extracted['ai_used'] ?? false);
                    $extractionMode = (string) ($extracted['extraction_mode'] ?? $extractionMode);

                    $dokNomor = $syncPayload['sync_data']['dokumen_nomor'] ?? [];
                    if (empty($validated['nomor_dokumen'])) {
                        if ($kodeDok === '380' && !empty($dokNomor['invoice'])) {
                            $docEntry['nomorDokumen'] = $dokNomor['invoice'];
                        } elseif ($kodeDok === '217' && !empty($dokNomor['packing_list'])) {
                            $docEntry['nomorDokumen'] = $dokNomor['packing_list'];
                        } elseif (in_array($kodeDok, ['704', '705', '740', '741'], true) && !empty($dokNomor['bl'])) {
                            $docEntry['nomorDokumen'] = $dokNomor['bl'];
                        } elseif ($kodeDok === '861' && !empty($dokNomor['coo'])) {
                            $docEntry['nomorDokumen'] = $dokNomor['coo'];
                        }
                    }
                    if (empty($validated['tanggal_dokumen'])) {
                        if ($kodeDok === '380' && !empty($dokNomor['tgl_invoice'])) {
                            $docEntry['tanggalDokumen'] = $dokNomor['tgl_invoice'];
                        } elseif ($kodeDok === '217' && !empty($dokNomor['tgl_packing_list'])) {
                            $docEntry['tanggalDokumen'] = $dokNomor['tgl_packing_list'];
                        } elseif (in_array($kodeDok, ['704', '705', '740', '741'], true) && !empty($dokNomor['tgl_bl'])) {
                            $docEntry['tanggalDokumen'] = $dokNomor['tgl_bl'];
                        } elseif ($kodeDok === '861' && !empty($dokNomor['tgl_coo'])) {
                            $docEntry['tanggalDokumen'] = $dokNomor['tgl_coo'];
                        }
                    }

                    $this->persistExtractedSyncToDocument($bc20, $shipment, $syncPayload['sync_data'], $extracted, null, $docEntry);
                } catch (\Throwable) {
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => $syncPayload['sync_data']
                ? 'Dokumen berhasil diunggah, dibaca ulang, dan disinkronkan ke form PIB.'
                : 'Dokumen berhasil diunggah dan siap dipreview.',
            'preview_file' => $previewEntry,
            'doc_index' => $request->has('doc_index') ? (int) $request->input('doc_index') : null,
            'doc_entry' => $docEntry,
            'sync_data' => $syncPayload['sync_data'],
            'summary' => $syncPayload['summary'],
            'ai_used' => $aiUsed,
            'extraction_mode' => $extractionMode,
        ]);
    }

    /**
     * Unggah bundle multi-file PDF / arsip ZIP dan otomatis deteksi jenis dokumen pabean
     */
    public function uploadWizardBundle(Request $request, CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);
        $validated = $request->validate([
            'bundle_files' => 'nullable|array',
            'bundle_files.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,zip,xlsx,xls,csv,txt|max:51200',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,zip,xlsx,xls,csv,txt|max:51200',
            'current_dokumen' => 'nullable|string',
            'use_ai' => 'nullable',
            'ai_model' => 'nullable|string|max:100',
        ]);
        $useAi = $request->boolean('use_ai', false);
        $aiModel = trim((string) $request->input('ai_model', '')) ?: null;

        $shipment = $bc20->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc20);
        $rawFiles = [];
        if ($request->hasFile('bundle_files')) {
            $rawFiles = $request->file('bundle_files');
        } elseif ($request->hasFile('file')) {
            $rawFiles = [$request->file('file')];
        }

        if (empty($rawFiles)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada berkas yang dipilih untuk diunggah.'], 422);
        }

        $filesToProcess = [];
        $tempDirs = [];
        try {
            foreach ($rawFiles as $rf) {
                $ext = strtolower($rf->getClientOriginalExtension());
                if ($ext === 'zip') {
                    $extracted = CeisaDocumentService::extractSafeBundleZip($rf, 'genie_wiz_');
                    if (!empty($extracted['temp_dir'])) {
                        $tempDirs[] = $extracted['temp_dir'];
                    }
                    foreach ($extracted['files'] as $subUploaded) {
                        $filesToProcess[] = $subUploaded;
                    }
                    continue;
                }
                $filesToProcess[] = $rf;
            }
        } catch (\Throwable $e) {
            foreach ($tempDirs as $dir) {
                if (is_dir($dir)) {
                    $filesIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
                    foreach ($filesIt as $f) {
                        $f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
                    }
                    @rmdir($dir);
                }
            }
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        if (empty($filesToProcess)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada berkas dokumen valid yang dapat diproses dari bundle.'], 422);
        }

        /** @var \App\Services\Shipment\DocumentExtractionService $extractionService */
        $extractionService = app(\App\Services\Shipment\DocumentExtractionService::class);

        $currentDokumen = json_decode($request->input('current_dokumen', '[]'), true) ?: [];
        $matchedRows = 0;
        $addedRows = 0;

        foreach ($filesToProcess as $file) {
            $origName = $file->getClientOriginalName();
            $text = $extractionService->extractTextFromFile($file);

            $classification = $this->classifyFileForCustoms($origName, $text, false);
            $kodeDok = $classification['kode_dokumen'];
            $slot = $classification['slot'];
            $nomorDok = $classification['nomor_dokumen'];
            $tglDok = $classification['tanggal_dokumen'];
            $label = $classification['label'];

            $doc = $this->workflowService->uploadDocument(
                $shipment,
                $slot,
                $file,
                "{$label}: {$nomorDok}"
            );

            // Cari apakah sudah ada baris dokumen di wizard dengan kodeDokumen sama DAN shipmentDocumentId masih kosong
            $matchedIdx = -1;
            foreach ($currentDokumen as $idx => $row) {
                if (($row['kodeDokumen'] ?? '') === $kodeDok && empty($row['shipmentDocumentId'])) {
                    $matchedIdx = $idx;
                    break;
                }
            }

            if ($matchedIdx !== -1) {
                // Tautkan berkas fisik ke baris yang ada (misal dari tarikan CEISA metadata)
                $currentDokumen[$matchedIdx]['shipmentDocumentId'] = $doc->id;
                if (empty($currentDokumen[$matchedIdx]['nomorDokumen']) || $currentDokumen[$matchedIdx]['nomorDokumen'] === '-') {
                    $currentDokumen[$matchedIdx]['nomorDokumen'] = $nomorDok;
                }
                if (empty($currentDokumen[$matchedIdx]['tanggalDokumen']) || $currentDokumen[$matchedIdx]['tanggalDokumen'] === '-') {
                    $currentDokumen[$matchedIdx]['tanggalDokumen'] = $tglDok;
                }
                if (in_array($kodeDok, ['860', '861'], true)) {
                    $currentDokumen[$matchedIdx]['ecooStatus'] = 'Valid / Linked';
                }
                $matchedRows++;
            } else {
                // Tambahkan baris baru
                $currentDokumen[] = [
                    'seriDokumen' => count($currentDokumen) + 1,
                    'kodeDokumen' => $kodeDok,
                    'nomorDokumen' => $nomorDok,
                    'tanggalDokumen' => $tglDok,
                    'shipmentDocumentId' => $doc->id,
                    'ecooStatus' => in_array($kodeDok, ['860', '861'], true) ? 'Valid / Linked' : '-',
                    'linkedSeri' => '',
                ];
                $addedRows++;
            }
        }

        // Hapus temp dirs
        foreach ($tempDirs as $dir) {
            if (is_dir($dir)) {
                $filesIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($filesIt as $f) {
                    $f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
                }
                @rmdir($dir);
            }
        }

        // Re-number seri
        foreach ($currentDokumen as $i => &$d) {
            $d['seriDokumen'] = $i + 1;
        }
        unset($d);

        // Jalankan ekstraksi otomatis terpadu agar form PIB BC 2.0 langsung terisi setelah upload bundle
        $syncPayload = ['sync_data' => null, 'summary' => null];
        $extracted = [];
        $aiUsed = false;
        $extractionMode = 'RULE_ENGINE_NO_AI';
        $aiWarning = null;
        $shipment->refresh();
        $filePaths = $this->getCurrentExtractionFilePaths($shipment);

        if (!empty($filePaths)) {
            $shouldTryAi = $useAi && ($this->buildWizardAiOptions()['configured'] ?? false);
            if ($useAi && !$shouldTryAi) {
                $aiWarning = 'Mode AI/Vision belum dikonfigurasi (API Key/Endpoint kosong), fallback ke Rule Engine.';
            }
            try {
                $extracted = $extractionService->extractFromDocuments($filePaths, $shipment->client_id, $aiModel, $shouldTryAi, 'IMPORT');
                $syncPayload = $this->buildBc20WizardSyncPayload($extracted);
                $aiUsed = (bool) ($extracted['ai_used'] ?? false);
                $extractionMode = (string) ($extracted['extraction_mode'] ?? $extractionMode);
            } catch (\Throwable $e) {
                if ($shouldTryAi) {
                    $aiWarning = 'Ekstraksi AI gagal (' . $e->getMessage() . '), fallback ke Rule Engine.';
                    try {
                        $extracted = $extractionService->extractFromDocuments($filePaths, $shipment->client_id, null, false, 'IMPORT');
                        $syncPayload = $this->buildBc20WizardSyncPayload($extracted);
                        $extractionMode = (string) ($extracted['extraction_mode'] ?? $extractionMode);
                    } catch (\Throwable) {
                    }
                }
            }
        }

        $this->persistExtractedSyncToDocument($bc20, $shipment, $syncPayload['sync_data'] ?? [], $extracted, $currentDokumen);
        $freshDocs = $bc20->fresh()?->raw_payload['dokumen'] ?? $currentDokumen;
        $currentDokumen = is_array($freshDocs) && !empty($freshDocs) ? array_values($freshDocs) : $currentDokumen;

        // Ambil semua preview files yang aktif
        $allPreviewFiles = $shipment->documents()
            ->get()
            ->filter(fn($d) => !empty($d->file_path) && $this->resolveDocumentDisk($d->file_path) !== null)
            ->sortByDesc(fn($d) => ($d->is_current ? 1 : 0) . '_' . optional($d->created_at)->timestamp)
            ->map(fn($d) => $this->formatPreviewFileEntry($shipment, $d))
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'message' => "Bundle berhasil diproses! " . count($filesToProcess) . " berkas fisik diunggah ({$matchedRows} ditautkan ke metadata, {$addedRows} baris baru)" . ($aiUsed ? ' [AI/Vision Aktif].' : '.'),
            'preview_files' => $allPreviewFiles,
            'dokumen' => $currentDokumen,
            'detected_count' => count($filesToProcess),
            'sync_data' => $syncPayload['sync_data'],
            'summary' => $syncPayload['summary'],
            'ai_used' => $aiUsed,
            'extraction_mode' => $extractionMode,
            'ai_warning' => $aiWarning,
        ]);
    }

    /**
     * Klasifikasi otomatis file dokumen pabean sesuai referensi CeisaReference 'dokumen'.
     */
    protected function classifyFileForCustoms(string $originalName, string $sampleText = '', bool $isExport = false): array
    {
        $upperName = strtoupper($originalName);
        $normalizedName = strtoupper(trim((string) preg_replace('/[_\-.]+/', ' ', pathinfo($originalName, PATHINFO_FILENAME))));
        $upperText = strtoupper(substr($sampleText, 0, 4000));
        $combined = $normalizedName . ' ' . $upperText;

        if (preg_match('/\b(COMMERCIAL\s+INVOICE|PROFORMA\s+INVOICE|INVOICE|INV|FAKTUR)\b/i', $combined) || preg_match('/(?:^|_)INV(?:OICE)?(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '380';
            $slot = 'INVOICE';
            $label = 'Commercial Invoice';
        } elseif (preg_match('/\b(PACKING\s+LIST|WEIGHT\s+LIST|PACKING|PKL|P\/L)\b/i', $combined) || preg_match('/(?:^|_)PL(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '217';
            $slot = 'PACKING_LIST';
            $label = 'Packing List';
        } elseif (preg_match('/\b(MASTER\s+AIR\s+WAYBILL|MASTER\s+AWB|MAWB)\b/i', $combined)) {
            $kode = '741';
            $slot = 'BL_AWB';
            $label = 'Master Air Waybill (MAWB)';
        } elseif (preg_match('/\b(HOUSE\s+AIR\s+WAYBILL|HOUSE\s+AWB|AIR\s+WAYBILL|HAWB|AWB)\b/i', $combined) || preg_match('/(?:^|_)(?:MAWB|HAWB|AWB)(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '740';
            $slot = 'BL_AWB';
            $label = 'Air Waybill (AWB)';
        } elseif (preg_match('/\b(MASTER\s+BILL\s+OF\s+LADING|MASTER\s+B\/L|MASTER\s+BL|MBL)\b/i', $combined)) {
            $kode = '704';
            $slot = 'BL_AWB';
            $label = 'Master Bill of Lading';
        } elseif (preg_match('/\b(BILL\s+OF\s+LADING|OCEAN\s+B\/L|HOUSE\s+B\/L|HOUSE\s+BL|HBL|B\/L)\b/i', $combined) || preg_match('/(?:^|_)BL(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '705';
            $slot = 'BL_AWB';
            $label = 'Bill of Lading (B/L)';
        } elseif (preg_match('/\b(BOOKING\s+CONFIRMATION|SHIPPING\s+INSTRUCTION|BOOKING|S\/I)\b/i', $combined)) {
            $kode = $isExport ? '705' : '740';
            $slot = 'BL_AWB';
            $label = $isExport ? 'Booking Confirmation (B/L)' : 'Delivery Order / Booking';
        } elseif (preg_match('/\b(E-?COO|E-?CO|ELECTRONIC\s+CERTIFICATE\s+OF\s+ORIGIN)\b/i', $combined)) {
            $kode = '861';
            $slot = 'COO_FORME';
            $label = 'Certificate of Origin (e-COO / Form SKA)';
        } elseif (preg_match('/\b(CERTIFICATE\s+OF\s+ORIGIN|COO|SKA|ACFTA|ATIGA|FORM[\s_\-]*[ED]|FORM[\s_\-]*AK|FORM[\s_\-]*AI)\b/i', $combined) || preg_match('/(?:^|[^A-Z0-9])(?:COO|SKA|FORME|FE|FD)(?:[^A-Z0-9]|$)/i', $upperName)) {
            $kode = '861';
            $slot = 'COO_FORME';
            $label = 'Certificate of Origin (COO / SKA)';
        } elseif (preg_match('/\b(LAPORAN\s+SURVEYOR|SURVEYOR\s+REPORT)\b/i', $combined) || preg_match('/(?:^|_)LS(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '814';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Laporan Surveyor (LS)';
        } elseif (preg_match('/\b(PERSETUJUAN\s+IMPOR|PI\s+KEMENDAG|SURAT\s+PI)\b/i', $combined) || preg_match('/(?:^|_)PI(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '810';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Persetujuan Impor (PI/PE)';
        } elseif (preg_match('/\b(BPOM|SKI\s+BPOM)\b/i', $combined)) {
            $kode = '852';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Surat Persetujuan BPOM / SKI';
        } elseif (preg_match('/\b(POSTEL|SDPPI|KOMINFO|KEMENKES|ALAT\s+KESEHATAN)\b/i', $combined)) {
            $kode = '853';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Rekomendasi / Izin Teknis';
        } elseif (preg_match('/\b(PHYTOSANITARY)\b/i', $combined)) {
            $kode = '862';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Phytosanitary Certificate';
        } elseif (preg_match('/\b(HEALTH\s+CERTIFICATE)\b/i', $combined)) {
            $kode = '951';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Health Certificate';
        } elseif (preg_match('/\b(KARANTINA|QUARANTINE)\b/i', $combined)) {
            $kode = '831';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Sertifikat Karantina';
        } elseif (preg_match('/\b(LETTER\s+OF\s+CREDIT|L\/C)\b/i', $combined)) {
            $kode = '465';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Letter of Credit (L/C)';
        } elseif (preg_match('/\b(INSURANCE|ASURANSI|POLIS|MARINE\s+CARGO)\b/i', $combined)) {
            $kode = '999';
            $slot = 'INSURANCE';
            $label = 'Polis Asuransi Kargo';
        } else {
            $kode = '999';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Dokumen Pelengkap';
        }

        // Deteksi nomor dokumen (utamakan label spesifik dokumen sebelum pola umum)
        $nomor = null;
        if (preg_match('/(?:INVOICE\s*NO\.?|INV\s*NO\.?|COMMERCIAL\s+INVOICE\s*NO\.?|PACKING\s*LIST\s*NO\.?|P\/?L\s*NO\.?|PACKING\s*NO\.?|B\/?L\s*NO\.?|BL#|AWB\s*NO\.?|MAWB\s*NO\.?|HAWB\s*NO\.?|COO\s*NO\.?|SKA\s*NO\.?|CERTIFICATE\s+NO\.?|REFERENCE\s+NO\.?|REF\.?\s*NO\.?|FORM\s+[A-Z]+\s+NO\.?|DOCUMENT\s*NO\.?)[\s:#\-]+([A-Z0-9\-\/]{4,30})/i', $upperText, $m)) {
            $cand = trim($m[1]);
            if (!preg_match('/^(?:DATE|OF|ISSUED|NUMBER|NO)$/i', $cand)) {
                $nomor = $cand;
            }
        } elseif (preg_match('/(?:^|\n)\s*NOMOR[\s:#\-]+([A-Z0-9\-\/]{4,30})/i', $upperText, $m)) {
            $nomor = trim($m[1]);
        }

        if ($kode === '861') {
            $cooMeta = app(\App\Services\Shipment\DocumentExtractionService::class)->extractCooMetadata($sampleText, [$originalName]);
            if (!empty($cooMeta['coo_number'])) {
                $nomor = $cooMeta['coo_number'];
            }
            if (!empty($cooMeta['coo_date'])) {
                $tanggal = $cooMeta['coo_date'];
            }
        }

        if (!$nomor) {
            $baseName = pathinfo($originalName, PATHINFO_FILENAME);
            $cleanName = preg_replace('/^(INVOICE|INV|PACKING_LIST|PACKING|PKL|PL|BL|AWB|MAWB|HAWB|COO|FORME|SKA|FE|FD|INSURANCE|DOC)[_\-\s]*/i', '', $baseName);
            $nomor = !empty($cleanName) && strlen($cleanName) >= 3 ? strtoupper($cleanName) : strtoupper($baseName);
        }

        // Deteksi tanggal dokumen (mendukung semua tahun & format umum)
        if (!isset($tanggal) || $tanggal === null) {
            if (preg_match('/\b((?:19|20)[0-9]{2})[-_\.\/](0[1-9]|1[0-2])[-_\.\/](0[1-9]|[12][0-9]|3[01])\b/', $combined, $m)) {
                $tanggal = "{$m[1]}-{$m[2]}-{$m[3]}";
            } elseif (preg_match('/\b(0[1-9]|[12][0-9]|3[01])[-_\.\/](0[1-9]|1[0-2])[-_\.\/]((?:19|20)[0-9]{2})\b/', $combined, $m)) {
                $tanggal = "{$m[3]}-{$m[2]}-{$m[1]}";
            } elseif (preg_match('/\b(\d{1,2}\s+(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\s+(?:19|20)[0-9]{2}|(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\s+\d{1,2},?\s*(?:19|20)[0-9]{2})\b/i', $combined, $m)) {
                try {
                    $tanggal = \Carbon\Carbon::parse($m[1])->format('Y-m-d');
                } catch (\Throwable) {
                    $tanggal = date('Y-m-d');
                }
            } else {
                $tanggal = date('Y-m-d');
            }
        }

        return [
            'kode_dokumen' => $kode,
            'slot' => $slot,
            'label' => $label,
            'nomor_dokumen' => $nomor,
            'tanggal_dokumen' => $tanggal,
        ];
    }

    /**
     * Petakan hasil ekstraksi DocumentExtractionService ke struktur sinkronisasi Wizard BC 2.0.
     *
     * @param  array<string, mixed>  $extracted
     * @return array{sync_data: array<string, mixed>, summary: array<string, mixed>}
     */
    protected function buildBc20WizardSyncPayload(array $extracted): array
    {
        $syncData = [
            'header' => [
                'kode_kantor' => $extracted['kode_kantor'] ?? null,
                'pelabuhan_bongkar' => $extracted['port_of_discharge_code'] ?? $extracted['port_of_discharge'] ?? null,
            ],
            'entitas' => [
                'supplier_nama' => $extracted['supplier_nama'] ?? ($extracted['exporter_name'] ?? null),
                'supplier_negara' => $extracted['supplier_negara'] ?? ($extracted['exporter_country'] ?? null),
                'supplier_alamat' => $extracted['supplier_alamat'] ?? ($extracted['exporter_address'] ?? null),
                'seller_nama' => $extracted['supplier_nama'] ?? ($extracted['exporter_name'] ?? null),
                'seller_negara' => $extracted['supplier_negara'] ?? ($extracted['exporter_country'] ?? null),
                'seller_alamat' => $extracted['supplier_alamat'] ?? ($extracted['exporter_address'] ?? null),
                'importir_nama' => $extracted['client_name'] ?? null,
                'importir_npwp' => $extracted['client_npwp'] ?? null,
                'importir_alamat' => $extracted['client_address'] ?? null,
            ],
            'pengangkut' => [
                'nama_sarana_pengangkut' => $extracted['vessel_name'] ?? null,
                'nomor_voyage' => $extracted['voyage_number'] ?? null,
                'bendera_kapal' => $extracted['bendera_kapal'] ?? ($extracted['vessel_flag'] ?? null),
                'cara_angkut' => $extracted['cara_pengangkutan'] ?? '1',
                'pelabuhan_muat' => $extracted['port_of_loading_code'] ?? $extracted['port_of_loading'] ?? null,
                'pelabuhan_bongkar' => $extracted['port_of_discharge_code'] ?? $extracted['port_of_discharge'] ?? null,
                'tanggal_tiba' => $extracted['eta'] ?? null,
            ],
            'transaksi' => [
                'kode_valuta' => $extracted['currency'] ?? 'USD',
                'ndbm_kurs' => (float) ($extracted['ndbm_kurs'] ?? 0),
                'kode_incoterm' => $extracted['incoterm'] ?? null,
                'cif' => (float) ($extracted['total_cif'] ?? 0),
                'fob' => (float) ($extracted['total_fob'] ?? $extracted['total_cif'] ?? 0),
                'freight' => (float) ($extracted['freight'] ?? 0),
                'asuransi' => (float) ($extracted['insurance'] ?? 0),
                'bruto' => (float) ($extracted['total_bruto'] ?? 0),
                'netto' => (float) ($extracted['total_netto'] ?? 0),
            ],
            'kemasan' => [
                'total_kemasan' => (int) ($extracted['total_kemasan'] ?? 0),
                'jenis_kemasan' => $extracted['jenis_kemasan'] ?? 'PK',
                'merk_kemasan' => $extracted['merk_kemasan'] ?? 'N/M',
            ],
            'kontainer' => [
                'total_kontainer' => (int) ($extracted['total_kontainer'] ?? 0),
                'nomor_kontainer' => $extracted['nomor_kontainer'] ?? '',
                'details' => $extracted['container_details'] ?? [],
            ],
            'dokumen_nomor' => [
                'bl' => $extracted['bl_number'] ?? null,
                'tgl_bl' => $extracted['tgl_bl'] ?? ($extracted['invoice_date'] ?? null),
                'invoice' => $extracted['invoice_number'] ?? null,
                'tgl_invoice' => $extracted['invoice_date'] ?? null,
                'packing_list' => $extracted['packing_list_number'] ?? null,
                'tgl_packing_list' => $extracted['packing_list_date'] ?? ($extracted['invoice_date'] ?? null),
                'coo' => $extracted['coo_number'] ?? null,
                'tgl_coo' => $extracted['coo_date'] ?? null,
                'coo_form_type' => $extracted['coo_form_type'] ?? null,
                'sc_po' => $extracted['sc_po_number'] ?? null,
            ],
            'items' => collect($extracted['items'] ?? [])
                ->sortBy(fn ($it, $k) => (int) ($it['nomor_urut'] ?? ($k + 1)))
                ->values()
                ->all(),
        ];
        $syncData['ref_updates'] = \App\Models\CeisaReference::syncFromData(array_merge($syncData, [
            'port_of_loading_label' => $extracted['port_of_loading_label'] ?? ($extracted['port_of_loading'] ?? null),
            'port_of_discharge_label' => $extracted['port_of_discharge_label'] ?? ($extracted['port_of_discharge'] ?? null),
        ]));

        $currency = $syncData['transaksi']['kode_valuta'];
        $summary = [
            'supplier' => $syncData['entitas']['supplier_nama'] ?: '-',
            'bl' => $syncData['dokumen_nomor']['bl'] ?: '-',
            'invoice' => $syncData['dokumen_nomor']['invoice'] ?: '-',
            'vessel' => trim(($syncData['pengangkut']['nama_sarana_pengangkut'] ?? '') . ' ' . ($syncData['pengangkut']['nomor_voyage'] ?? '')) ?: '-',
            'fob' => $currency . ' ' . number_format((float) $syncData['transaksi']['fob'], 2),
            'bruto' => number_format((float) $syncData['transaksi']['bruto'], 2) . ' KGM',
            'containers' => $syncData['kontainer']['nomor_kontainer'] ?: '-',
            'items_count' => count($syncData['items']),
        ];

        return [
            'sync_data' => $syncData,
            'summary' => $summary,
        ];
    }

    /**
     * Konfigurasi & status kesiapan AI/Vision untuk wizard BC 2.0.
     *
     * @return array{configured:bool,provider:string,default_model:string,models:array<int,array<string,mixed>>}
     */
    protected function buildWizardAiOptions(): array
    {
        $ai = app(\App\Services\Ai\OpenAiCustomsService::class);
        $configured = $ai->isAvailable();
        $models = collect(config('ai.models', []))
            ->map(fn ($m, $id) => [
                'id' => (string) ($m['id'] ?? $id),
                'name' => (string) ($m['name'] ?? $id),
                'provider' => (string) ($m['provider'] ?? 'AI'),
                'badge' => (string) ($m['badge'] ?? ''),
            ])
            ->values()
            ->all();

        $defaultModel = (string) (
            (\Illuminate\Support\Facades\Schema::hasTable('system_settings') && class_exists(\App\Models\SystemSetting::class)
                ? \App\Models\SystemSetting::get('ai_default_model')
                : null)
            ?: config('ai.default_model', 'ag/gemini-3.8-flash-high')
        );

        return [
            'configured' => $configured,
            'provider' => $ai->getProvider(),
            'default_model' => $defaultModel,
            'models' => $models,
        ];
    }

    /**
     * Baca ulang seluruh berkas PDF/dokumen fisik tersimpan dan ekstrak data kepabeanan untuk form wizard BC 2.0
     */
    public function resyncExtraction(CeisaDocument $bc20, Request $request, \App\Services\Shipment\DocumentExtractionService $extractionService)
    {
        $this->ensureBc20($bc20);
        if (!$bc20->canEditData()) {
            return response()->json(['success' => false, 'message' => 'Dokumen telah terbit Billing/SPPB resmi di CEISA dan terkunci permanen.'], 403);
        }

        $request->validate([
            'use_ai' => 'nullable',
            'ai_model' => 'nullable|string|max:100',
        ]);
        $rawUseAi = $request->input('use_ai', false);
        $isAutoAi = is_string($rawUseAi) && in_array(strtolower(trim($rawUseAi)), ['auto', 'if_available'], true);
        $useAi = !$isAutoAi && $request->boolean('use_ai', false);
        $aiModel = trim((string) $request->input('ai_model', '')) ?: null;

        if ($useAi && !($this->buildWizardAiOptions()['configured'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Mode AI/Vision belum aktif karena Endpoint atau API Key AI belum dikonfigurasi di Pengaturan Sistem > AI Engine.',
            ], 422);
        }

        $shipment = $bc20->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc20);
        $shipment->refresh();
        $filePaths = $this->getCurrentExtractionFilePaths($shipment);

        if (empty($filePaths)) {
            return response()->json([
                'success' => false,
                'message' => 'Belum ada berkas fisik dokumen (PDF/Gambar) yang tersimpan pada shipment ini.',
            ], 422);
        }

        try {
            $extracted = $isAutoAi
                ? $extractionService->extractFromDocumentsAuto($filePaths, $shipment->client_id, $aiModel, 'auto', 'IMPORT')
                : $extractionService->extractFromDocuments($filePaths, $shipment->client_id, $aiModel, $useAi, 'IMPORT');

            $payload = $this->buildBc20WizardSyncPayload($extracted);
            $this->persistExtractedSyncToDocument($bc20, $shipment, $payload['sync_data'], $extracted, null, null, true);
            $aiUsed = (bool) ($extracted['ai_used'] ?? false);

            return response()->json([
                'success' => true,
                'message' => 'Berhasil membaca ulang ' . count($filePaths) . ' berkas fisik PDF/dokumen' . ($aiUsed ? ' menggunakan AI/Vision' : ' (Rule Engine)') . ' dan menyinkronkan data PIB.',
                'files_count' => count($filePaths),
                'sync_data' => $payload['sync_data'],
                'summary' => $payload['summary'],
                'ai_used' => $aiUsed,
                'extraction_mode' => $extracted['extraction_mode'] ?? ($aiUsed ? 'AI_HYBRID' : 'RULE_ENGINE_NO_AI'),
                'has_image_only_files' => (bool) ($extracted['has_image_only_files'] ?? false),
            ]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membaca berkas: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Validasi izin edit & status billing lock BC 2.0
     */
    protected function guardEditable(CeisaDocument $bc20)
    {
        if ($bc20->isBillingLocked()) {
            return redirect()->route('bc20.show', $bc20->id)
                ->with('error', "Dokumen BC 2.0 (Nomor Aju: {$bc20->nomor_aju}) telah berstatus Billing / Respon Resmi (Kode Billing: {$bc20->kode_billing}). Dokumen terkunci dan tidak dapat diedit kembali, namun seluruh data dan proses sebelumnya tetap dapat dilihat.");
        }

        $user = auth()->user();
        $isDraft = ($bc20->status === 'DRAFT');

        if ($isDraft) {
            if (!$user->isSuperAdmin() && !$user->hasAnyPermission(['document.edit', 'document.edit_after_ceisa'])) {
                abort(403, 'Akses Ditolak: Anda memerlukan hak akses izin "document.edit" untuk mengubah draft dokumen ini.');
            }
        } else {
            if (!$user->isSuperAdmin() && !$user->hasPermission('document.edit_after_ceisa')) {
                abort(403, 'Dokumen telah diajukan ke CEISA 4.0. Anda memerlukan hak akses izin "document.edit_after_ceisa" untuk merevisi data dokumen yang sudah terkirim.');
            }
        }

        return null;
    }

    /**
     * Format entri preview dokumen untuk split-screen viewer
     */
    protected function formatPreviewFileEntry(Shipment $shipment, \App\Models\ShipmentDocument $doc): array
    {
        $ext = strtolower(pathinfo((string) ($doc->nama_file ?? $doc->file_path), PATHINFO_EXTENSION));
        $previewable = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'txt', 'csv'], true);

        return [
            'id' => $doc->id,
            'jenis_dokumen' => $doc->jenis_dokumen,
            'nama_file' => $doc->nama_file ?? basename((string) $doc->file_path),
            'ext' => strtoupper($ext ?: 'PDF'),
            'is_image' => in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true),
            'is_previewable' => $previewable,
            'preview_url' => route('core.document.preview-doc', [$shipment->id, $doc->id], false),
            'download_url' => route('core.document.download-doc', [$shipment->id, $doc->id], false),
            'status' => $doc->status,
        ];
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
     * Susun daftar file preview & tautkan ke array dokumen CEISA
     */
    protected function buildPreviewAndLinkedDocs(Shipment $shipment, array $payload): array
    {
        $uploadedDocs = $shipment->documents
            ->filter(fn($d) => !empty($d->file_path) && $this->resolveDocumentDisk($d->file_path) !== null)
            ->sortByDesc(fn($d) => ($d->is_current ? 1 : 0) . '_' . optional($d->created_at)->timestamp)
            ->values();

        $previewFiles = $uploadedDocs->map(fn($d) => $this->formatPreviewFileEntry($shipment, $d))->values()->all();

        $kodeToSlotMap = [
            '380' => ['INVOICE', 'INV'],
            '705' => ['BL_AWB', 'BL'],
            '740' => ['BL_AWB', 'BL'],
            '217' => ['PACKING_LIST', 'PL'],
            '861' => ['COO_FORME', 'COO'],
            '430' => ['INSURANCE', 'INS'],
        ];

        $rawDokumen = $payload['dokumen'] ?? [];
        if (empty($rawDokumen)) {
            $docDate = $shipment->tgl_bl_awb ? $shipment->tgl_bl_awb->format('Y-m-d') : date('Y-m-d');
            $rawDokumen = [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV/' . ($shipment->nomor_bl_awb ?? date('Ymd')), 'tanggalDokumen' => $docDate],
                ['seriDokumen' => 2, 'kodeDokumen' => '705', 'nomorDokumen' => $shipment->nomor_bl_awb ?? ('BL-' . date('Ymd')), 'tanggalDokumen' => $docDate],
                ['seriDokumen' => 3, 'kodeDokumen' => '217', 'nomorDokumen' => 'PL/' . ($shipment->nomor_bl_awb ?? date('Ymd')), 'tanggalDokumen' => $docDate],
            ];
        }

        $linkedIds = [];
        $dokumenList = [];
        foreach ($rawDokumen as $idx => $d) {
            $kode = (string) ($d['kodeDokumen'] ?? '380');
            $docId = $d['shipmentDocumentId'] ?? null;
            if (!$docId && isset($kodeToSlotMap[$kode])) {
                $matched = $uploadedDocs->firstWhere(fn($u) => in_array($u->jenis_dokumen, $kodeToSlotMap[$kode], true));
                $docId = $matched?->id;
            }
            if ($docId) {
                $linkedIds[] = $docId;
            }
            $dokumenList[] = [
                'seriDokumen' => (int) ($d['seriDokumen'] ?? ($idx + 1)),
                'kodeDokumen' => $kode,
                'nomorDokumen' => (string) ($d['nomorDokumen'] ?? ''),
                'tanggalDokumen' => (string) ($d['tanggalDokumen'] ?? date('Y-m-d')),
                'shipmentDocumentId' => $docId,
                'ecooStatus' => (string) ($d['ecooStatus'] ?? '-'),
                'linkedSeri' => (string) ($d['linkedSeri'] ?? ''),
            ];
        }

        // Tambahkan dokumen terunggah lain yang belum masuk ke daftar CEISA agar langsung muncul & bisa dipreview
        $slotToKodeMap = [
            'INVOICE' => '380',
            'INV' => '380',
            'BL_AWB' => '705',
            'BL' => '705',
            'PACKING_LIST' => '217',
            'PL' => '217',
            'COO_FORME' => '861',
            'COO' => '861',
            'INSURANCE' => '430',
            'INS' => '430',
            'PERIJINAN_LARTAS' => '860',
            'LARTAS' => '860',
        ];
        foreach ($uploadedDocs as $u) {
            if ($u->is_current && !in_array($u->id, $linkedIds, true)) {
                $dokumenList[] = [
                    'seriDokumen' => count($dokumenList) + 1,
                    'kodeDokumen' => $slotToKodeMap[$u->jenis_dokumen] ?? '999',
                    'nomorDokumen' => pathinfo((string) $u->nama_file, PATHINFO_FILENAME),
                    'tanggalDokumen' => optional($u->created_at)->format('Y-m-d') ?? date('Y-m-d'),
                    'shipmentDocumentId' => $u->id,
                    'ecooStatus' => '-',
                    'linkedSeri' => '',
                ];
                $linkedIds[] = $u->id;
            }
        }

        return [$previewFiles, $dokumenList];
    }

    /**
     * Ambil daftar path berkas fisik aktif (is_current = true) pada shipment untuk ekstraksi dokumen.
     *
     * @return array<int, string>
     */
    protected function getCurrentExtractionFilePaths(Shipment $shipment): array
    {
        $docs = $shipment->documents()
            ->get()
            ->filter(fn ($d) => !empty($d->file_path) && $this->resolveDocumentDisk($d->file_path) !== null)
            ->values();

        if ($docs->isEmpty()) {
            return [];
        }

        $currentDocs = $docs->filter(fn ($d) => (bool) $d->is_current)->values();
        $selectedDocs = $currentDocs->isNotEmpty() ? $currentDocs : $docs;

        return $selectedDocs
            ->map(function ($d) {
                $disk = $this->resolveDocumentDisk($d->file_path);
                if (!$disk) {
                    return null;
                }
                return [
                    'path' => Storage::disk($disk)->path($d->file_path),
                    'name' => $d->nama_file ?: basename((string) $d->file_path),
                    'doc_type' => $d->jenis_dokumen,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function shouldReplaceBarangPayload(array $existingBarang): bool
    {
        if (empty($existingBarang)) {
            return true;
        }
        foreach ($existingBarang as $row) {
            $uraian = trim((string) ($row['uraian'] ?? ($row['uraianBarang'] ?? '')));
            $hs = preg_replace('/[^0-9]/', '', (string) ($row['posTarif'] ?? ($row['hs_code'] ?? ($row['kodeHs'] ?? ''))));
            $fob = (float) ($row['fob'] ?? ($row['cif'] ?? 0));
            if ($uraian !== '' && ($hs !== '' || $fob > 0)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Persist hasil ekstraksi ke raw_payload CEISA BC 2.0 & kolom Shipment agar tidak hilang saat refresh halaman.
     *
     * @param  array<string, mixed>  $syncData
     * @param  array<string, mixed>  $extracted
     * @param  array<int, array<string, mixed>>|null  $overrideDokumen
     * @param  array<string, mixed>|null  $singleDocEntry
     */
    protected function persistExtractedSyncToDocument(
        CeisaDocument $bc20,
        Shipment $shipment,
        array $syncData,
        array $extracted = [],
        ?array $overrideDokumen = null,
        ?array $singleDocEntry = null,
        bool $forceReplaceBarang = false
    ): void {
        if (!$bc20->canEditData()) {
            return;
        }

        $payload = is_array($bc20->raw_payload) ? $bc20->raw_payload : [];
        \App\Models\CeisaReference::syncFromData(array_merge($syncData, [
            'port_of_loading_label' => $extracted['port_of_loading_label'] ?? ($extracted['port_of_loading'] ?? null),
            'port_of_discharge_label' => $extracted['port_of_discharge_label'] ?? ($extracted['port_of_discharge'] ?? null),
        ]));

        // 0. Header Kantor & Pelabuhan
        $hSync = $syncData['header'] ?? [];
        $pSync = $syncData['pengangkut'] ?? [];

        if (!empty($hSync['kode_kantor']) && empty($bc20->kode_kantor)) {
            $payload['kodeKantor'] = (string) $hSync['kode_kantor'];
            $bc20->kode_kantor = (string) $hSync['kode_kantor'];
        }
        $pol = trim((string) ($pSync['pelabuhan_muat'] ?? ''));
        if ($pol !== '') {
            $payload['kodePelMuat'] = strtoupper($pol);
            if (is_array($payload['header'] ?? null)) {
                $payload['header']['kodePelMuat'] = strtoupper($pol);
            }
            $shipment->pelabuhan_muat = strtoupper($pol);
        }
        $pod = trim((string) ($pSync['pelabuhan_bongkar'] ?? ($hSync['pelabuhan_bongkar'] ?? '')));
        if ($pod !== '') {
            $payload['kodePelTujuan'] = strtoupper($pod);
            if (is_array($payload['header'] ?? null)) {
                $payload['header']['kodePelTujuan'] = strtoupper($pod);
            }
            $shipment->pelabuhan_bongkar = strtoupper($pod);
        }

        // 1. Pengangkut
        $angkut = isset($payload['pengangkut'][0]) && is_array($payload['pengangkut'][0])
            ? $payload['pengangkut'][0]
            : ['seriPengangkut' => 1];
        $angkut['seriPengangkut'] = $angkut['seriPengangkut'] ?? 1;

        if (!empty($pSync['cara_angkut'])) {
            $angkut['kodeCaraAngkut'] = (string) $pSync['cara_angkut'];
        }
        if (!empty($pSync['nama_sarana_pengangkut'])) {
            $angkut['namaPengangkut'] = (string) $pSync['nama_sarana_pengangkut'];
            $shipment->nama_kapal = (string) $pSync['nama_sarana_pengangkut'];
        }
        if (!empty($pSync['nomor_voyage'])) {
            $angkut['nomorPengangkut'] = (string) $pSync['nomor_voyage'];
            $shipment->voyage_no = (string) $pSync['nomor_voyage'];
        }
        if (!empty($pSync['bendera_kapal'])) {
            $angkut['kodeBendera'] = strtoupper((string) $pSync['bendera_kapal']);
        }
        if (!empty($pSync['tanggal_tiba'])) {
            $payload['tanggalTiba'] = (string) $pSync['tanggal_tiba'];
            $bc20->tanggal_tiba = $pSync['tanggal_tiba'];
            $shipment->eta_date = $pSync['tanggal_tiba'];
        }
        $payload['pengangkut'] = [$angkut];

        // 2. Kontainer & Kemasan
        $kSync = $syncData['kontainer'] ?? [];
        $cDetails = is_array($kSync['details'] ?? null) ? $kSync['details'] : [];
        $cNomorStr = trim((string) ($kSync['nomor_kontainer'] ?? ''));
        if (empty($cDetails) && $cNomorStr !== '') {
            $nums = preg_split('/[\s,;\n]+/', $cNomorStr, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($nums as $idx => $num) {
                $cDetails[] = ['seri' => $idx + 1, 'nomor' => strtoupper(trim($num)), 'ukuran' => '40', 'jenis' => 'F', 'tipe' => '1'];
            }
        }
        if (!empty($cDetails)) {
            $kontainerPayload = [];
            $nomorList = [];
            foreach (array_values($cDetails) as $idx => $c) {
                $nomor = strtoupper(trim((string) ($c['nomor'] ?? '')));
                if ($nomor === '') {
                    continue;
                }
                $nomorList[] = $nomor;
                $tipeRaw = (string) ($c['tipe'] ?? '1');
                $kontainerPayload[] = [
                    'seriKontainer' => $idx + 1,
                    'nomorKontainer' => $nomor,
                    'kodeUkuranKontainer' => (string) ($c['ukuran'] ?? '40'),
                    'kodeJenisKontainer' => (($c['jenis'] ?? 'F') === 'L') ? '7' : '8',
                    'kodeTipeKontainer' => in_array($tipeRaw, ['2', '3', '4', '5'], true) ? $tipeRaw : '1',
                ];
            }
            if (!empty($kontainerPayload)) {
                $payload['kontainer'] = $kontainerPayload;
                $shipment->nomor_kontainer = implode(', ', $nomorList);
                $shipment->total_kontainer = count($kontainerPayload);
            }
        }

        $mSync = $syncData['kemasan'] ?? [];
        $totKemasan = (int) ($mSync['total_kemasan'] ?? 0);
        if ($totKemasan > 0) {
            $jenisKem = (string) (($mSync['jenis_kemasan'] ?? '') ?: 'PK');
            $merkKem = (string) (($mSync['merk_kemasan'] ?? '') ?: 'N/M');
            $payload['kemasan'] = [[
                'seriKemasan' => 1,
                'kodeJenisKemasan' => $jenisKem,
                'jumlahKemasan' => $totKemasan,
                'merkKemasan' => $merkKem,
            ]];
            $bc20->total_kemasan = $totKemasan;
            $shipment->total_kemasan = $totKemasan;
            $shipment->jenis_kemasan = $jenisKem;
        }

        // 3. Transaksi & Bobot
        $tSync = $syncData['transaksi'] ?? [];
        if (!empty($tSync['kode_valuta'])) {
            $bc20->kode_valuta = (string) $tSync['kode_valuta'];
            $shipment->kode_valuta = (string) $tSync['kode_valuta'];
            $payload['kodeValuta'] = (string) $tSync['kode_valuta'];
        }
        if ((float) ($tSync['ndbm_kurs'] ?? 0) > 0) {
            $bc20->ndbm_kurs = (float) $tSync['ndbm_kurs'];
            $shipment->ndbm_kurs = (float) $tSync['ndbm_kurs'];
        }
        if (!empty($tSync['kode_incoterm'])) {
            $payload['kodeIncoterm'] = (string) $tSync['kode_incoterm'];
        }
        $fobVal = (float) ($tSync['fob'] ?? ($tSync['cif'] ?? 0));
        if ($fobVal > 0) {
            $payload['fob'] = $fobVal;
            if (is_array($payload['header'] ?? null)) {
                $payload['header']['fob'] = $fobVal;
            }
            $bc20->total_nilai = $fobVal;
            $shipment->total_nilai_valuta = $fobVal;
        }
        if ((float) ($tSync['freight'] ?? 0) > 0) {
            $payload['freight'] = (float) $tSync['freight'];
            if (is_array($payload['header'] ?? null)) {
                $payload['header']['freight'] = (float) $tSync['freight'];
            }
        }
        if ((float) ($tSync['asuransi'] ?? 0) > 0) {
            $payload['asuransi'] = (float) $tSync['asuransi'];
            if (is_array($payload['header'] ?? null)) {
                $payload['header']['asuransi'] = (float) $tSync['asuransi'];
            }
        }
        if ((float) ($tSync['bruto'] ?? 0) > 0) {
            $payload['bruto'] = (float) $tSync['bruto'];
            $bc20->total_bruto = (float) $tSync['bruto'];
            $shipment->total_bruto = (float) $tSync['bruto'];
        }
        if ((float) ($tSync['netto'] ?? 0) > 0) {
            $payload['netto'] = (float) $tSync['netto'];
            $bc20->total_netto = (float) $tSync['netto'];
            $shipment->total_netto = (float) $tSync['netto'];
        }

        // 4. Entitas Mitra Luar Negeri
        $eSync = $syncData['entitas'] ?? [];
        $entitas = is_array($payload['entitas'] ?? null) ? $payload['entitas'] : [];
        if (!empty($eSync['supplier_nama'])) {
            $bc20->nama_mitra_luar_negeri = (string) $eSync['supplier_nama'];
            if (!empty($eSync['supplier_negara'])) {
                $bc20->negara_mitra_luar_negeri = strtoupper((string) $eSync['supplier_negara']);
            }
            foreach (['9', '10'] as $kodeEnt) {
                $foundIdx = null;
                foreach ($entitas as $ei => $row) {
                    if ((string) ($row['kodeEntitas'] ?? '') === $kodeEnt) {
                        $foundIdx = $ei;
                        break;
                    }
                }
                $entry = $foundIdx !== null ? $entitas[$foundIdx] : ['kodeEntitas' => $kodeEnt];
                $entry['namaEntitas'] = (string) $eSync['supplier_nama'];
                if (!empty($eSync['supplier_negara'])) {
                    $entry['kodeNegara'] = strtoupper((string) $eSync['supplier_negara']);
                }
                if (!empty($eSync['supplier_alamat'])) {
                    $entry['alamatEntitas'] = (string) $eSync['supplier_alamat'];
                }
                if ($foundIdx !== null) {
                    $entitas[$foundIdx] = $entry;
                } else {
                    $entitas[] = $entry;
                }
            }
            $payload['entitas'] = array_values($entitas);
        }

        // 5. Dokumen (380, 705, 861)
        $dokumenList = $overrideDokumen !== null
            ? array_values($overrideDokumen)
            : (is_array($payload['dokumen'] ?? null) ? array_values($payload['dokumen']) : []);

        if ($singleDocEntry !== null) {
            $matchedSingle = false;
            foreach ($dokumenList as $di => $dRow) {
                if ((string) ($dRow['kodeDokumen'] ?? '') === (string) ($singleDocEntry['kodeDokumen'] ?? '')) {
                    $dokumenList[$di]['shipmentDocumentId'] = $singleDocEntry['shipmentDocumentId'] ?? ($dRow['shipmentDocumentId'] ?? null);
                    if (!empty($singleDocEntry['nomorDokumen'])) {
                        $dokumenList[$di]['nomorDokumen'] = $singleDocEntry['nomorDokumen'];
                    }
                    if (!empty($singleDocEntry['tanggalDokumen'])) {
                        $dokumenList[$di]['tanggalDokumen'] = $singleDocEntry['tanggalDokumen'];
                    }
                    $matchedSingle = true;
                    break;
                }
            }
            if (!$matchedSingle) {
                $dokumenList[] = $singleDocEntry;
            }
        }

        $dNomor = $syncData['dokumen_nomor'] ?? [];
        $syncDocTargets = [
            ['codes' => ['380'], 'default' => '380', 'num' => $dNomor['invoice'] ?? null, 'date' => $dNomor['tgl_invoice'] ?? null, 'ecoo' => '-'],
            ['codes' => ['217'], 'default' => '217', 'num' => $dNomor['packing_list'] ?? null, 'date' => $dNomor['tgl_packing_list'] ?? ($dNomor['tgl_invoice'] ?? null), 'ecoo' => '-'],
            ['codes' => ['705', '704', '740', '741'], 'default' => '705', 'num' => $dNomor['bl'] ?? null, 'date' => $dNomor['tgl_bl'] ?? null, 'ecoo' => '-'],
            ['codes' => ['861'], 'default' => '861', 'num' => $dNomor['coo'] ?? null, 'date' => $dNomor['tgl_coo'] ?? null, 'ecoo' => 'Valid / Linked'],
        ];
        foreach ($syncDocTargets as $target) {
            $num = trim((string) ($target['num'] ?? ''));
            $targetDate = trim((string) ($target['date'] ?? ''));
            $foundIdx = null;
            foreach ($dokumenList as $di => $dRow) {
                if (in_array((string) ($dRow['kodeDokumen'] ?? ''), $target['codes'], true)) {
                    $foundIdx = $di;
                    break;
                }
            }
            if ($num === '') {
                if ($foundIdx !== null && $targetDate !== '') {
                    $dokumenList[$foundIdx]['tanggalDokumen'] = $targetDate;
                }
                continue;
            }
            if ($foundIdx !== null) {
                $dokumenList[$foundIdx]['nomorDokumen'] = $num;
                if ($targetDate !== '') {
                    $dokumenList[$foundIdx]['tanggalDokumen'] = $targetDate;
                }
                if ($target['default'] === '861') {
                    $dokumenList[$foundIdx]['ecooStatus'] = 'Valid / Linked';
                }
            } else {
                $dokumenList[] = [
                    'seriDokumen' => count($dokumenList) + 1,
                    'kodeDokumen' => $target['default'],
                    'nomorDokumen' => $num,
                    'tanggalDokumen' => ($targetDate !== '' ? $targetDate : date('Y-m-d')),
                    'ecooStatus' => $target['ecoo'],
                    'linkedSeri' => '',
                ];
            }
        }
        foreach ($dokumenList as $di => &$dRow) {
            $dRow['seriDokumen'] = $di + 1;
        }
        unset($dRow);
        $payload['dokumen'] = $dokumenList;

        // 6. Barang (isi jika kosong/belum terklasifikasi, atau timpa ulang saat user menjalankan Re-Sync Ekstraksi)
        $syncItems = $syncData['items'] ?? [];
        $existingBarang = is_array($payload['barang'] ?? null) ? $payload['barang'] : [];
        if (!empty($syncItems) && ($forceReplaceBarang || $this->shouldReplaceBarangPayload($existingBarang))) {
            $defaultPpnRate = \App\Models\TaxRule::activeRate('PPN_UMUM', null, 11.0);
            $fallbackOriginCountry = strtoupper(trim((string) ($eSync['supplier_negara'] ?? '')));
            if ($fallbackOriginCountry === '') {
                $polRaw = strtoupper(trim((string) ($mSync['pelabuhan_muat'] ?? '')));
                if (preg_match('/^([A-Z]{2})[A-Z0-9]{3}$/', $polRaw, $polM)) {
                    $fallbackOriginCountry = $polM[1];
                }
            }

            $newBarang = [];
            foreach (array_values($syncItems) as $idx => $it) {
                $bm = (float) ($it['tarif_bm_persen'] ?? ($it['tarif_bm'] ?? 0));
                $ppn = (float) ($it['tarif_ppn_persen'] ?? ($it['tarif_ppn'] ?? $defaultPpnRate));
                $pph = (float) ($it['tarif_pph_persen'] ?? ($it['tarif_pph'] ?? 2.5));
                $hs = preg_replace('/[^0-9]/', '', (string) ($it['kode_hs'] ?? ($it['pos_tarif'] ?? '')));
                $fobItem = (float) ($it['nilai_fob'] ?? ($it['nilai_barang'] ?? 0));
                $itemOrigin = strtoupper(trim((string) ($it['negara_asal'] ?? $fallbackOriginCountry)));
                $newBarang[] = [
                    'seriBarang' => $idx + 1,
                    'groupBarang' => 1,
                    'posTarif' => $hs,
                    'pernyataanLartas' => !empty($it['has_lartas']) ? 'Y' : 'T',
                    'uraian' => (string) ($it['uraian_barang'] ?? ''),
                    'merk' => (string) (($it['merk'] ?? '') ?: 'TANPA MEREK'),
                    'tipe' => (string) (($it['tipe'] ?? '') ?: 'TANPA TIPE'),
                    'spesifikasiLain' => (string) (($it['spesifikasi'] ?? '') ?: '-'),
                    'kodeNegaraAsal' => $itemOrigin,
                    'jumlahSatuan' => (float) ($it['jumlah_satuan'] ?? ($it['jumlah_kemasan'] ?? 1)),
                    'kodeSatuanBarang' => (string) ($it['satuan_barang'] ?? ($it['kode_satuan'] ?? 'PCE')),
                    'satuanCipl' => !empty($it['satuan_cipl']) ? strtoupper(trim((string) $it['satuan_cipl'])) : null,
                    'jumlahKemasan' => (float) ($it['jumlah_kemasan'] ?? 1),
                    'kodeJenisKemasan' => (string) ($it['jenis_kemasan'] ?? ($mSync['jenis_kemasan'] ?? 'PK')),
                    'netto' => (float) ($it['berat_netto'] ?? 0),
                    'bruto' => (float) ($it['berat_bruto'] ?? 0),
                    'fob' => $fobItem,
                    'cif' => $fobItem,
                    'barangTarif' => [
                        ['kodeJenisPungutan' => 'BM', 'tarif' => $bm, 'kodeFasilitasTarif' => '1'],
                        ['kodeJenisPungutan' => 'PPN', 'tarif' => $ppn, 'kodeFasilitasTarif' => '1'],
                        ['kodeJenisPungutan' => 'PPH', 'tarif' => $pph, 'kodeFasilitasTarif' => '1'],
                    ],
                ];
            }
            $payload['barang'] = $newBarang;
            $bc20->total_barang = count($newBarang);

            if ($forceReplaceBarang) {
                $shipment->items()->delete();
                foreach (array_values($syncItems) as $idx => $it) {
                    $shipment->items()->create([
                        'nomor_urut' => (int) ($it['nomor_urut'] ?? ($idx + 1)),
                        'uraian_barang' => (string) ($it['uraian_barang'] ?? ''),
                        'kode_hs' => $it['kode_hs'] ?? null,
                        'hs_confidence_score' => $it['hs_confidence_score'] ?? 0.90,
                        'hs_legal_basis' => $it['hs_legal_basis'] ?? null,
                        'negara_asal' => $it['negara_asal'] ?? ($eSync['supplier_negara'] ?? null),
                        'jumlah_kemasan' => (int) ($it['jumlah_kemasan'] ?? 1),
                        'jumlah_satuan' => (float) ($it['jumlah_satuan'] ?? ($it['jumlah_kemasan'] ?? 1)),
                        'jenis_kemasan' => (string) ($it['jenis_kemasan'] ?? ($mSync['jenis_kemasan'] ?? 'PK')),
                        'satuan_barang' => (string) ($it['satuan_barang'] ?? ($it['kode_satuan'] ?? 'PCE')),
                        'berat_netto' => (float) ($it['berat_netto'] ?? 0),
                        'berat_bruto' => (float) ($it['berat_bruto'] ?? 0),
                        'nilai_fob' => (float) ($it['nilai_fob'] ?? ($it['nilai_barang'] ?? 0)),
                        'tarif_bm_persen' => (float) ($it['tarif_bm_persen'] ?? 0),
                        'tarif_ppn_persen' => (float) ($it['tarif_ppn_persen'] ?? 11),
                        'tarif_pph_persen' => (float) ($it['tarif_pph_persen'] ?? 2.5),
                        'has_lartas' => (bool) ($it['has_lartas'] ?? false),
                        'lartas_info' => $it['lartas_info'] ?? 'Non-Lartas',
                    ]);
                }
            }
        }

        $bc20->raw_payload = $payload;
        $bc20->save();
        $shipment->save();
    }

    /**
     * Daftar opsi referensi CEISA 4.0 untuk form 9 tahap
     */
    protected function buildReferenceOptions(): array
    {
        $fallbackPelabuhan = [
            'IDTPP' => 'IDTPP - Tanjung Priok, Jakarta (Sea)',
            'IDJKT' => 'IDJKT - Jakarta, Indonesia',
            'IDSUB' => 'IDSUB - Tanjung Perak, Surabaya',
            'IDSRG' => 'IDSRG - Tanjung Emas, Semarang',
            'IDBLW' => 'IDBLW - Belawan, Medan',
            'IDMAK' => 'IDMAK - Makassar (Soekarno-Hatta Port)',
            'IDBTH' => 'IDBTH - Batu Ampar, Batam',
            'IDCGK' => 'IDCGK - Bandara Soekarno-Hatta',
            'CNCAN' => 'CNCAN - Guangzhou, China',
            'CNNSH' => 'CNNSH - Nansha, Guangzhou, China',
            'CNNSA' => 'CNNSA - Nansha Pt, Guangdong, China',
            'CNYTN' => 'CNYTN - Yantian (Shenzhen), China',
            'CNNGB' => 'CNNGB - Ningbo, China',
            'CNSHA' => 'CNSHA - Shanghai, China',
            'CNTAO' => 'CNTAO - Qingdao, China',
            'CNXMN' => 'CNXMN - Xiamen, China',
            'CNTXG' => 'CNTXG - Tianjin / Xingang, China',
            'HKHKG' => 'HKHKG - Hong Kong',
            'TWKHH' => 'TWKHH - Kaohsiung, Taiwan',
            'JPTYO' => 'JPTYO - Tokyo, Japan',
            'JPYOK' => 'JPYOK - Yokohama, Japan',
            'JPOSA' => 'JPOSA - Osaka, Japan',
            'KRPUS' => 'KRPUS - Busan, South Korea',
            'SGSIN' => 'SGSIN - Singapore',
            'MYPKG' => 'MYPKG - Port Klang, Malaysia',
            'THLCH' => 'THLCH - Laem Chabang, Thailand',
            'VNSGN' => 'VNSGN - Ho Chi Minh City (Cat Lai), Vietnam',
            'INNSA' => 'INNSA - Nhava Sheva (JNPT), India',
            'NLRTM' => 'NLRTM - Rotterdam, Netherlands',
            'DEHAM' => 'DEHAM - Hamburg, Germany',
            'USLAX' => 'USLAX - Los Angeles, United States',
        ];
        $fallbackNegara = [
            'CN' => 'CN - China',
            'SG' => 'SG - Singapore',
            'JP' => 'JP - Japan',
            'KR' => 'KR - South Korea',
            'TW' => 'TW - Taiwan',
            'HK' => 'HK - Hong Kong',
            'MY' => 'MY - Malaysia',
            'TH' => 'TH - Thailand',
            'VN' => 'VN - Vietnam',
            'IN' => 'IN - India',
            'US' => 'US - United States',
            'DE' => 'DE - Germany',
            'NL' => 'NL - Netherlands',
            'GB' => 'GB - United Kingdom',
            'AU' => 'AU - Australia',
            'ID' => 'ID - Indonesia',
        ];

        return [
            'pelabuhan' => array_merge($fallbackPelabuhan, \App\Models\CeisaReference::labeledOptions('pelabuhan', $fallbackPelabuhan)),
            'pib_jenis' => \App\Models\CeisaReference::labeledOptions('pib_jenis', [
                '1' => '1 - BIASA',
                '2' => '2 - BERKALA',
            ]),
            'jenis_impor' => \App\Models\CeisaReference::labeledOptions('jenis_impor', [
                '1' => '1 - UNTUK DIPAKAI',
                '2' => '2 - SEMENTARA',
                '5' => '5 - PELAYANAN SEGERA',
                '6' => '6 - VOORUITSLAG',
                '9' => '9 - GABUNGAN',
            ]),
            'cara_bayar' => \App\Models\CeisaReference::labeledOptions('cara_bayar', [
                '1' => '1 - BIASA/TUNAI',
                '2' => '2 - BERKALA',
                '3' => '3 - DENGAN JAMINAN',
                '9' => '9 - LAINNYA',
            ]),
            'jenis_identitas' => \App\Models\CeisaReference::labeledOptions('jenis_identitas', [
                '6' => '6 - NPWP 16 DIGIT',
                '5' => '5 - NPWP 15 DIGIT',
                '0' => '0 - LAINNYA',
            ]),
            'kode_dokumen' => \App\Models\CeisaReference::labeledOptions('dokumen', [
                '380' => '380 - INVOICE',
                '705' => '705 - B/L (Bill of Lading)',
                '740' => '740 - AWB (Air Waybill)',
                '217' => '217 - PACKING LIST',
                '861' => '861 - Electronic Certificate of Origin (E-CO)',
                '860' => '860 - Persetujuan Impor (PI Kemendag)',
                '810' => '810 - Laporan Surveyor (LS)',
                '852' => '852 - Surat Keterangan Impor (SKI BPOM)',
                '853' => '853 - Sertifikat SDPPI / POSTEL',
                '430' => '430 - Polis Asuransi',
                '911' => '911 - Surat Keputusan Fasilitas',
                '999' => '999 - Dokumen Pendukung Lainnya',
            ]),
            'negara' => array_merge($fallbackNegara, \App\Models\CeisaReference::labeledOptions('negara', $fallbackNegara)),
            'kemasan' => \App\Models\CeisaReference::labeledOptions('kemasan', [
                'CT' => 'CT - Carton',
                'TK' => 'TK - Tank, rectangular',
                'PK' => 'PK - Package',
                'PX' => 'PX - Pallet',
                'BG' => 'BG - Bag',
                'DR' => 'DR - Drum',
                'BX' => 'BX - Box',
            ]),
            'valuta' => \App\Models\CeisaReference::labeledOptions('valuta', [
                'USD' => 'USD - United States Dollar',
                'EUR' => 'EUR - Euro',
                'SGD' => 'SGD - Singapore Dollar',
                'JPY' => 'JPY - Japanese Yen',
                'CNY' => 'CNY - Chinese Yuan',
                'IDR' => 'IDR - Indonesian Rupiah',
            ]),
            'ukuran_kontainer' => \App\Models\CeisaReference::codes('ukuran_kontainer', ['20', '40', '45', '60']),
            'jenis_kontainer' => \App\Models\CeisaReference::labeledOptions('jenis_kontainer', [
                '8' => '8 - FCL',
                '7' => '7 - LCL',
                '4' => '4 - EMPTY',
            ]),
            'tipe_kontainer' => \App\Models\CeisaReference::labeledOptions('tipe_kontainer', [
                '1' => '1 - GENERAL / DRY CARGO',
                '2' => '2 - REEFER',
                '3' => '3 - OPEN TOP',
                '4' => '4 - FLAT RACK',
                '5' => '5 - TANK',
            ]),
            'jenis_transaksi' => \App\Models\CeisaReference::labeledOptions('jenis_transaksi', [
                'KMD' => 'KMD - Pembayaran Kemudian',
                'NTR' => 'NTR - Transaksi Jual Beli',
                'FOB' => 'FOB - Transaksi FOB',
                'LAI' => 'LAI - Transaksi Lainnya',
            ]),
            'incoterm' => \App\Models\CeisaReference::codes('incoterm', ['CIF', 'FOB', 'CFR', 'EXW', 'FCA', 'CIP', 'DDP']),
            'satuan_labels' => \App\Models\CeisaReference::satuanOptionsWithCipl(),
            'satuan' => array_keys(\App\Models\CeisaReference::satuanOptionsWithCipl()),
            'satuan_cipl_hints' => \App\Models\CeisaReference::satuanCiplHintMap(),
            'tps' => \App\Models\CeisaReference::tpsOptions(),
            'fasilitas_tarif' => \App\Models\CeisaReference::options('fasilitas_tarif') ?: [
                '1' => 'Dibayar',
                '2' => 'Ditanggung Pemerintah',
                '4' => 'Ditunda',
                '5' => 'Tidak Dipungut',
                '6' => 'Dibebaskan',
                '7' => 'Sudah Dilunasi',
            ],
        ];
    }

    /**
     * Siapkan state awal Alpine untuk 9 tahap BC 2.0 wizard
     */
    protected function buildInitialWizardState(
        CeisaDocument $bc20,
        array $payload,
        array $header,
        array $barangList,
        array $dokumenList,
        ?Shipment $shipment
    ): array {
        $entitasByKode = collect($payload['entitas'] ?? [])->keyBy('kodeEntitas');
        $eImp = $entitasByKode->get('1', []);
        $ePemilik = $entitasByKode->get('7', []);
        $ePengirim = $entitasByKode->get('9', []);
        $ePenjual = $entitasByKode->get('10', []);
        $ePemusatan = $entitasByKode->get('11', $eImp);
        $ePpjk = $entitasByKode->get('4', []);

        $pungutanDefault = $payload['pungutan'] ?? null;
        $angkut = ($payload['pengangkut'][0] ?? []);

        $defaultPpnRate = \App\Models\TaxRule::activeRate('PPN_UMUM', null, 11.0);
        $fallbackNegaraAsal = strtoupper(trim((string) ($ePengirim['kodeNegara'] ?? '')));

        $formattedBarang = array_values(array_map(function ($b, $idx) use ($defaultPpnRate, $fallbackNegaraAsal) {
            $tarifs = collect($b['barangTarif'] ?? [])->keyBy('kodeJenisPungutan');
            $bm = $tarifs->get('BM', []);
            $ppn = $tarifs->get('PPN', []);
            $pph = $tarifs->get('PPH', []);
            return [
                'seri' => (int) ($b['seriBarang'] ?? ($idx + 1)),
                'group' => (int) ($b['groupBarang'] ?? ($b['group'] ?? 1)),
                'hs_code' => (string) ($b['posTarif'] ?? ($b['hs_code'] ?? ($b['kodeHs'] ?? ''))),
                'pernyataan_lartas' => (($b['pernyataanLartas'] ?? 'T') === 'Y' ? 'LARTAS' : 'NON'),
                'uraian' => (string) ($b['uraian'] ?? ($b['uraianBarang'] ?? '')),
                'merk' => (string) ($b['merk'] ?? 'TANPA MEREK'),
                'tipe' => (string) ($b['tipe'] ?? 'TANPA TIPE'),
                'spesifikasi' => (string) ($b['spesifikasiLain'] ?? '-'),
                'negara_asal' => (string) ($b['kodeNegaraAsal'] ?? $fallbackNegaraAsal),
                'jumlah' => (float) ($b['jumlahSatuan'] ?? ($b['jumlah'] ?? 1)),
                'satuan' => (string) ($b['kodeSatuanBarang'] ?? ($b['satuan'] ?? 'PCE')),
                'satuan_cipl' => (string) ($b['satuanCipl'] ?? ($b['satuan_cipl'] ?? '')),
                'jumlah_kemasan' => (float) ($b['jumlahKemasan'] ?? ($b['jumlah_kemasan'] ?? 1)),
                'kemasan' => (string) ($b['kodeJenisKemasan'] ?? ($b['jenisKemasan'] ?? 'CT')),
                'netto' => (float) ($b['netto'] ?? 0),
                'bruto' => (float) ($b['bruto'] ?? 0),
                'fob' => (float) (!empty($b['fob']) ? $b['fob'] : ($b['cif'] ?? 0)),
                'tarif_bm' => (float) ($bm['tarif'] ?? ($b['tarifBm'] ?? ($b['tarif_bm'] ?? 0))),
                'tarif_ppn' => (float) ($ppn['tarif'] ?? ($b['tarifPpn'] ?? ($b['tarif_ppn'] ?? $defaultPpnRate))),
                'tarif_pph' => (float) ($pph['tarif'] ?? ($b['tarifPph'] ?? ($b['tarif_pph'] ?? 2.5))),
                'kode_fasilitas_bm' => (string) ($bm['kodeFasilitasTarif'] ?? '1'),
                'kode_fasilitas_ppn' => (string) ($ppn['kodeFasilitasTarif'] ?? '1'),
                'kode_fasilitas_pph' => (string) ($pph['kodeFasilitasTarif'] ?? '1'),
                'barang_dokumen' => $b['barangDokumen'] ?? [],
                'hs_info' => '',
            ];
        }, $barangList, array_keys($barangList)));

        return [
            'header' => [
                'pelabuhan_bongkar' => (string) ($payload['kodePelTujuan'] ?? ($header['kodePelTujuan'] ?? ($shipment?->pelabuhan_bongkar ?? 'IDTPP'))),
                'kode_kantor' => (string) ($bc20->kode_kantor ?? ($payload['kodeKantor'] ?? '040300')),
                'kode_jenis_prosedur' => (string) ($payload['kodeJenisProsedur'] ?? '1'),
                'kode_jenis_impor' => (string) ($payload['kodeJenisImpor'] ?? '1'),
                'kode_cara_bayar' => (string) ($payload['kodeCaraBayar'] ?? '1'),
            ],
            'entitas' => [
                'importir_jenis_identitas' => (string) ($eImp['kodeJenisIdentitas'] ?? '6'),
                'importir_npwp' => (string) ($eImp['nomorIdentitas'] ?? ($bc20->npwp_perusahaan_lokal ?? config('ceisa.company.npwp'))),
                'importir_nama' => (string) ($eImp['namaEntitas'] ?? ($bc20->nama_perusahaan_lokal ?? config('ceisa.company.name'))),
                'importir_status' => (string) ($eImp['kodeStatus'] ?? 'LAINNYA'),
                'importir_api' => (string) ($eImp['kodeJenisApi'] ?? '01'),
                'importir_nib' => (string) ($eImp['nibEntitas'] ?? ($shipment?->client?->nib ?? config('ceisa.company.nib'))),
                'importir_alamat' => (string) ($eImp['alamatEntitas'] ?? ($shipment?->client?->address ?? config('ceisa.company.address'))),

                'pemilik_jenis_identitas' => (string) ($ePemilik['kodeJenisIdentitas'] ?? '6'),
                'pemilik_npwp' => (string) ($ePemilik['nomorIdentitas'] ?? ($eImp['nomorIdentitas'] ?? '')),
                'pemilik_nama' => (string) ($ePemilik['namaEntitas'] ?? ($eImp['namaEntitas'] ?? '')),
                'pemilik_alamat' => (string) ($ePemilik['alamatEntitas'] ?? ($eImp['alamatEntitas'] ?? '')),
                'kode_afiliasi' => (string) ($ePemilik['kodeAfiliasi'] ?? 'TAH'),

                'pemusatan_jenis_identitas' => (string) ($ePemusatan['kodeJenisIdentitas'] ?? '6'),
                'pemusatan_npwp' => (string) ($ePemusatan['nomorIdentitas'] ?? ($eImp['nomorIdentitas'] ?? '')),
                'pemusatan_nama' => (string) ($ePemusatan['namaEntitas'] ?? ($eImp['namaEntitas'] ?? '')),
                'pemusatan_alamat' => (string) ($ePemusatan['alamatEntitas'] ?? ($eImp['alamatEntitas'] ?? '')),

                'supplier_nama' => (string) ($ePengirim['namaEntitas'] ?? ($bc20->nama_mitra_luar_negeri ?? '')),
                'supplier_negara' => (string) ($ePengirim['kodeNegara'] ?? ($bc20->negara_mitra_luar_negeri ?? 'CN')),
                'supplier_alamat' => (string) ($ePengirim['alamatEntitas'] ?? ''),

                'seller_nama' => (string) ($ePenjual['namaEntitas'] ?? ($ePengirim['namaEntitas'] ?? ($bc20->nama_mitra_luar_negeri ?? ''))),
                'seller_negara' => (string) ($ePenjual['kodeNegara'] ?? ($ePengirim['kodeNegara'] ?? ($bc20->negara_mitra_luar_negeri ?? 'CN'))),
                'seller_alamat' => (string) ($ePenjual['alamatEntitas'] ?? ($ePengirim['alamatEntitas'] ?? '')),

                'ppjk_jenis_identitas' => (string) ($ePpjk['kodeJenisIdentitas'] ?? '6'),
                'ppjk_npwp' => (string) ($ePpjk['nomorIdentitas'] ?? config('ceisa.company.npwp')),
                'ppjk_nama' => (string) ($ePpjk['namaEntitas'] ?? config('ceisa.company.name')),
                'ppjk_alamat' => (string) ($ePpjk['alamatEntitas'] ?? config('ceisa.company.address')),
            ],
            'dokumen' => $dokumenList,
            'pengangkut' => [
                'kode_tutup_pu' => (string) ($payload['kodeTutupPu'] ?? '11'),
                'nomor_bc11' => (string) ($bc20->nomor_bc11 ?? ($payload['nomorBc11'] ?? '')),
                'tanggal_bc11' => $bc20->tanggal_bc11?->format('Y-m-d') ?? (string) ($payload['tanggalBc11'] ?? ''),
                'pos_bc11' => (string) ($bc20->pos_bc11 ?? ($payload['posBc11'] ?? '')),
                'subpos_bc11' => (string) ($bc20->subpos_bc11 ?? ($payload['subposBc11'] ?? '')),
                'subsubpos_bc11' => (string) ($payload['subsubposBc11'] ?? ''),
                'cara_angkut' => (string) ($angkut['kodeCaraAngkut'] ?? ($shipment?->cara_angkut ?? '1')),
                'nama_sarana_pengangkut' => (string) ($angkut['namaPengangkut'] ?? ($shipment?->nama_kapal ?? '')),
                'nomor_voyage' => (string) ($angkut['nomorPengangkut'] ?? ($shipment?->voyage_no ?? '')),
                'bendera_kapal' => (string) ($angkut['kodeBendera'] ?? ''),
                'tanggal_tiba' => $bc20->tanggal_tiba?->format('Y-m-d') ?? (string) ($payload['tanggalTiba'] ?? date('Y-m-d')),
                'pelabuhan_muat' => (string) ($payload['kodePelMuat'] ?? ($shipment?->pelabuhan_muat ?? '')),
                'pelabuhan_transit' => (string) ($payload['kodePelTransit'] ?? ''),
                'pelabuhan_bongkar' => (string) ($payload['kodePelTujuan'] ?? ($shipment?->pelabuhan_bongkar ?? '')),
                'kode_tps' => (string) ($bc20->kode_tps ?? ($payload['kodeTps'] ?? '')),
                'noa_document_id' => $payload['noaDocumentId'] ?? null,
            ],
            'kemasan' => array_values($payload['kemasan'] ?? [[
                'seriKemasan' => 1,
                'kodeJenisKemasan' => 'CT',
                'jumlahKemasan' => (int) ($bc20->total_kemasan ?? 0),
                'merkKemasan' => '-',
            ]]),
            'kontainer' => !empty($payload['kontainer'])
                ? array_values($payload['kontainer'])
                : (!empty($shipment?->nomor_kontainer) ? (function () use ($shipment): array {
                    preg_match_all('/\b([A-Z]{4}\s*[0-9]{7})\b/i', (string) $shipment->nomor_kontainer, $cm);
                    $nums = !empty($cm[1])
                        ? array_values(array_unique(array_map(fn ($v) => strtoupper(preg_replace('/\s+/', '', $v)), $cm[1])))
                        : array_values(array_filter(array_map('trim', explode(',', (string) $shipment->nomor_kontainer))));
                    return array_values(array_map(fn ($num, $idx) => [
                        'seriKontainer' => $idx + 1,
                        'nomorKontainer' => $num,
                        'kodeUkuranKontainer' => '40',
                        'kodeJenisKontainer' => '8',
                        'kodeTipeKontainer' => '1',
                    ], $nums, array_keys($nums)));
                })() : []),
            'transaksi' => [
                'kode_valuta' => (string) ($bc20->kode_valuta ?? 'USD'),
                'ndbm_kurs' => (float) ($bc20->ndbm_kurs ?? 15850),
                'kode_jenis_nilai' => (string) ($payload['kodeJenisNilai'] ?? 'KMD'),
                'kode_incoterm' => (string) ($payload['kodeIncoterm'] ?? 'FOB'),
                'fob' => (float) ($header['fob'] ?? ($payload['fob'] ?? ($bc20->total_nilai ?? 0))),
                'biaya_tambahan' => (float) ($payload['biayaTambahan'] ?? 0),
                'biaya_pengurang' => (float) ($payload['biayaPengurang'] ?? 0),
                'freight' => (float) ($header['freight'] ?? ($payload['freight'] ?? 0)),
                'kode_asuransi' => (string) ($payload['kodeAsuransi'] ?? 'LN'),
                'asuransi' => (float) ($header['asuransi'] ?? ($payload['asuransi'] ?? 0)),
                'vd' => (float) ($payload['vd'] ?? 0),
                'bruto' => (float) ($bc20->total_bruto ?? ($payload['bruto'] ?? 0)),
                'netto' => (float) ($bc20->total_netto ?? ($payload['netto'] ?? 0)),
                'freight_document_id' => $payload['freightDocumentId'] ?? null,
            ],
            'barang' => $formattedBarang,
            'pungutan' => $pungutanDefault,
            'pernyataan' => [
                'nama_ttd' => trim((string) ($payload['namaTtd'] ?? '')) !== '' ? trim((string) $payload['namaTtd']) : 'JOHANA MEGAWATI',
                'tanggal_ttd' => (string) ($payload['tanggalTtd'] ?? date('Y-m-d')),
                'kota_ttd' => (string) ($payload['kotaTtd'] ?? 'JAKARTA'),
                'jabatan_ttd' => (string) ($payload['jabatanTtd'] ?? 'KUASA PENGUSAHA / PPJK'),
            ],
        ];
    }

    /**
     * Petakan state JSON 9 tahap menjadi array input bagi DocumentBC20Service::buildPayload()
     */
    protected function mergeWizardPayloadToBuildInput(array $w, CeisaDocument $bc20): array
    {
        $h = $w['header'] ?? [];
        $e = $w['entitas'] ?? [];
        $p = $w['pengangkut'] ?? [];
        $t = $w['transaksi'] ?? [];
        $ttd = $w['pernyataan'] ?? [];
        $docs = $w['dokumen'] ?? [];

        $invDoc = collect($docs)->firstWhere('kodeDokumen', '380');

        return [
            'kode_kantor' => $h['kode_kantor'] ?? $bc20->kode_kantor,
            'pelabuhan_bongkar' => $p['pelabuhan_bongkar'] ?? ($h['pelabuhan_bongkar'] ?? 'IDTPP'),
            'pelabuhan_muat' => $p['pelabuhan_muat'] ?? '',
            'pelabuhan_transit' => $p['pelabuhan_transit'] ?? null,
            'kode_jenis_prosedur' => $h['kode_jenis_prosedur'] ?? '1',
            'kode_jenis_impor' => $h['kode_jenis_impor'] ?? '1',
            'kode_cara_bayar' => $h['kode_cara_bayar'] ?? '1',

            'importir_jenis_identitas' => $e['importir_jenis_identitas'] ?? '6',
            'importir_npwp' => $e['importir_npwp'] ?? $bc20->npwp_perusahaan_lokal,
            'importir_nama' => $e['importir_nama'] ?? $bc20->nama_perusahaan_lokal,
            'importir_status' => $e['importir_status'] ?? 'LAINNYA',
            'importir_api' => $e['importir_api'] ?? '01',
            'importir_nib' => $e['importir_nib'] ?? config('ceisa.company.nib'),
            'importir_alamat' => $e['importir_alamat'] ?? config('ceisa.company.address'),

            'pemilik_jenis_identitas' => $e['pemilik_jenis_identitas'] ?? '6',
            'pemilik_npwp' => $e['pemilik_npwp'] ?? ($e['importir_npwp'] ?? null),
            'pemilik_nama' => $e['pemilik_nama'] ?? ($e['importir_nama'] ?? null),
            'pemilik_alamat' => $e['pemilik_alamat'] ?? ($e['importir_alamat'] ?? null),
            'kode_afiliasi' => $e['kode_afiliasi'] ?? 'TAH',

            'pemusatan_jenis_identitas' => $e['pemusatan_jenis_identitas'] ?? '6',
            'pemusatan_npwp' => $e['pemusatan_npwp'] ?? ($e['importir_npwp'] ?? null),
            'pemusatan_nama' => $e['pemusatan_nama'] ?? ($e['importir_nama'] ?? null),
            'pemusatan_alamat' => $e['pemusatan_alamat'] ?? ($e['importir_alamat'] ?? null),

            'supplier_nama' => $e['supplier_nama'] ?? $bc20->nama_mitra_luar_negeri,
            'supplier_negara' => $e['supplier_negara'] ?? $bc20->negara_mitra_luar_negeri,
            'supplier_alamat' => $e['supplier_alamat'] ?? 'Overseas Address',

            'seller_nama' => $e['seller_nama'] ?? ($e['supplier_nama'] ?? $bc20->nama_mitra_luar_negeri),
            'seller_negara' => $e['seller_negara'] ?? ($e['supplier_negara'] ?? $bc20->negara_mitra_luar_negeri),
            'seller_alamat' => $e['seller_alamat'] ?? ($e['supplier_alamat'] ?? 'Overseas Address'),

            'ppjk_jenis_identitas' => $e['ppjk_jenis_identitas'] ?? '6',
            'ppjk_npwp' => $e['ppjk_npwp'] ?? config('ceisa.company.npwp'),
            'ppjk_nama' => $e['ppjk_nama'] ?? config('ceisa.company.name'),
            'ppjk_alamat' => $e['ppjk_alamat'] ?? config('ceisa.company.address'),

            'dokumen' => array_values(array_map(function ($d, $idx) {
                return [
                    'seriDokumen' => $idx + 1,
                    'kodeDokumen' => (string) ($d['kodeDokumen'] ?? '380'),
                    'nomorDokumen' => (string) ($d['nomorDokumen'] ?? ''),
                    'tanggalDokumen' => (string) ($d['tanggalDokumen'] ?? date('Y-m-d')),
                    'shipmentDocumentId' => $d['shipmentDocumentId'] ?? null,
                    'ecooStatus' => (string) ($d['ecooStatus'] ?? '-'),
                    'linkedSeri' => (string) ($d['linkedSeri'] ?? ''),
                ];
            }, $docs, array_keys($docs))),
            'invoice_no' => $invDoc['nomorDokumen'] ?? ('INV/' . date('Ymd')),
            'invoice_date' => $invDoc['tanggalDokumen'] ?? date('Y-m-d'),

            'kode_tutup_pu' => $p['kode_tutup_pu'] ?? '11',
            'nomor_bc11' => $p['nomor_bc11'] ?? null,
            'tanggal_bc11' => $p['tanggal_bc11'] ?? null,
            'pos_bc11' => $p['pos_bc11'] ?? null,
            'subpos_bc11' => $p['subpos_bc11'] ?? null,
            'subsubpos_bc11' => $p['subsubpos_bc11'] ?? null,
            'cara_angkut' => $p['cara_angkut'] ?? '1',
            'nama_sarana_pengangkut' => $p['nama_sarana_pengangkut'] ?? '',
            'nomor_voyage' => $p['nomor_voyage'] ?? '',
            'bendera_kapal' => $p['bendera_kapal'] ?? '',
            'tanggal_tiba' => $p['tanggal_tiba'] ?? null,
            'kode_tps' => $p['kode_tps'] ?? null,
            'noa_document_id' => $p['noa_document_id'] ?? null,

            'kemasan' => $w['kemasan'] ?? [],
            'kontainer' => $w['kontainer'] ?? [],

            'kode_valuta' => $t['kode_valuta'] ?? $bc20->kode_valuta,
            'ndbm_kurs' => (float) ($t['ndbm_kurs'] ?? $bc20->ndbm_kurs),
            'kode_jenis_nilai' => $t['kode_jenis_nilai'] ?? 'KMD',
            'kode_incoterm' => $t['kode_incoterm'] ?? 'FOB',
            'fob' => (float) ($t['fob'] ?? 0),
            'biaya_tambahan' => (float) ($t['biaya_tambahan'] ?? 0),
            'biaya_pengurang' => (float) ($t['biaya_pengurang'] ?? 0),
            'freight' => (float) ($t['freight'] ?? 0),
            'kode_asuransi' => $t['kode_asuransi'] ?? 'LN',
            'asuransi' => (float) ($t['asuransi'] ?? 0),
            'vd' => (float) ($t['vd'] ?? 0),
            'bruto' => (float) ($t['bruto'] ?? 0),
            'netto' => (float) ($t['netto'] ?? 0),
            'freight_document_id' => $t['freight_document_id'] ?? null,

            'barang' => $w['barang'] ?? [],

            'nama_ttd' => trim((string) ($ttd['nama_ttd'] ?? '')) !== '' ? trim((string) $ttd['nama_ttd']) : 'JOHANA MEGAWATI',
            'tanggal_ttd' => $ttd['tanggal_ttd'] ?? date('Y-m-d'),
            'kota_ttd' => $ttd['kota_ttd'] ?? 'JAKARTA',
            'jabatan_ttd' => $ttd['jabatan_ttd'] ?? 'DIREKTUR',
        ];
    }

    /**
     * Unduh payload resmi CEISA 4.0 BC 2.0 dalam format JSON terstruktur sesuai OpenAPI DJBC.
     */
    public function exportJson(CeisaDocument $bc20, \Illuminate\Http\Request $request)
    {
        $this->ensureBc20($bc20);
        $rawPayload = $bc20->raw_payload ?? [];
        $serialized = \App\Services\Ceisa\CeisaPayloadSerializer::serialize($rawPayload, '20');
        $schemaCheck = \App\Services\Ceisa\CeisaPayloadSerializer::validateOfficialSchema($serialized, '20');
        $outputPayload = $request->boolean('raw') ? $rawPayload : $serialized;
        $filename = 'CEISA-BC20-' . preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $bc20->nomor_aju) . '.json';

        return response(
            json_encode($outputPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            200,
            [
                'Content-Type' => 'application/json; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'X-CEISA-Schema-Version' => $schemaCheck['schema_version'],
                'X-CEISA-Schema-Valid' => $schemaCheck['valid'] ? 'true' : 'false',
            ]
        );
    }

    /**
     * Gandakan (Clone) dokumen BC 2.0 menjadi DRAFT baru untuk import berulang.
     */
    public function cloneDraft(CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);
        $user = auth()->user();

        $oldPayload = $bc20->raw_payload ?? [];
        $newNomorAju = DocumentBC20Service::generateNomorAju($bc20->kode_kantor);

        $newPayload = $oldPayload;
        $newPayload['nomorAju'] = $newNomorAju;
        $newPayload['tanggalAju'] = date('Y-m-d');
        $newPayload['tanggalTtd'] = date('Y-m-d');
        if (isset($newPayload['header']) && is_array($newPayload['header'])) {
            $newPayload['header']['nomorAju'] = $newNomorAju;
        }
        // Reset manifes BC 1.1 & dokumen lampiran ID agar tidak menautkan file shipment lama
        $newPayload['nomorBc11'] = null;
        $newPayload['tanggalBc11'] = null;
        $newPayload['posBc11'] = null;
        $newPayload['subposBc11'] = null;
        $newPayload['noaDocumentId'] = null;
        $newPayload['freightDocumentId'] = null;
        if (!empty($newPayload['dokumen']) && is_array($newPayload['dokumen'])) {
            foreach ($newPayload['dokumen'] as &$dok) {
                $dok['shipmentDocumentId'] = null;
            }
            unset($dok);
        }

        $cloned = CeisaDocument::create([
            'nomor_aju' => $newNomorAju,
            'jenis_dokumen' => '20',
            'kode_kantor' => $bc20->kode_kantor,
            'nama_kantor' => $bc20->nama_kantor,
            'status' => 'DRAFT',
            'status_description' => "Draft BC 2.0 hasil duplikasi dari Nomor Aju {$bc20->nomor_aju} oleh " . ($user?->name ?? 'System') . '.',
            'kode_valuta' => $bc20->kode_valuta,
            'ndbm_kurs' => $bc20->ndbm_kurs,
            'total_nilai' => $bc20->total_nilai,
            'total_nilai_idr' => $bc20->total_nilai_idr,
            'total_bruto' => $bc20->total_bruto,
            'total_netto' => $bc20->total_netto,
            'total_kemasan' => $bc20->total_kemasan,
            'total_kontainer' => $bc20->total_kontainer,
            'total_barang' => $bc20->total_barang,
            'total_billing' => $bc20->total_billing,
            'nama_perusahaan_lokal' => $bc20->nama_perusahaan_lokal,
            'npwp_perusahaan_lokal' => $bc20->npwp_perusahaan_lokal,
            'nama_mitra_luar_negeri' => $bc20->nama_mitra_luar_negeri,
            'negara_mitra_luar_negeri' => $bc20->negara_mitra_luar_negeri,
            'kode_tps' => $bc20->kode_tps,
            'raw_payload' => $newPayload,
            'is_schema_valid' => false,
            'schema_validation_message' => 'Draft hasil clone — silakan perbarui nomor Invoice/B/L, BC 1.1, dan lakukan Pre-Check.',
        ]);

        return redirect()->route('bc20.edit', $cloned->id)
            ->with('success', "Draft BC 2.0 berhasil digandakan dari {$bc20->nomor_aju} menjadi Nomor Aju baru: {$newNomorAju}");
    }

    /**
     * Audit kepatuhan & rekonsiliasi real-time langsung dari state Wizard BC 2.0 (AJAX).
     */
    public function complianceCheck(Request $request, CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);

        $wizardInput = $request->input('wizard_payload');
        if (is_string($wizardInput)) {
            $decoded = json_decode($wizardInput, true);
            $wizardInput = is_array($decoded) ? $decoded : null;
        }

        if (is_array($wizardInput)) {
            $inputData = $this->mergeWizardPayloadToBuildInput($wizardInput, $bc20);
            $inputData['nomor_aju'] = $bc20->nomor_aju;
        \App\Models\CeisaReference::syncFromData($inputData);
            $payload = DocumentBC20Service::buildPayload($inputData);
        } else {
            $payload = $bc20->raw_payload ?? [];
        }

        $compliance = DocumentBC20Service::validateCompliance($payload);

        return response()->json([
            'success' => true,
            'compliance' => $compliance,
            'pungutan' => $payload['pungutan'] ?? [],
            'header' => $payload['header'] ?? [],
        ]);
    }

    /**
     * Mengembalikan status dokumen setelah kirim CEISA kembali ke DRAFT
     * Hak Akses: document.edit_after_ceisa
     */
    public function reopenDraft(CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);
        if ($bc20->isBillingLocked()) {
            return redirect()->route('bc20.show', $bc20->id)
                ->with('error', "Dokumen tidak dapat dikembalikan ke DRAFT karena Kode Billing Kepabeanan telah diterbitkan oleh CEISA DJBC. Dokumen terkunci permanen untuk menjaga integritas data fiskal.");
        }

        $user = auth()->user();

        if (!$user->isSuperAdmin() && !$user->hasPermission('document.edit_after_ceisa')) {
            abort(403, 'Akses Ditolak: Anda memerlukan hak akses izin "document.edit_after_ceisa" untuk membuka kembali dokumen yang sudah terkirim ke status DRAFT.');
        }

        $prevStatus = $bc20->status;
        $this->documentService->recordVersionSnapshot(
            $bc20,
            'REOPEN_DRAFT',
            'Dokumen dibuka kembali ke status DRAFT oleh ' . $user->name,
            $prevStatus,
            'DRAFT'
        );

        $bc20->update([
            'status' => 'DRAFT',
            'status_description' => 'Dokumen dibuka kembali ke status DRAFT oleh ' . $user->name . ' (Status sebelumnya: ' . $prevStatus . ') untuk revisi/perbaikan data.',
            'is_schema_valid' => false,
            'schema_validation_message' => 'Status dikembalikan ke DRAFT. Silakan lakukan validasi skema ulang sebelum pengiriman berikutnya.',
            'version_number' => max(1, ((int) $bc20->version_number) + 1),
        ]);

        CeisaApiLog::create([
            'nomor_aju' => $bc20->nomor_aju,
            'endpoint' => '/document/bc-20/reopen-draft',
            'method' => 'POST',
            'status_code' => 200,
            'request_header' => ['user_id' => $user->id, 'user_name' => $user->name],
            'request_body' => ['status_lama' => $prevStatus],
            'response_body' => ['message' => 'Dokumen berhasil dikembalikan ke status DRAFT.'],
            'duration_ms' => 0,
            'is_success' => true,
        ]);

        if ($bc20->shipment && in_array($bc20->shipment->status_tahap, ['CEISA_SUBMITTED', 'BILLING_ISSUED'])) {
            $bc20->shipment->update([
                'status_tahap' => 'DRAFT_REVIEW',
            ]);
        }

        return redirect()->route('bc20.show', $bc20->id)
            ->with('success', "Dokumen BC 2.0 berhasil dikembalikan ke status DRAFT. Anda kini dapat mengedit data.");
    }
}
