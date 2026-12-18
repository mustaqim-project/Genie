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
    use \App\Http\Controllers\Concerns\HandlesCustomsWizardSharedTrait;
    use \App\Http\Controllers\Concerns\HandlesBc20WizardTrait;

    protected CeisaDocumentService $documentService;
    protected \App\Services\Ceisa\CeisaKursService $kursService;
    protected \App\Services\Shipment\ShipmentWorkflowService $workflowService;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:document.view', only: ['index', 'show', 'downloadCeisaResponPdf']),
            new Middleware('permission:document.export|document.view', only: ['exportJson']),
            new Middleware('permission:document.create', only: ['create', 'store', 'cloneDraft']),
            new Middleware('permission:document.create|document.edit|document.delete', only: ['destroy']),
            new Middleware('permission:document.create|document.edit|document.edit_after_ceisa', only: ['detectCarrier']),
            new Middleware('permission:document.edit|document.edit_after_ceisa', only: ['edit', 'update', 'uploadWizardDocument', 'uploadWizardBundle', 'resyncExtraction', 'complianceCheck']),
            new Middleware('permission:document.edit_after_ceisa', only: ['reopenDraft']),
            new Middleware('permission:ceisa.submit|document.verify', only: ['verifyCeisaSubmission']),
            new Middleware('permission:document.edit|document.edit_after_ceisa|ceisa.submit', only: ['pullFromCeisa']),
            new Middleware('permission:document.edit|document.edit_after_ceisa|ceisa.submit|finance.manage', only: ['updateBilling']),
            new Middleware('permission:document.create|ceisa.submit', only: ['pullByNomorAju']),
            new Middleware('permission:ceisa.submit', only: ['submit', 'retrySubmit', 'checkSchema', 'checkStatus', 'fetchResponse', 'submitFinal']),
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
                    ->orWhereHas('shipment.client', fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                    ->orWhere('kode_billing', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('jalur')) {
            $query->where('jalur', strtoupper((string) $request->jalur));
        }

        // Hitung statistik Lartas produk & dokumen secara hemat memori (chunked + cached)
        $lartasKpi = $this->getCachedLartasKpiStats('20');
        $lartasDocsCount = $lartasKpi['lartasDocsCount'];
        $lartasProductsCount = $lartasKpi['lartasProductsCount'];
        $nonLartasDocsCount = $lartasKpi['nonLartasDocsCount'];

        $filterLartas = $request->lartas;
        $documents = $this->paginateCeisaDocumentsWithLartasFilter($query, $request, 10);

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
        $defaultNomorAju = DocumentBC20Service::previewNomorAju();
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
            'kode_jenis_impor' => 'nullable|string|max:5',
            'kode_jenis_prosedur' => 'nullable|string|max:5',
            'kode_cara_bayar' => 'nullable|string|max:5',
            'kode_tutup_pu' => 'nullable|string|max:5',
            'kode_incoterm' => 'nullable|string|max:10',
            'kode_asuransi' => 'nullable|string|max:5',
            'kode_jenis_nilai' => 'nullable|string|max:10',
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
            'importir_api' => 'nullable|string|max:5',
            'importir_jenis_identitas' => 'nullable|string|max:5',
            'importir_status' => 'nullable|string|max:30',
            'importir_nib' => 'nullable|string|max:30',
            'importir_alamat' => 'nullable|string|max:500',
            'invoice_no' => 'required_without:dokumen|nullable|string|max:100',
            'invoice_date' => 'required_without:dokumen|nullable|date',
            'bl_no' => 'nullable|string|max:100',
            'bl_date' => 'nullable|date',
            'pl_no' => 'nullable|string|max:100',
            'pl_date' => 'nullable|date',
            'nama_sarana_pengangkut' => 'required|string|max:255',
            'nomor_voyage' => 'nullable|string|max:50',
            'bendera_kapal' => 'nullable|string|max:5',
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
            'dokumen' => 'nullable|array',
            'kemasan' => 'nullable|array',
            'kontainer' => 'nullable|array',
            'nama_ttd' => 'nullable|string|max:120',
            'jabatan_ttd' => 'nullable|string|max:120',
            'kota_ttd' => 'nullable|string|max:100',
            'tanggal_ttd' => 'nullable|date',
            'barang' => 'required|array|min:1',
        ]);

        $nomorAju = DocumentBC20Service::generateNomorAju($validated['kode_kantor']);
        $validated['nomor_aju'] = $nomorAju;

        // Susun Payload CEISA
        $payload = DocumentBC20Service::buildPayload($validated);

        $cif = $payload['header']['cif'];
        $cifRupiah = $payload['header']['cifRupiah'];
        $kantorName = \App\Models\CeisaReference::resolveKantorName($validated['kode_kantor']);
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
                $this->workflowService->syncShipmentFromCeisaDocument($doc->fresh(), $shipment);
            }
        } else {
            $this->workflowService->ensureShipmentForCeisaDocument($doc);
        }

        $this->recordWizardDraftKpi($doc->fresh(), $request, false);

        return redirect()->route('bc20.show', $doc->id)
            ->with('success', "Dokumen BC 2.0 (PIB) & Delivery Order (DO) otomatis berhasil dibuat dengan Nomor Aju: {$nomorAju}");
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

        $dokumenRef = \App\Models\CeisaReference::dokumenNameMap();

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
            'canSubmitCeisa',
            'dokumenRef'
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
     * Step 6 Tim Dok Drafter: Cek ulang & konfirmasi kesesuaian hasil submit CEISA sebelum Submit Final PIB.
     */
    public function verifyCeisaSubmission(Request $request, CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);

        return $this->handleVerifyCeisaSubmission($request, $bc20);
    }

    /**
     * Step 7 Tim Dok Drafter: Submit PIB Final (isFinal=true) setelah verifikasi ulang.
     */
    public function submitFinal(Request $request, CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);

        return $this->handleFinalCeisaSubmit($request, $bc20);
    }

    /**
     * Tarik data paralel dari CEISA 4.0 menggunakan Nomor Aju untuk memperbarui dokumen PIB BC 2.0 & status internal GENIE.
     */
    public function pullFromCeisa(Request $request, CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);

        return $this->handlePullFromCeisa($request, $bc20);
    }

    /**
     * Tarik data CEISA berdasarkan Nomor Aju dan buat langsung dokumen BC 2.0 + Shipment ke GENIE.
     */
    public function pullByNomorAju(Request $request)
    {
        return $this->handlePullByNomorAju($request, '20');
    }

    /**
     * Unduh file PDF lampiran respon resmi CEISA berdasarkan index item `dataRespon` tersimpan.
     */
    public function downloadCeisaResponPdf(Request $request, CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);

        return $this->handleDownloadCeisaResponPdf($request, $bc20);
    }

    /**
     * Catat atau perbarui Kode Billing MPN G3 secara manual jika respon portal belum muncul di API.
     */
    public function updateBilling(Request $request, CeisaDocument $bc20)
    {
        $this->ensureBc20($bc20);

        return $this->handleUpdateBilling($request, $bc20);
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
        $docKantor = \App\Models\CeisaReference::normalizeKodeKantor($bc20->kode_kantor);
        if ($docKantor !== null && !array_key_exists($docKantor, $kantorList)) {
            $kantorList[$docKantor] = \App\Models\CeisaReference::resolveKantorName($docKantor, $bc20->nama_kantor);
        }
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
        $lartasRequirementsMap = $this->buildLartasRequirementsMap($wizardState['barang'] ?? $barangList);
        $initialCompliance = DocumentBC20Service::validateCompliance($payload, $lartasRequirementsMap);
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
            'lartasRequirementsMap',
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
        if ($guardResponse = $this->guardCustomsDocumentMutation($bc20, $request, false, 'bc20.show')) {
            return $guardResponse;
        }

        $user = auth()->user();
        $isDraft = (strtoupper((string) $bc20->status) === 'DRAFT');

        $wizardInput = $request->input('wizard_payload');
        if (is_string($wizardInput)) {
            $decoded = json_decode($wizardInput, true);
            $wizardInput = is_array($decoded) ? $decoded : null;
        }

        $priorPayload = is_array($bc20->raw_payload) ? $bc20->raw_payload : [];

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
                'nomor_voyage' => 'nullable|string|max:50',
                'cara_angkut' => 'nullable|string|max:5',
                'pelabuhan_muat' => 'required|string|max:10',
                'pelabuhan_bongkar' => 'required|string|max:10',
                'nomor_bc11' => 'nullable|string|max:50',
                'tanggal_bc11' => 'nullable|date',
                'pos_bc11' => 'nullable|string|max:20',
                'subpos_bc11' => 'nullable|string|max:20',
                'kode_tps' => 'nullable|string|max:20',
                'tanggal_tiba' => 'nullable|date',
                'bl_no' => 'nullable|string|max:100',
                'bl_date' => 'nullable|date',
                'nomor_kontainer' => 'nullable|string|max:500',
                'kontainer' => 'nullable|array',
                'kemasan' => 'nullable|array',
                'dokumen' => 'nullable|array',
                'importir_nama' => 'nullable|string|max:255',
                'importir_npwp' => 'nullable|string|max:30',
                'importir_alamat' => 'nullable|string|max:500',
                'importir_nib' => 'nullable|string|max:50',
                'barang' => 'required|array|min:1',
            ]);
            $inputData = $validated;
            $inputData['jumlah_kemasan'] = $request->input('jumlah_kemasan', $bc20->total_kemasan);
            if (!isset($inputData['dokumen']) && empty($inputData['bl_no']) && !empty($priorPayload['dokumen']) && is_array($priorPayload['dokumen'])) {
                $existingBlDoc = collect($priorPayload['dokumen'])->first(
                    fn ($d) => is_array($d) && in_array((string) ($d['kodeDokumen'] ?? ''), ['705', '740', '704', '741'], true) && trim((string) ($d['nomorDokumen'] ?? '')) !== ''
                );
                if (is_array($existingBlDoc)) {
                    $inputData['bl_no'] = $existingBlDoc['nomorDokumen'];
                    $inputData['bl_date'] = $existingBlDoc['tanggalDokumen'] ?? null;
                }
            }
            if (!isset($inputData['kontainer']) && empty($inputData['nomor_kontainer']) && !empty($priorPayload['kontainer']) && is_array($priorPayload['kontainer'])) {
                $inputData['kontainer'] = $priorPayload['kontainer'];
            }
            $barangArray = $validated['barang'];
        }

        $inputData['nomor_aju'] = $bc20->nomor_aju;
        \App\Models\CeisaReference::syncFromData($inputData);

        // Susun Payload CEISA 9 Tahap
        $payload = DocumentBC20Service::buildPayload($inputData);
        $schemaLabel = is_array($wizardInput) ? ($wizardInput['header']['detected_schema_label'] ?? null) : null;
        $schemaBadges = is_array($wizardInput) ? ($wizardInput['header']['detected_schema_badges'] ?? null) : null;
        if (!empty($schemaLabel ?? ($priorPayload['detectedSchemaLabel'] ?? null))) {
            $payload['detectedSchemaLabel'] = (string) ($schemaLabel ?? $priorPayload['detectedSchemaLabel']);
        }
        if (!empty($schemaBadges ?? ($priorPayload['detectedSchemaBadges'] ?? null))) {
            $payload['detectedSchemaBadges'] = array_values((array) ($schemaBadges ?? $priorPayload['detectedSchemaBadges']));
        }
        $compliance = DocumentBC20Service::validateCompliance($payload);

        $cif = $payload['header']['cif'];
        $cifRupiah = $payload['header']['cifRupiah'];
        $kodeKantor = \App\Models\CeisaReference::normalizeKodeKantor($inputData['kode_kantor'] ?? $bc20->kode_kantor) ?? $bc20->kode_kantor;
        $kantorName = \App\Models\CeisaReference::resolveKantorName($kodeKantor, $bc20->nama_kantor);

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

        // Sinkronkan lengkap ke shipment (/core/do & /core/traffic) jika ada relasi
        if ($bc20->shipment) {
            $this->workflowService->syncShipmentFromCeisaDocument($bc20->fresh(), $bc20->shipment, true);
        }

        $this->recordWizardDraftKpi($bc20->fresh(), $request, true);

        if (!$isDraft) {
            $this->documentService->recordVersionSnapshot(
                $bc20->fresh(),
                'POST_CEISA_EDIT',
                'Revisi data pabean BC 2.0 pasca-kirim CEISA oleh ' . ($user->name ?? 'System'),
                $bc20->status,
                $bc20->status,
                $payload
            );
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
        if ($guardResponse = $this->guardCustomsDocumentMutation($bc20, $request, true)) {
            return $guardResponse;
        }
        $validated = $request->validate([
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,txt,csv|max:10240',
            'kode_dokumen' => 'nullable|string|max:10',
            'nama_dokumen' => 'nullable|string|max:200',
            'nomor_dokumen' => 'nullable|string|max:100',
            'tanggal_dokumen' => 'nullable|date',
            'purpose' => 'nullable|string|in:dokumen,noa,freight',
            'doc_index' => 'nullable|integer',
            'use_ai' => 'nullable',
            'ai_model' => 'nullable|string|max:100',
        ]);

        $shipment = $bc20->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc20);
        $file = $request->file('file');
        $kodeDokInput = trim((string) ($validated['kode_dokumen'] ?? ''));
        $autoClass = null;
        if ($kodeDokInput === '' || strtolower($kodeDokInput) === 'auto') {
            $autoClass = $this->classifyFileForCustoms(
                $file->getClientOriginalName(),
                $extractionService->extractTextFromFile($file),
                false
            );
            $kodeDok = $autoClass['kode_dokumen'];
        } else {
            $kodeDok = $kodeDokInput;
        }
        $purpose = $validated['purpose'] ?? 'dokumen';

        $slot = \App\Services\Ceisa\CustomsDocumentClassifierService::mapKodeToShipmentSlot($kodeDok);

        $notePrefix = match ($purpose) {
            'noa' => 'Notice of Arrival (NOA)',
            'freight' => 'Bukti Freight',
            default => "Lampiran CEISA 2.0 Kode {$kodeDok}",
        };

        $replaceSlot = $request->has('doc_index')
            || !in_array($slot, ['ETC', 'PERIJINAN_LARTAS'], true);
        $doc = $this->workflowService->uploadDocument(
            $shipment,
            $slot,
            $file,
            "{$notePrefix}: " . ($validated['nomor_dokumen'] ?? $file->getClientOriginalName()),
            $replaceSlot
        );

        $previewEntry = $this->formatPreviewFileEntry($shipment, $doc);
        $docEntry = [
            'kodeDokumen' => $kodeDok,
            'namaDokumen' => trim((string) ($validated['nama_dokumen'] ?? '')) ?: ($autoClass['label'] ?? ''),
            'nomorDokumen' => ($validated['nomor_dokumen'] ?? null) ?: ($autoClass['nomor_dokumen'] ?? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)),
            'tanggalDokumen' => ($validated['tanggal_dokumen'] ?? null) ?: ($autoClass['tanggal_dokumen'] ?? date('Y-m-d')),
            'shipmentDocumentId' => $doc->id,
            'ecooStatus' => in_array($kodeDok, \App\Services\Ceisa\CustomsDocumentClassifierService::SKA_CODES, true) ? 'Valid / Linked' : '-',
            'kodeFasilitas' => $autoClass['extracted_fields']['kode_fasilitas'] ?? '',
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
                    $isSkaUploaded = in_array($kodeDok, \App\Services\Ceisa\CustomsDocumentClassifierService::SKA_CODES, true);
                    if (empty($validated['nomor_dokumen'])) {
                        if ($kodeDok === '380' && !empty($dokNomor['invoice'])) {
                            $docEntry['nomorDokumen'] = $dokNomor['invoice'];
                        } elseif ($kodeDok === '217' && !empty($dokNomor['packing_list'])) {
                            $docEntry['nomorDokumen'] = $dokNomor['packing_list'];
                        } elseif (in_array($kodeDok, ['704', '705', '740', '741'], true) && !empty($dokNomor['bl'])) {
                            $docEntry['nomorDokumen'] = $dokNomor['bl'];
                        } elseif ($isSkaUploaded && !empty($dokNomor['coo'])) {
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
                        } elseif ($isSkaUploaded && !empty($dokNomor['tgl_coo'])) {
                            $docEntry['tanggalDokumen'] = $dokNomor['tgl_coo'];
                        }
                    }
                    if ($isSkaUploaded && empty($docEntry['kodeFasilitas']) && !empty($dokNomor['coo_kode_fasilitas'])) {
                        $docEntry['kodeFasilitas'] = $dokNomor['coo_kode_fasilitas'];
                    }

                    // Cegah menimpa/menduplikasi daftar barang saat user hanya mengunggah dokumen non-barang (Form E, B/L, Asuransi, Lartas)
                    $existingBarangPayload = is_array($bc20->raw_payload['barang'] ?? null) ? $bc20->raw_payload['barang'] : [];
                    $isItemSourceDoc = in_array($kodeDok, ['380', '217', '325', '804'], true);
                    if (!$isItemSourceDoc && !empty($existingBarangPayload) && !$this->shouldReplaceBarangPayload($existingBarangPayload)) {
                        $syncPayload['sync_data']['replace_items'] = false;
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
        if ($guardResponse = $this->guardCustomsDocumentMutation($bc20, $request, true)) {
            return $guardResponse;
        }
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
        $detectedFilesMeta = [];
        $replacedSlotsInBundle = [];
        $seenBundleHashes = [];

        foreach ($filesToProcess as $file) {
            $realUploadPath = $file->getRealPath() ?: $file->getPathname();
            if ($realUploadPath && is_file($realUploadPath)) {
                $uploadHash = @hash_file('sha256', $realUploadPath);
                if ($uploadHash !== false && isset($seenBundleHashes[$uploadHash])) {
                    continue;
                }
                if ($uploadHash !== false) {
                    $seenBundleHashes[$uploadHash] = true;
                }
            }
            $origName = $file->getClientOriginalName();
            $text = $extractionService->extractTextFromFile($file);

            $classification = $this->classifyFileForCustoms($origName, $text, false);
            $kodeDok = $classification['kode_dokumen'];
            $slot = $classification['slot'];
            $nomorDok = $classification['nomor_dokumen'];
            $tglDok = $classification['tanggal_dokumen'];
            $label = $classification['label'];
            $isSkaDoc = in_array($kodeDok, \App\Services\Ceisa\CustomsDocumentClassifierService::SKA_CODES, true);
            $kodeFasilitas = (string) ($classification['extracted_fields']['kode_fasilitas'] ?? '');

            $detectedFilesMeta[] = [
                'filename' => $origName,
                'kode_dokumen' => $kodeDok,
                'label' => $label,
                'category' => $classification['category'] ?? '',
                'nomor_dokumen' => $nomorDok,
                'tanggal_dokumen' => $tglDok,
                'confidence' => $classification['confidence'] ?? 80,
                'placement' => $classification['placement'] ?? \App\Services\Ceisa\CustomsDocumentClassifierService::placementFor($kodeDok),
            ];

            $shouldReplaceSlot = !in_array($slot, ['ETC', 'PERIJINAN_LARTAS'], true)
                && empty($replacedSlotsInBundle[$slot]);
            $replacedSlotsInBundle[$slot] = true;

            $doc = $this->workflowService->uploadDocument(
                $shipment,
                $slot,
                $file,
                "{$label}: {$nomorDok}",
                $shouldReplaceSlot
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
                if (empty($currentDokumen[$matchedIdx]['namaDokumen']) && $kodeDok === '999') {
                    $currentDokumen[$matchedIdx]['namaDokumen'] = $label;
                }
                if (empty($currentDokumen[$matchedIdx]['nomorDokumen']) || $currentDokumen[$matchedIdx]['nomorDokumen'] === '-') {
                    $currentDokumen[$matchedIdx]['nomorDokumen'] = $nomorDok;
                }
                if (empty($currentDokumen[$matchedIdx]['tanggalDokumen']) || $currentDokumen[$matchedIdx]['tanggalDokumen'] === '-') {
                    $currentDokumen[$matchedIdx]['tanggalDokumen'] = $tglDok;
                }
                if ($isSkaDoc) {
                    $currentDokumen[$matchedIdx]['ecooStatus'] = 'Valid / Linked';
                    if ($kodeFasilitas !== '') {
                        $currentDokumen[$matchedIdx]['kodeFasilitas'] = $kodeFasilitas;
                    }
                }
                $matchedRows++;
            } else {
                // Tambahkan baris baru
                $currentDokumen[] = [
                    'seriDokumen' => count($currentDokumen) + 1,
                    'kodeDokumen' => $kodeDok,
                    'namaDokumen' => $kodeDok === '999' ? $label : '',
                    'nomorDokumen' => $nomorDok,
                    'tanggalDokumen' => $tglDok,
                    'shipmentDocumentId' => $doc->id,
                    'ecooStatus' => $isSkaDoc ? 'Valid / Linked' : '-',
                    'kodeFasilitas' => $kodeFasilitas,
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
            'detected_files' => $detectedFilesMeta,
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

    /**
     * Baca ulang seluruh berkas PDF/dokumen fisik tersimpan dan ekstrak data kepabeanan untuk form wizard BC 2.0
     */
    public function resyncExtraction(CeisaDocument $bc20, Request $request, \App\Services\Shipment\DocumentExtractionService $extractionService)
    {
        $this->ensureBc20($bc20);
        if ($guardResponse = $this->guardCustomsDocumentMutation($bc20, $request, true)) {
            return $guardResponse;
        }

        $request->validate([
            'use_ai' => 'nullable',
            'ai_model' => 'nullable|string|max:100',
            'scope' => 'nullable|string|in:all,header,entitas,dokumen,pengangkut,kemasan,transaksi,barang',
        ]);
        $scope = strtolower(trim((string) $request->input('scope', 'all'))) ?: 'all';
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
            $forceReplaceBarang = in_array($scope, ['all', 'barang'], true);
            $this->persistExtractedSyncToDocument($bc20, $shipment, $payload['sync_data'], $extracted, null, null, $forceReplaceBarang, $scope);
            $aiUsed = (bool) ($extracted['ai_used'] ?? false);
            $scopedSyncData = $this->filterSyncPayloadByScope($payload['sync_data'], $scope);
            $scopeLabel = $this->syncScopeLabel($scope);

            return response()->json([
                'success' => true,
                'message' => 'Berhasil menyinkronkan ' . $scopeLabel . ' dari ' . count($filePaths) . ' berkas fisik' . ($aiUsed ? ' menggunakan AI/Vision' : ' (Rule Engine)') . '.',
                'scope' => $scope,
                'scope_label' => $scopeLabel,
                'files_count' => count($filePaths),
                'sync_data' => $scopedSyncData,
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
            'schema_validation_message' => 'Draft hasil clone - silakan perbarui nomor Invoice/B/L, BC 1.1, dan lakukan Pre-Check.',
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
