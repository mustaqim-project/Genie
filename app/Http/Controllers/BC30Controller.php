<?php

namespace App\Http\Controllers;

use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\CeisaPayloadSerializer;
use App\Services\Ceisa\DocumentBC30Service;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;

class BC30Controller extends Controller implements HasMiddleware
{
    use \App\Http\Controllers\Concerns\HandlesCustomsWizardSharedTrait;
    use \App\Http\Controllers\Concerns\HandlesBc30WizardTrait;

    protected CeisaDocumentService $documentService;
    protected \App\Services\Ceisa\CeisaKursService $kursService;
    protected \App\Services\Shipment\ShipmentWorkflowService $workflowService;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:document.view', only: ['index', 'show', 'complianceCheck', 'downloadCeisaResponPdf']),
            new Middleware('permission:document.export|document.view', only: ['exportJson']),
            new Middleware('permission:document.create', only: ['create', 'store', 'cloneDraft']),
            new Middleware('permission:document.create|document.edit|document.delete', only: ['destroy']),
            new Middleware('permission:document.create|document.edit|document.edit_after_ceisa', only: ['detectCarrier']),
            new Middleware('permission:document.edit|document.edit_after_ceisa', only: ['edit', 'update', 'uploadWizardDocument', 'uploadWizardBundle', 'resyncExtraction']),
            new Middleware('permission:document.edit_after_ceisa', only: ['reopenDraft']),
            new Middleware('permission:ceisa.submit|document.verify', only: ['verifyCeisaSubmission']),
            new Middleware('permission:document.edit|document.edit_after_ceisa|ceisa.submit', only: ['pullFromCeisa']),
            new Middleware('permission:document.edit|document.edit_after_ceisa|ceisa.submit|finance.manage', only: ['updateBilling']),
            new Middleware('permission:document.create|ceisa.submit', only: ['pullByNomorAju']),
            new Middleware('permission:ceisa.submit', only: ['submit', 'retrySubmit', 'checkSchema', 'checkStatus', 'fetchResponse', 'submitFinal']),
        ];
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
     * Pastikan dokumen yang diakses benar-benar berjenis BC 3.0 (kode 30 / PEB Ekspor).
     */
    protected function ensureBc30(CeisaDocument $bc30): void
    {
        if ((string) $bc30->jenis_dokumen !== '30') {
            abort(404, 'Dokumen BC 3.0 tidak ditemukan.');
        }
    }

    /**
     * Hapus dokumen BC 3.0 berstatus DRAFT/REJECT beserta proyek & aset file dokumen terkait.
     */
    public function destroy(Request $request, CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        try {
            $result = $this->workflowService->deleteDraftCeisaDocumentAndAssets($bc30, true);
        } catch (\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
            }
            return redirect()->back()->with('error', $e->getMessage());
        }

        $label = $result['project_no'] ?? ($result['nomor_aju'] ?? $bc30->nomor_aju);
        $msg = "Draft BC 3.0 ({$label}) dan {$result['deleted_files']} aset file dokumen berhasil dihapus permanen.";

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => $msg, 'data' => $result]);
        }

        return redirect()->route('bc30.index')->with('success', $msg);
    }

    public function index(Request $request)
    {
        // Sinkronkan hanya jika ada proyek ekspor yang belum memiliki entri CeisaDocument
        $hasUnlinked = Shipment::whereIn('jenis_layanan', ['EKSPORT_BC30', 'EXPORT_BC30', 'EXPORT', 'EKSPOR'])
            ->whereNull('ceisa_document_id')
            ->exists();

        if ($hasUnlinked) {
            $unlinkedExports = Shipment::whereIn('jenis_layanan', ['EKSPORT_BC30', 'EXPORT_BC30', 'EXPORT', 'EKSPOR'])
                ->whereNull('ceisa_document_id')
                ->latest()
                ->take(25)
                ->get();

            foreach ($unlinkedExports as $shp) {
                try {
                    $this->workflowService->generateCeisaDocFromShipment($shp);
                } catch (\Throwable $e) {
                    // Abaikan jika berkas shipment belum lengkap, query tetap berjalan
                }
            }
        }

        $query = CeisaDocument::where('jenis_dokumen', '30');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('nomor_aju', 'like', "%{$search}%")
                    ->orWhere('nomor_daftar', 'like', "%{$search}%")
                    ->orWhere('nomor_sppb_npe', 'like', "%{$search}%")
                    ->orWhere('nama_mitra_luar_negeri', 'like', "%{$search}%")
                    ->orWhere('nama_perusahaan_lokal', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('jalur')) {
            $query->where('jalur', strtoupper((string) $request->jalur));
        }

        if ($request->input('integration') === 'needs_attention') {
            $query->whereIn('status', ['SUBMISSION_PENDING_RETRY', 'REJECT']);
        }

        // Hitung statistik Lartas produk & dokumen secara hemat memori (chunked + cached)
        $lartasKpi = $this->getCachedLartasKpiStats('30');
        $lartasDocsCount = $lartasKpi['lartasDocsCount'];
        $lartasProductsCount = $lartasKpi['lartasProductsCount'];
        $nonLartasDocsCount = $lartasKpi['nonLartasDocsCount'];

        $filterLartas = $request->lartas;
        $documents = $this->paginateCeisaDocumentsWithLartasFilter($query, $request, 10);

        // Konsolidasi statistik status & monitoring CEISA 4.0 dalam 1 query agregasi SQL
        $kpiRow = CeisaDocument::where('jenis_dokumen', '30')
            ->selectRaw("
                COUNT(*) as total_count,
                SUM(CASE WHEN status = 'DRAFT' THEN 1 ELSE 0 END) as draft_count,
                SUM(CASE WHEN status IN ('SUBMITTED', 'TERKIRIM') THEN 1 ELSE 0 END) as submitted_count,
                SUM(CASE WHEN status IN ('SUBMITTED', 'TERKIRIM', 'PROSES', 'PAID', 'BILLING') THEN 1 ELSE 0 END) as proses_count,
                SUM(CASE WHEN status IN ('NPE', 'SPPB', 'GATE_OUT', 'SELESAI') THEN 1 ELSE 0 END) as npe_count,
                SUM(CASE WHEN status = 'SUBMISSION_PENDING_RETRY' THEN 1 ELSE 0 END) as pending_retry_count,
                SUM(CASE WHEN status = 'REJECT' THEN 1 ELSE 0 END) as rejected_count,
                COALESCE(SUM(total_nilai_idr), 0) as total_nilai_idr
            ")
            ->first();

        $stats = [
            'total' => (int) ($kpiRow->total_count ?? 0),
            'draft' => (int) ($kpiRow->draft_count ?? 0),
            'submitted' => (int) ($kpiRow->submitted_count ?? 0),
            'proses' => (int) ($kpiRow->proses_count ?? 0),
            'npe' => (int) ($kpiRow->npe_count ?? 0),
            'approved' => (int) ($kpiRow->npe_count ?? 0),
            'pending_retry' => (int) ($kpiRow->pending_retry_count ?? 0),
            'rejected' => (int) ($kpiRow->rejected_count ?? 0),
            'needs_attention' => (int) ($kpiRow->pending_retry_count ?? 0) + (int) ($kpiRow->rejected_count ?? 0),
            'total_nilai_idr' => (float) ($kpiRow->total_nilai_idr ?? 0),
            'lartas_docs' => $lartasDocsCount,
            'lartas_products' => $lartasProductsCount,
            'non_lartas_docs' => $nonLartasDocsCount,
        ];

        // Panel Monitoring & Troubleshooting Integrasi Ekspor CEISA 4.0
        $since24h = now()->subHours(24);
        $exportAjus = CeisaDocument::where('jenis_dokumen', '30')->pluck('nomor_aju')->all();
        $logAgg = !empty($exportAjus)
            ? CeisaApiLog::whereIn('nomor_aju', $exportAjus)
                ->where('created_at', '>=', $since24h)
                ->selectRaw('COUNT(*) as total_calls, SUM(CASE WHEN is_success = 1 THEN 1 ELSE 0 END) as ok_calls')
                ->first()
            : null;
        $calls24h = (int) ($logAgg->total_calls ?? 0);
        $ok24h = (int) ($logAgg->ok_calls ?? 0);

        $attentionDocs = CeisaDocument::where('jenis_dokumen', '30')
            ->whereIn('status', ['SUBMISSION_PENDING_RETRY', 'REJECT'])
            ->latest('updated_at')
            ->take(10)
            ->get()
            ->map(function (CeisaDocument $doc) {
                $lastLog = CeisaApiLog::where('nomor_aju', $doc->nomor_aju)
                    ->latest('created_at')
                    ->first();
                $diagnosis = CeisaDocumentService::diagnoseApiError(
                    $lastLog?->status_code,
                    $lastLog?->response_body ?? $doc->last_response,
                    $doc->status
                );
                return [
                    'doc' => $doc,
                    'last_log' => $lastLog,
                    'diagnosis' => $diagnosis,
                ];
            });

        $ceisaMonitor = [
            'env_mode' => config('ceisa.api.mock_mode') ? 'SANDBOX / MOCK' : strtoupper((string) config('ceisa.api.env', 'sandbox')),
            'mock_mode' => (bool) config('ceisa.api.mock_mode', false),
            'read_only' => (bool) config('ceisa.api.read_only', true),
            'credentials_configured' => !empty(config('ceisa.api.api_key')) && !empty(config('ceisa.api.username')) && !empty(config('ceisa.api.password')),
            'calls_24h' => $calls24h,
            'success_rate_24h' => $calls24h > 0 ? (int) round(($ok24h / $calls24h) * 100) : 100,
            'pending_retry_count' => $stats['pending_retry'],
            'rejected_count' => $stats['rejected'],
            'attention_docs' => $attentionDocs,
        ];

        $clients = \App\Models\Client::orderBy('name')->get();
        $vendors = \App\Models\ShippingVendor::orderBy('name')->get();

        return view('bc30.index', compact('documents', 'stats', 'ceisaMonitor', 'clients', 'vendors'));
    }

    public function create(Request $request)
    {
        $defaultNomorAju = DocumentBC30Service::previewNomorAju();
        $kantorList = \App\Models\CeisaReference::options('kantor_pabean') ?: config('ceisa.kantor_pabean', []);
        $refOptions = $this->buildReferenceOptions();

        $shipments = Shipment::with(['client', 'items'])
            ->whereIn('jenis_layanan', ['EKSPORT_BC30', 'EXPORT_BC30', 'EXPORT'])
            ->latest()
            ->take(20)
            ->get();

        $selectedShipment = null;
        if ($request->filled('shipment_id')) {
            $selectedShipment = Shipment::with(['client', 'items'])->find($request->shipment_id);
        }

        $activeValuta = $selectedShipment->kode_valuta ?? ($selectedShipment->currency ?? 'USD');
        $activeKurs = $this->kursService->getActiveKurs($activeValuta);

        $prefillHs = preg_replace('/[^0-9]/', '', (string) $request->query('hs_code', ''));
        $prefillUraian = trim((string) $request->query('uraian', ''));

        $itemList = ($selectedShipment && $selectedShipment->items && $selectedShipment->items->isNotEmpty())
            ? $selectedShipment->items
            : [
                (object) [
                    'kode_hs' => $prefillHs,
                    'uraian_barang' => $prefillUraian,
                    'merk' => '',
                    'jumlah_kemasan' => '',
                    'jenis_kemasan' => 'PK',
                    'nilai_fob' => '',
                    'berat_netto' => '',
                    'tarif_bk' => 0.0,
                ],
            ];

        $clients = \App\Models\Client::orderBy('name')->get();
        $vendors = \App\Models\ShippingVendor::orderBy('name')->get();

        return view('bc30.create', compact('defaultNomorAju', 'kantorList', 'shipments', 'selectedShipment', 'activeKurs', 'itemList', 'clients', 'vendors', 'refOptions'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'shipment_id' => 'nullable|uuid|exists:shipments,id',
            'kode_kantor' => 'required|string|max:10',
            'kode_jenis_ekspor' => 'nullable|string|max:5',
            'kode_kategori_ekspor' => 'nullable|string|max:5',
            'kode_cara_dagang' => 'nullable|string|max:5',
            'kode_cara_bayar' => 'nullable|string|max:5',
            'kode_pembayar' => 'nullable|string|max:10',
            'flag_curah' => 'nullable|string|max:5',
            'flag_migas' => 'nullable|string|max:5',
            'flag_barkir' => 'nullable|string|max:5',
            'ndbm_kurs' => 'required|numeric|gt:0',
            'kode_valuta' => 'required|string|max:5',
            'kode_incoterm' => 'nullable|string|max:10',
            'kode_asuransi' => 'nullable|string|max:5',
            'fob' => 'required|numeric|min:0.01',
            'freight' => 'nullable|numeric|min:0',
            'asuransi' => 'nullable|numeric|min:0',
            'bruto' => 'required|numeric|min:0.01',
            'netto' => 'required|numeric|min:0.01|lte:bruto',
            'eksportir_nama' => 'nullable|string|max:255',
            'eksportir_npwp' => 'nullable|string|max:30',
            'eksportir_nib' => 'nullable|string|max:30',
            'eksportir_alamat' => 'nullable|string|max:500',
            'eksportir_status' => 'nullable|string|max:30',
            'buyer_nama' => 'required|string|max:255',
            'buyer_negara' => 'required|string|max:5',
            'buyer_alamat' => 'nullable|string|max:500',
            'invoice_no' => 'required_without:dokumen|nullable|string|max:100',
            'invoice_date' => 'required_without:dokumen|nullable|date',
            'nama_sarana_pengangkut' => 'required|string|max:255',
            'nomor_voyage' => 'nullable|string|max:50',
            'cara_angkut' => 'nullable|string|max:5',
            'bendera_kapal' => 'nullable|string|max:5',
            'pelabuhan_muat' => 'required|string|max:10',
            'pelabuhan_bongkar' => 'required|string|max:10',
            'kode_tps' => 'nullable|string|max:20',
            'tanggal_ekspor' => 'nullable|date',
            'nomor_kontainer' => 'nullable|string|max:30',
            'ukuran_kontainer' => 'nullable|string|max:10',
            'jumlah_kemasan' => 'nullable|integer|min:1',
            'kode_kemasan' => 'nullable|string|max:10',
            'pic_pembuat' => 'nullable|string|max:120',
            'telepon_pembuat' => 'nullable|string|max:50',
            'lokasi_siap_periksa' => 'nullable|string|max:255',
            'tanggal_periksa' => 'nullable|date',
            'bank_kode' => 'nullable|string|max:20',
            'bank_nama' => 'nullable|string|max:255',
            'dokumen' => 'nullable|array',
            'kemasan' => 'nullable|array',
            'kontainer' => 'nullable|array',
            'nama_ttd' => 'nullable|string|max:120',
            'jabatan_ttd' => 'nullable|string|max:120',
            'kota_ttd' => 'nullable|string|max:100',
            'tanggal_ttd' => 'nullable|date',
            'barang' => 'required|array|min:1',
        ]);

        $nomorAju = DocumentBC30Service::generateNomorAju($validated['kode_kantor']);
        $validated['nomor_aju'] = $nomorAju;

        $payload = DocumentBC30Service::buildPayload($validated);
        $compliance = DocumentBC30Service::validateCompliance($payload);

        $fob = $payload['header']['fob'];
        $fobRupiah = $payload['header']['fobRupiah'];
        $kantorName = \App\Models\CeisaReference::resolveKantorName($validated['kode_kantor']);
        $totalKemasan = (int) (collect($payload['kemasan'] ?? [])->sum('jumlahKemasan') ?: ($request->input('jumlah_kemasan') ?: 1));
        $totalKontainer = count($payload['kontainer'] ?? []);
        $totalBilling = (float) ($payload['header']['totalPungutanIdr'] ?? 0);

        $doc = CeisaDocument::create([
            'nomor_aju' => $nomorAju,
            'jenis_dokumen' => '30',
            'kode_kantor' => $validated['kode_kantor'],
            'nama_kantor' => $kantorName,
            'status' => 'DRAFT',
            'status_description' => 'Draft dokumen pabean BC 3.0 (PEB) siap ditinjau dan diajukan ke CEISA 4.0 DJBC.',
            'kode_valuta' => strtoupper($validated['kode_valuta']),
            'ndbm_kurs' => $validated['ndbm_kurs'],
            'total_nilai' => $fob,
            'total_nilai_idr' => $fobRupiah,
            'total_bruto' => $validated['bruto'],
            'total_netto' => $validated['netto'],
            'total_kemasan' => $totalKemasan,
            'total_kontainer' => $totalKontainer,
            'total_barang' => count($validated['barang']),
            'total_billing' => $totalBilling,
            'nama_perusahaan_lokal' => $payload['entitas'][0]['namaEntitas'] ?? config('ceisa.company.name'),
            'npwp_perusahaan_lokal' => $payload['entitas'][0]['nomorIdentitas'] ?? config('ceisa.company.npwp'),
            'nama_mitra_luar_negeri' => $validated['buyer_nama'],
            'negara_mitra_luar_negeri' => strtoupper(substr($validated['buyer_negara'], 0, 2)),
            'pic_pembuat' => $payload['kesiapanBarang'][0]['namaPic'] ?? ($validated['pic_pembuat'] ?? null),
            'telepon_pembuat' => $payload['kesiapanBarang'][0]['nomorTelpPic'] ?? ($validated['telepon_pembuat'] ?? null),
            'lokasi_siap_periksa' => $payload['kesiapanBarang'][0]['lokasiSiapPeriksa'] ?? ($validated['lokasi_siap_periksa'] ?? null),
            'tanggal_periksa' => $payload['kesiapanBarang'][0]['tanggalPkb'] ?? ($validated['tanggal_periksa'] ?? null),
            'kode_tps' => $validated['kode_tps'] ?? ($payload['kodeTps'] ?? null),
            'bank_kode' => $payload['bankDevisa'][0]['kodeBank'] ?? ($validated['bank_kode'] ?? null),
            'bank_nama' => $payload['bankDevisa'][0]['namaBank'] ?? ($validated['bank_nama'] ?? null),
            'is_schema_valid' => (bool) ($compliance['valid'] ?? false),
            'schema_validation_message' => ($compliance['valid'] ?? false)
                ? 'Validasi kepatuhan lokal awal lolos (Skor ' . ($compliance['score'] ?? 100) . '%).'
                : (collect($compliance['errors'])->first()['message'] ?? 'Periksa kelengkapan skema pada Wizard 9 Tahap.'),
            'raw_payload' => $payload,
        ]);

        if (!empty($validated['shipment_id'])) {
            $shipment = Shipment::find($validated['shipment_id']);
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

        return redirect()->route('bc30.edit', $doc->id)
            ->with('success', "Dokumen BC 3.0 (PEB) & Delivery Order (DO) otomatis berhasil dibuat dengan Nomor Aju: {$nomorAju}. Silakan tinjau pada wizard 9 tahap.");
    }

    public function checkSchema(CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        try {
            $result = $this->documentService->checkSchema($bc30);
            $isValid = ($result['success'] ?? false) && (($result['data']['status'] ?? '') !== 'error');
            $msg = $result['message'] ?? ($result['data']['message'] ?? ($result['data']['error'] ?? ($isValid ? 'JSON Schema Valid dan sesuai spesifikasi CEISA 4.0 DJBC' : 'Validasi skema gagal')));

            $bc30->update([
                'is_schema_valid' => $isValid,
                'schema_validation_message' => $msg,
            ]);

            if ($isValid) {
                return back()->with('success', 'Pre-Check Berhasil: ' . $msg);
            }
            return back()->with('error', 'Pre-Check Gagal: ' . $msg);
        } catch (\Throwable $e) {
            $bc30->update([
                'is_schema_valid' => false,
                'schema_validation_message' => $e->getMessage(),
            ]);
            return back()->with('error', 'Pre-Check Gagal: ' . $e->getMessage());
        }
    }

    public function show(CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        $bc30->load(['logs', 'versions']);
        $shipment = $bc30->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc30);
        $shipment->load([
            'client',
            'shippingVendor',
            'documents.verifier',
            'items.customsDocuments.verifier',
            'itemCustomsDocuments.verifier',
            'itemCustomsDocuments.item',
            'ceisaDocument.logs',
            'invoice',
        ]);

        $completionRate = $shipment->document_completion_rate;
        $threeWay = $shipment->three_way_matching;
        $taxes = $shipment->estimated_taxes;

        $isBillingLocked = $bc30->isBillingLocked();
        $isFromCeisaPull = $bc30->isFromCeisaPull();
        $canEditData = $bc30->canEditData();
        $canSubmitCeisa = $bc30->canSubmitCeisa();

        $dokumenRef = \App\Models\CeisaReference::dokumenNameMap();
        $payload = $bc30->raw_payload ?? [];
        $dokumenList = $payload['dokumen'] ?? [];
        $barangList = $payload['barang'] ?? [];
        $compliance = DocumentBC30Service::validateCompliance($payload);
        $serializedCeisaPayload = CeisaPayloadSerializer::serialize($payload, '30');
        $officialSchemaValidation = CeisaPayloadSerializer::validateOfficialSchema($serializedCeisaPayload, '30');

        $latestFailedLog = $bc30->logs->firstWhere('is_success', false);
        $errorDiagnosis = ($latestFailedLog || in_array(strtoupper((string) $bc30->status), ['REJECT', 'SUBMISSION_PENDING_RETRY'], true))
            ? CeisaDocumentService::diagnoseApiError(
                $latestFailedLog?->status_code,
                $latestFailedLog?->response_body ?? $bc30->last_response,
                $bc30->status
            )
            : null;

        return view('bc30.show', compact(
            'bc30',
            'shipment',
            'completionRate',
            'threeWay',
            'taxes',
            'isBillingLocked',
            'isFromCeisaPull',
            'canEditData',
            'canSubmitCeisa',
            'dokumenRef',
            'dokumenList',
            'barangList',
            'compliance',
            'serializedCeisaPayload',
            'officialSchemaValidation',
            'errorDiagnosis'
        ));
    }

    public function submit(CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        if (!$bc30->canSubmitCeisa()) {
            return back()->with('error', 'Dokumen tidak dapat disubmit ulang ke CEISA karena telah berstatus ' . $bc30->status . ' / Billing / NPE resmi telah terbit.');
        }

        try {
            $result = $this->documentService->submit($bc30);
            if (!($result['success'] ?? false)) {
                return back()->with('error', $result['message'] ?? 'Pengiriman ke CEISA dibatalkan/diblokir.');
            }

            return back()->with('success', 'Dokumen BC 3.0 berhasil dikirim ke gateway CEISA 4.0 DJBC!');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal kirim ke CEISA: ' . $e->getMessage());
        }
    }

    /**
     * Pengiriman ulang (Retry) yang aman untuk dokumen berstatus SUBMISSION_PENDING_RETRY, REJECT, atau DRAFT.
     * Menolak keras jika dokumen sudah SUBMITTED/NPE untuk mencegah duplikasi transaksi.
     */
    public function retrySubmit(Request $request, CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        $currentStatus = strtoupper((string) $bc30->status);
        $retryableStatuses = ['SUBMISSION_PENDING_RETRY', 'REJECT', 'DRAFT', 'SIAP_KIRIM'];
        if (!in_array($currentStatus, $retryableStatuses, true) || $bc30->isBillingLocked()) {
            $msg = "Retry diblokir untuk mencegah transaksi ganda: status dokumen saat ini adalah {$currentStatus}.";
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 409);
            }
            return back()->with('error', $msg);
        }

        try {
            $result = $this->documentService->submit($bc30);
            $ok = (bool) ($result['success'] ?? false);
            $msg = $ok
                ? "Kirim ulang (Retry) BC 3.0 ({$bc30->nomor_aju}) ke CEISA 4.0 berhasil!"
                : ($result['message'] ?? 'Kirim ulang (Retry) gagal.');

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => $ok,
                    'message' => $msg,
                    'status' => $bc30->fresh()->status,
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

    public function checkStatus(CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        try {
            $result = $this->documentService->checkStatus($bc30);
            if (!($result['success'] ?? false)) {
                return back()->with('error', $result['message'] ?? 'Gagal mengecek status ke CEISA 4.0.');
            }
            return back()->with('success', 'Status dokumen berhasil diperbarui dari server CEISA 4.0!');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal cek status: ' . $e->getMessage());
        }
    }

    public function fetchResponse(CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        try {
            $result = $this->documentService->fetchResponse($bc30);
            if (!($result['success'] ?? false)) {
                return back()->with('error', $result['message'] ?? 'Gagal mengunduh respon resmi NPE dari CEISA 4.0.');
            }
            return back()->with('success', 'Respon resmi (Nota Pelayanan Ekspor / NPE) berhasil diunduh dari CEISA 4.0!');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal ambil respon: ' . $e->getMessage());
        }
    }

    /**
     * Step 6 Tim Dok Drafter (BC 3.0 PEB): Verifikasi kesesuaian hasil submit CEISA sebelum PEB Final.
     */
    public function verifyCeisaSubmission(Request $request, CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        return $this->handleVerifyCeisaSubmission($request, $bc30);
    }

    /**
     * Step 7 Tim Dok Drafter (BC 3.0 PEB): Submit PEB Final (isFinal=true) setelah verifikasi ulang.
     */
    public function submitFinal(Request $request, CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        return $this->handleFinalCeisaSubmit($request, $bc30);
    }

    /**
     * Tarik data paralel dari CEISA 4.0 menggunakan Nomor Aju untuk memperbarui dokumen PEB BC 3.0 & status internal GENIE.
     */
    public function pullFromCeisa(Request $request, CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        return $this->handlePullFromCeisa($request, $bc30);
    }

    /**
     * Tarik data CEISA berdasarkan Nomor Aju dan buat langsung dokumen BC 3.0 + Shipment ke GENIE.
     */
    public function pullByNomorAju(Request $request)
    {
        return $this->handlePullByNomorAju($request, '30');
    }

    /**
     * Unduh file PDF lampiran respon resmi CEISA berdasarkan index item `dataRespon` tersimpan.
     */
    public function downloadCeisaResponPdf(Request $request, CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        return $this->handleDownloadCeisaResponPdf($request, $bc30);
    }

    /**
     * Catat atau perbarui Kode Billing MPN G3 secara manual jika respon portal belum muncul di API.
     */
    public function updateBilling(Request $request, CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        return $this->handleUpdateBilling($request, $bc30);
    }

    /**
     * Tampilan Wizard 9-Tahap & Split-Screen Dokumen BC 3.0 (PEB)
     */
    public function edit(CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        $isBillingLocked = $bc30->isBillingLocked();
        $isFromCeisaPull = $bc30->isFromCeisaPull();
        $canEditData = $bc30->canEditData();
        $canSubmitCeisa = $bc30->canSubmitCeisa();
        $isReadOnly = !$canEditData;
        $isDraft = ($bc30->status === 'DRAFT');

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
        $docKantor = \App\Models\CeisaReference::normalizeKodeKantor($bc30->kode_kantor);
        if ($docKantor !== null && !array_key_exists($docKantor, $kantorList)) {
            $kantorList[$docKantor] = \App\Models\CeisaReference::resolveKantorName($docKantor, $bc30->nama_kantor);
        }
        $activeValuta = $bc30->kode_valuta ?? 'USD';
        $activeKurs = $this->kursService->getActiveKurs($activeValuta);
        $payload = $bc30->raw_payload ?? [];
        $header = $payload['header'] ?? [];
        $barangList = $payload['barang'] ?? [];

        $shipment = $bc30->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc30);
        $shipment->load(['documents', 'items', 'client']);

        $refOptions = $this->buildReferenceOptions();
        [$previewFiles, $dokumenList] = $this->buildPreviewAndLinkedDocs($shipment, $payload);
        $wizardState = $this->buildInitialWizardState($bc30, $payload, $header, $barangList, $dokumenList, $shipment);
        $lartasRequirementsMap = $this->buildLartasRequirementsMap($wizardState['barang'] ?? $barangList);
        $initialCompliance = DocumentBC30Service::validateCompliance($payload, $lartasRequirementsMap);
        $aiOptions = $this->buildWizardAiOptions();

        return view('bc30.edit', compact(
            'bc30',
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
     * Simpan pembaruan data dokumen BC 3.0 (PEB)
     */
    public function update(Request $request, CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        if ($guardResponse = $this->guardCustomsDocumentMutation($bc30, $request, false, 'bc30.show')) {
            return $guardResponse;
        }

        $user = auth()->user();
        $isDraft = (strtoupper((string) $bc30->status) === 'DRAFT');

        $wizardInput = $request->input('wizard_payload');
        if (is_string($wizardInput)) {
            $decoded = json_decode($wizardInput, true);
            $wizardInput = is_array($decoded) ? $decoded : null;
        }

        $priorPayload = is_array($bc30->raw_payload) ? $bc30->raw_payload : [];

        if (is_array($wizardInput)) {
            $validated = $this->mergeWizardPayloadToBuildInput($wizardInput, $bc30);
        } else {
            $validated = $request->validate([
                'kode_kantor' => 'required|string|max:10',
                'ndbm_kurs' => 'required|numeric|gt:0',
                'kode_valuta' => 'required|string|max:5',
                'fob' => 'required|numeric|min:0.01',
                'freight' => 'nullable|numeric|min:0',
                'asuransi' => 'nullable|numeric|min:0',
                'bruto' => 'required|numeric|min:0.01',
                'netto' => 'required|numeric|min:0.01|lte:bruto',
                'buyer_nama' => 'required|string|max:255',
                'buyer_negara' => 'required|string|max:5',
                'nama_sarana_pengangkut' => 'required|string|max:255',
                'nomor_voyage' => 'nullable|string|max:50',
                'voyage_no' => 'nullable|string|max:50',
                'cara_angkut' => 'nullable|string|max:5',
                'pelabuhan_muat' => 'required|string|max:10',
                'pelabuhan_bongkar' => 'required|string|max:10',
                'kode_tps' => 'nullable|string|max:20',
                'tanggal_ekspor' => 'nullable|date',
                'bl_no' => 'nullable|string|max:100',
                'bl_date' => 'nullable|date',
                'nomor_kontainer' => 'nullable|string|max:500',
                'kontainer' => 'nullable|array',
                'kemasan' => 'nullable|array',
                'dokumen' => 'nullable|array',
                'eksportir_nama' => 'nullable|string|max:255',
                'eksportir_npwp' => 'nullable|string|max:30',
                'eksportir_alamat' => 'nullable|string|max:500',
                'eksportir_nib' => 'nullable|string|max:50',
                'barang' => 'required|array|min:1',
            ]);
            if (!isset($validated['dokumen']) && empty($validated['bl_no']) && !empty($priorPayload['dokumen']) && is_array($priorPayload['dokumen'])) {
                $validated['dokumen'] = $priorPayload['dokumen'];
            }
            if (!isset($validated['kontainer']) && empty($validated['nomor_kontainer']) && !empty($priorPayload['kontainer']) && is_array($priorPayload['kontainer'])) {
                $validated['kontainer'] = $priorPayload['kontainer'];
            }
        }

        $validated['nomor_aju'] = $bc30->nomor_aju;
        \App\Models\CeisaReference::syncFromData($validated);

        $payload = DocumentBC30Service::buildPayload($validated);
        $schemaLabel = is_array($wizardInput) ? ($wizardInput['header']['detected_schema_label'] ?? null) : null;
        $schemaBadges = is_array($wizardInput) ? ($wizardInput['header']['detected_schema_badges'] ?? null) : null;
        if (!empty($schemaLabel ?? ($priorPayload['detectedSchemaLabel'] ?? null))) {
            $payload['detectedSchemaLabel'] = (string) ($schemaLabel ?? $priorPayload['detectedSchemaLabel']);
        }
        if (!empty($schemaBadges ?? ($priorPayload['detectedSchemaBadges'] ?? null))) {
            $payload['detectedSchemaBadges'] = array_values((array) ($schemaBadges ?? $priorPayload['detectedSchemaBadges']));
        }
        $compliance = DocumentBC30Service::validateCompliance($payload);

        $fob = $payload['header']['fob'];
        $fobRupiah = $payload['header']['fobRupiah'];
        $kodeKantor = \App\Models\CeisaReference::normalizeKodeKantor($validated['kode_kantor'] ?? $bc30->kode_kantor) ?? $bc30->kode_kantor;
        $kantorName = \App\Models\CeisaReference::resolveKantorName($kodeKantor, $bc30->nama_kantor);

        $desc = $isDraft
            ? 'Draft dokumen pabean BC 3.0 (PEB) diperbarui oleh ' . $user->name . '.'
            : 'Dokumen pabean BC 3.0 disesuaikan oleh ' . $user->name . ' pada ' . now()->format('d/m/Y H:i') . '.';

        $totalKemasan = (int) (collect($payload['kemasan'] ?? [])->sum('jumlahKemasan') ?: ($validated['jumlah_kemasan'] ?? ($request->jumlah_kemasan ?? $bc30->total_kemasan)));
        $totalKontainer = count($payload['kontainer'] ?? []);
        $totalBilling = (float) ($payload['header']['totalPungutanIdr'] ?? $bc30->total_billing);

        $bc30->update([
            'kode_kantor' => $kodeKantor,
            'nama_kantor' => $kantorName,
            'status_description' => $desc,
            'kode_valuta' => strtoupper((string) ($validated['kode_valuta'] ?? $bc30->kode_valuta)),
            'ndbm_kurs' => $validated['ndbm_kurs'],
            'total_nilai' => $fob,
            'total_nilai_idr' => $fobRupiah,
            'total_bruto' => $validated['bruto'],
            'total_netto' => $validated['netto'],
            'total_kemasan' => $totalKemasan,
            'total_kontainer' => $totalKontainer,
            'total_barang' => count($validated['barang']),
            'total_billing' => $totalBilling,
            'nama_perusahaan_lokal' => $validated['eksportir_nama'] ?? $bc30->nama_perusahaan_lokal,
            'npwp_perusahaan_lokal' => $validated['eksportir_npwp'] ?? $bc30->npwp_perusahaan_lokal,
            'nama_mitra_luar_negeri' => $validated['buyer_nama'],
            'negara_mitra_luar_negeri' => strtoupper(substr((string) $validated['buyer_negara'], 0, 2)),
            'pic_pembuat' => $validated['pic_pembuat'] ?? ($payload['kesiapanBarang'][0]['namaPic'] ?? null),
            'telepon_pembuat' => $validated['telepon_pembuat'] ?? ($payload['kesiapanBarang'][0]['nomorTelpPic'] ?? null),
            'lokasi_siap_periksa' => $validated['lokasi_siap_periksa'] ?? ($payload['kesiapanBarang'][0]['lokasiSiapPeriksa'] ?? null),
            'tanggal_periksa' => $validated['tanggal_periksa'] ?? ($payload['kesiapanBarang'][0]['tanggalPkb'] ?? null),
            'kode_tps' => $validated['kode_tps'] ?? ($payload['kodeTps'] ?? $bc30->kode_tps),
            'bank_kode' => $validated['bank_kode'] ?? ($payload['bankDevisa'][0]['kodeBank'] ?? null),
            'bank_nama' => $validated['bank_nama'] ?? ($payload['bankDevisa'][0]['namaBank'] ?? null),
            'raw_payload' => $payload,
            'is_schema_valid' => (bool) ($compliance['valid'] ?? false),
            'schema_validation_message' => ($compliance['valid'] ?? false)
                ? 'Validasi kepatuhan lokal lolos (Skor ' . ($compliance['score'] ?? 100) . '%). Siap Validasi Skema DJBC.'
                : 'Ditemukan ' . count($compliance['errors'] ?? []) . ' hal perlu dilengkapi: ' . (collect($compliance['errors'])->first()['message'] ?? ''),
        ]);

        if ($bc30->shipment) {
            $this->workflowService->syncShipmentFromCeisaDocument($bc30->fresh(), $bc30->shipment, true);
        }

        $this->recordWizardDraftKpi($bc30->fresh(), $request, true);

        if (!$isDraft) {
            $this->documentService->recordVersionSnapshot(
                $bc30->fresh(),
                'POST_CEISA_EDIT',
                'Revisi data pabean BC 3.0 pasca-kirim CEISA oleh ' . ($user->name ?? 'System'),
                $bc30->status,
                $bc30->status,
                $payload
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Draft dokumen BC 3.0 ({$bc30->nomor_aju}) berhasil disimpan.",
                'total_fob' => $fob,
                'total_fob_idr' => $fobRupiah,
                'compliance' => $compliance,
            ]);
        }

        return redirect()->route('bc30.show', $bc30->id)
            ->with('success', "Dokumen BC 3.0 (Nomor Aju: {$bc30->nomor_aju}) berhasil diperbarui!");
    }

    /**
     * Unggah berkas fisik dokumen pelengkap dari Wizard BC 3.0 (Single / Re-upload per baris)
     */
    public function uploadWizardDocument(Request $request, CeisaDocument $bc30, \App\Services\Shipment\DocumentExtractionService $extractionService)
    {
        $this->ensureBc30($bc30);

        if ($guardResponse = $this->guardCustomsDocumentMutation($bc30, $request, true)) {
            return $guardResponse;
        }

        $validated = $request->validate([
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,txt,csv|max:10240',
            'kode_dokumen' => 'nullable|string|max:10',
            'nama_dokumen' => 'nullable|string|max:200',
            'nomor_dokumen' => 'nullable|string|max:100',
            'tanggal_dokumen' => 'nullable|date',
            'purpose' => 'nullable|string|in:dokumen,pebdraft,freight',
            'doc_index' => 'nullable|integer',
            'use_ai' => 'nullable',
            'ai_model' => 'nullable|string|max:100',
        ]);

        $shipment = $bc30->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc30);
        $file = $request->file('file');
        $kodeDokInput = trim((string) ($validated['kode_dokumen'] ?? ''));
        $autoClass = null;
        if ($kodeDokInput === '' || strtolower($kodeDokInput) === 'auto') {
            $autoClass = $this->classifyFileForCustoms(
                $file->getClientOriginalName(),
                $extractionService->extractTextFromFile($file),
                true
            );
            $kodeDok = $autoClass['kode_dokumen'];
        } else {
            $kodeDok = $kodeDokInput;
        }
        $purpose = $validated['purpose'] ?? 'dokumen';
        $nomorDokInput = $validated['nomor_dokumen'] ?? null;
        $tglDokInput = $validated['tanggal_dokumen'] ?? null;

        $slot = \App\Services\Ceisa\CustomsDocumentClassifierService::mapKodeToShipmentSlot($kodeDok);

        $notePrefix = match ($purpose) {
            'pebdraft' => 'Draft PEB / Booking',
            'freight' => 'Bukti Freight Ekspor',
            default => "Lampiran CEISA 3.0 Kode {$kodeDok}",
        };

        $replaceSlot = $request->has('doc_index')
            || !in_array($slot, ['ETC', 'PERIJINAN_LARTAS'], true);
        $doc = $this->workflowService->uploadDocument(
            $shipment,
            $slot,
            $file,
            "{$notePrefix}: " . ($nomorDokInput ?: $file->getClientOriginalName()),
            $replaceSlot
        );

        $previewEntry = $this->formatPreviewFileEntry($shipment, $doc);
        $docEntry = [
            'kodeDokumen' => $kodeDok,
            'namaDokumen' => trim((string) ($validated['nama_dokumen'] ?? '')) ?: ($autoClass['label'] ?? ''),
            'nomorDokumen' => $nomorDokInput ?: ($autoClass['nomor_dokumen'] ?? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)),
            'tanggalDokumen' => $tglDokInput ?: ($autoClass['tanggal_dokumen'] ?? date('Y-m-d')),
            'shipmentDocumentId' => $doc->id,
            'kodeFasilitas' => $autoClass['extracted_fields']['kode_fasilitas'] ?? '',
        ];

        $syncPayload = ['sync_data' => null, 'extracted' => null, 'summary' => null];
        $aiUsed = false;
        $extractionMode = 'RULE_ENGINE_NO_AI';

        if ($purpose === 'dokumen') {
            $shipment->refresh();
            $filePaths = $this->getCurrentExtractionFilePaths($shipment);
            if (!empty($filePaths)) {
                $useAi = $request->boolean('use_ai', false) && ($this->buildWizardAiOptions()['configured'] ?? false);
                $aiModel = trim((string) $request->input('ai_model', '')) ?: null;
                try {
                    $extracted = $extractionService->extractFromDocuments($filePaths, $shipment->client_id, $aiModel, $useAi, 'EXPORT');
                    $syncPayload = $this->buildBc30WizardSyncPayload($extracted);
                    $aiUsed = (bool) ($extracted['ai_used'] ?? false);
                    $extractionMode = (string) ($extracted['extraction_mode'] ?? $extractionMode);

                    $dokNomor = $syncPayload['sync_data']['dokumen_nomor'] ?? [];
                    $isSkaUploaded = in_array($kodeDok, \App\Services\Ceisa\CustomsDocumentClassifierService::SKA_CODES, true);
                    if (empty($nomorDokInput)) {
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
                    if (empty($tglDokInput)) {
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

                    // Cegah menimpa/menduplikasi daftar barang saat user hanya mengunggah dokumen non-barang (Form E, B/L, V-Legal, PE, dll.)
                    $existingBarangPayload = is_array($bc30->raw_payload['barang'] ?? null) ? $bc30->raw_payload['barang'] : [];
                    $isItemSourceDoc = in_array($kodeDok, ['380', '217', '325', '804'], true);
                    if (!$isItemSourceDoc && !empty($existingBarangPayload) && !$this->shouldReplaceBarangPayload($existingBarangPayload)) {
                        $syncPayload['sync_data']['replace_items'] = false;
                    }

                    $this->persistExtractedSyncToDocument($bc30, $shipment, $syncPayload['sync_data'], $extracted, null, $docEntry);
                } catch (\Throwable) {
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => $syncPayload['sync_data']
                ? 'Dokumen ekspor berhasil diunggah, dibaca ulang, dan disinkronkan ke form PEB.'
                : 'Dokumen berhasil diunggah dan siap dipreview.',
            'preview_file' => $previewEntry,
            'doc_index' => $request->has('doc_index') ? (int) $request->input('doc_index') : null,
            'doc_entry' => $docEntry,
            'sync_data' => $syncPayload['sync_data'],
            'extracted' => $syncPayload['extracted'],
            'summary' => $syncPayload['summary'],
            'ai_used' => $aiUsed,
            'extraction_mode' => $extractionMode,
        ]);
    }

    /**
     * Unggah bundle berkas dokumen pelengkap ekspor (multi-file / zip) dan deteksi otomatis
     */
    public function uploadWizardBundle(Request $request, CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        if ($guardResponse = $this->guardCustomsDocumentMutation($bc30, $request, true)) {
            return $guardResponse;
        }

        $request->validate([
            'bundle_files' => 'nullable|array',
            'bundle_files.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,zip,xlsx,xls,csv,txt|max:51200',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,zip,xlsx,xls,csv,txt|max:51200',
            'current_dokumen' => 'nullable|string',
            'use_ai' => 'nullable',
            'ai_model' => 'nullable|string|max:100',
        ]);
        $useAi = $request->boolean('use_ai', false);
        $aiModel = trim((string) $request->input('ai_model', '')) ?: null;

        $shipment = $bc30->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc30);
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
                    $extracted = CeisaDocumentService::extractSafeBundleZip($rf, 'genie_wiz_exp_');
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

            $classification = $this->classifyFileForCustoms($origName, $text, true);
            $kodeDok = $classification['kode_dokumen'];
            $slot = $classification['slot'];
            $nomorDok = $classification['nomor_dokumen'];
            $tglDok = $classification['tanggal_dokumen'];
            $label = $classification['label'];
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

            $matchedIdx = -1;
            foreach ($currentDokumen as $idx => $row) {
                if (($row['kodeDokumen'] ?? '') === $kodeDok && empty($row['shipmentDocumentId'])) {
                    $matchedIdx = $idx;
                    break;
                }
            }

            if ($matchedIdx !== -1) {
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
                if ($kodeFasilitas !== '') {
                    $currentDokumen[$matchedIdx]['kodeFasilitas'] = $kodeFasilitas;
                }
                $matchedRows++;
            } else {
                $currentDokumen[] = [
                    'seriDokumen' => count($currentDokumen) + 1,
                    'kodeDokumen' => $kodeDok,
                    'namaDokumen' => $kodeDok === '999' ? $label : '',
                    'nomorDokumen' => $nomorDok,
                    'tanggalDokumen' => $tglDok,
                    'shipmentDocumentId' => $doc->id,
                    'kodeFasilitas' => $kodeFasilitas,
                ];
                $addedRows++;
            }
        }

        foreach ($tempDirs as $dir) {
            if (is_dir($dir)) {
                $filesIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($filesIt as $f) {
                    $f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
                }
                @rmdir($dir);
            }
        }

        foreach ($currentDokumen as $i => &$d) {
            $d['seriDokumen'] = $i + 1;
        }
        unset($d);

        // Jalankan ekstraksi otomatis terpadu agar form PEB BC 3.0 langsung terisi setelah upload bundle
        $syncPayload = ['sync_data' => null, 'extracted' => null, 'summary' => null];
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
                $extracted = $extractionService->extractFromDocuments($filePaths, $shipment->client_id, $aiModel, $shouldTryAi, 'EXPORT');
                $syncPayload = $this->buildBc30WizardSyncPayload($extracted);
                $aiUsed = (bool) ($extracted['ai_used'] ?? false);
                $extractionMode = (string) ($extracted['extraction_mode'] ?? $extractionMode);
            } catch (\Throwable $e) {
                if ($shouldTryAi) {
                    $aiWarning = 'Ekstraksi AI gagal (' . $e->getMessage() . '), fallback ke Rule Engine.';
                    try {
                        $extracted = $extractionService->extractFromDocuments($filePaths, $shipment->client_id, null, false, 'EXPORT');
                        $syncPayload = $this->buildBc30WizardSyncPayload($extracted);
                        $extractionMode = (string) ($extracted['extraction_mode'] ?? $extractionMode);
                    } catch (\Throwable) {
                    }
                }
            }
        }

        $this->persistExtractedSyncToDocument($bc30, $shipment, $syncPayload['sync_data'] ?? [], $extracted, $currentDokumen);
        $freshDocs = $bc30->fresh()?->raw_payload['dokumen'] ?? $currentDokumen;
        $currentDokumen = is_array($freshDocs) && !empty($freshDocs) ? array_values($freshDocs) : $currentDokumen;

        $allPreviewFiles = $shipment->documents()
            ->get()
            ->filter(fn ($d) => !empty($d->file_path) && $this->resolveDocumentDisk($d->file_path) !== null)
            ->sortByDesc(fn ($d) => ($d->is_current ? 1 : 0) . '_' . optional($d->created_at)->timestamp)
            ->map(fn ($d) => $this->formatPreviewFileEntry($shipment, $d))
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'message' => 'Bundle Ekspor berhasil diproses! ' . count($filesToProcess) . " berkas fisik diunggah ({$matchedRows} ditautkan ke metadata, {$addedRows} baris baru)" . ($aiUsed ? ' [AI/Vision Aktif].' : '.'),
            'preview_files' => $allPreviewFiles,
            'dokumen' => $currentDokumen,
            'detected_files' => $detectedFilesMeta,
            'detected_count' => count($filesToProcess),
            'sync_data' => $syncPayload['sync_data'],
            'extracted' => $syncPayload['extracted'],
            'summary' => $syncPayload['summary'],
            'ai_used' => $aiUsed,
            'extraction_mode' => $extractionMode,
            'ai_warning' => $aiWarning,
        ]);
    }

    /**
     * Klasifikasi otomatis file dokumen pabean ekspor sesuai referensi CeisaReference 'dokumen'.
     */

    /**
     * Baca ulang seluruh berkas PDF/dokumen fisik tersimpan dan ekstrak data kepabeanan untuk form wizard BC 3.0
     */
    public function resyncExtraction(CeisaDocument $bc30, Request $request, \App\Services\Shipment\DocumentExtractionService $extractionService)
    {
        $this->ensureBc30($bc30);

        if ($guardResponse = $this->guardCustomsDocumentMutation($bc30, $request, true)) {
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

        $shipment = $bc30->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc30);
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
                ? $extractionService->extractFromDocumentsAuto($filePaths, $shipment->client_id, $aiModel, 'auto', 'EXPORT')
                : $extractionService->extractFromDocuments($filePaths, $shipment->client_id, $aiModel, $useAi, 'EXPORT');

            $payload = $this->buildBc30WizardSyncPayload($extracted);
            $forceReplaceBarang = in_array($scope, ['all', 'barang'], true);
            $this->persistExtractedSyncToDocument($bc30, $shipment, $payload['sync_data'], $extracted, null, null, $forceReplaceBarang, $scope);
            $aiUsed = (bool) ($extracted['ai_used'] ?? false);
            $scopedSyncData = $this->filterSyncPayloadByScope($payload['sync_data'], $scope);
            $scopeLabel = $this->syncScopeLabel($scope);

            return response()->json([
                'success' => true,
                'message' => 'Berhasil menyinkronkan ' . $scopeLabel . ' dari ' . count($filePaths) . ' berkas fisik ekspor' . ($aiUsed ? ' menggunakan AI/Vision' : ' (Rule Engine)') . '.',
                'scope' => $scope,
                'scope_label' => $scopeLabel,
                'files_count' => count($filePaths),
                'sync_data' => $scopedSyncData,
                'extracted' => $payload['extracted'],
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
     * Unduh file JSON Resmi CEISA 4.0 BC 3.0 (PEB) terstandarisasi OpenAPI DJBC.
     */
    public function exportJson(CeisaDocument $bc30, Request $request)
    {
        $this->ensureBc30($bc30);
        $rawPayload = $bc30->raw_payload ?? [];
        $serialized = \App\Services\Ceisa\CeisaPayloadSerializer::serialize($rawPayload, '30');
        $schemaCheck = \App\Services\Ceisa\CeisaPayloadSerializer::validateOfficialSchema($serialized, '30');
        $outputPayload = $request->boolean('raw') ? $rawPayload : $serialized;
        $filename = 'CEISA-BC30-' . preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $bc30->nomor_aju) . '.json';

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
     * Gandakan (Clone) dokumen BC 3.0 menjadi DRAFT baru untuk ekspor berulang.
     */
    public function cloneDraft(CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);
        $user = auth()->user();

        $oldPayload = $bc30->raw_payload ?? [];
        $newNomorAju = DocumentBC30Service::generateNomorAju($bc30->kode_kantor);

        $newPayload = $oldPayload;
        $newPayload['nomorAju'] = $newNomorAju;
        $newPayload['tanggalAju'] = date('Y-m-d');
        $newPayload['tanggalTtd'] = date('Y-m-d');
        $newPayload['tanggalEkspor'] = date('Y-m-d');
        $newPayload['tanggalPeriksa'] = date('Y-m-d');
        if (isset($newPayload['header']) && is_array($newPayload['header'])) {
            $newPayload['header']['nomorAju'] = $newNomorAju;
        }
        if (!empty($newPayload['kesiapanBarang'][0]) && is_array($newPayload['kesiapanBarang'][0])) {
            $newPayload['kesiapanBarang'][0]['tanggalPkb'] = date('Y-m-d');
            $newPayload['kesiapanBarang'][0]['waktuSiapPeriksa'] = date('Y-m-d') . 'T09:00:00+07:00';
        }
        if (!empty($newPayload['dokumen']) && is_array($newPayload['dokumen'])) {
            foreach ($newPayload['dokumen'] as &$dok) {
                $dok['shipmentDocumentId'] = null;
            }
            unset($dok);
        }

        $cloned = CeisaDocument::create([
            'nomor_aju' => $newNomorAju,
            'jenis_dokumen' => '30',
            'kode_kantor' => $bc30->kode_kantor,
            'nama_kantor' => $bc30->nama_kantor,
            'status' => 'DRAFT',
            'status_description' => "Draft BC 3.0 hasil duplikasi dari Nomor Aju {$bc30->nomor_aju} oleh " . ($user?->name ?? 'System') . '.',
            'kode_valuta' => $bc30->kode_valuta,
            'ndbm_kurs' => $bc30->ndbm_kurs,
            'total_nilai' => $bc30->total_nilai,
            'total_nilai_idr' => $bc30->total_nilai_idr,
            'total_bruto' => $bc30->total_bruto,
            'total_netto' => $bc30->total_netto,
            'total_kemasan' => $bc30->total_kemasan,
            'total_kontainer' => $bc30->total_kontainer,
            'total_barang' => $bc30->total_barang,
            'total_billing' => $bc30->total_billing,
            'nama_perusahaan_lokal' => $bc30->nama_perusahaan_lokal,
            'npwp_perusahaan_lokal' => $bc30->npwp_perusahaan_lokal,
            'nama_mitra_luar_negeri' => $bc30->nama_mitra_luar_negeri,
            'negara_mitra_luar_negeri' => $bc30->negara_mitra_luar_negeri,
            'pic_pembuat' => $bc30->pic_pembuat,
            'telepon_pembuat' => $bc30->telepon_pembuat,
            'lokasi_siap_periksa' => $bc30->lokasi_siap_periksa,
            'tanggal_periksa' => date('Y-m-d'),
            'bank_kode' => $bc30->bank_kode,
            'bank_nama' => $bc30->bank_nama,
            'raw_payload' => $newPayload,
            'is_schema_valid' => false,
            'schema_validation_message' => 'Draft hasil clone - silakan perbarui nomor Invoice/Booking/B/L, tanggal PKB, dan lakukan Pre-Check.',
        ]);

        return redirect()->route('bc30.edit', $cloned->id)
            ->with('success', "Draft BC 3.0 berhasil digandakan dari {$bc30->nomor_aju} menjadi Nomor Aju baru: {$newNomorAju}");
    }

    /**
     * Audit kepatuhan & rekonsiliasi real-time langsung dari state Wizard BC 3.0 (AJAX / GET).
     */
    public function complianceCheck(Request $request, CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        $wizardInput = $request->input('wizard_payload');
        if (is_string($wizardInput)) {
            $decoded = json_decode($wizardInput, true);
            $wizardInput = is_array($decoded) ? $decoded : null;
        }

        if (is_array($wizardInput)) {
            $inputData = $this->mergeWizardPayloadToBuildInput($wizardInput, $bc30);
            $inputData['nomor_aju'] = $bc30->nomor_aju;
            $payload = DocumentBC30Service::buildPayload($inputData);
        } else {
            $payload = $bc30->raw_payload ?? [];
        }

        $compliance = DocumentBC30Service::validateCompliance($payload);

        return response()->json([
            'success' => true,
            'compliance' => $compliance,
            'pungutan' => $payload['pungutan'] ?? [],
            'header' => $payload['header'] ?? [],
        ]);
    }

    /**
     * Mengembalikan status dokumen setelah kirim CEISA kembali ke DRAFT
     */
    public function reopenDraft(CeisaDocument $bc30)
    {
        $this->ensureBc30($bc30);

        if ($bc30->isBillingLocked()) {
            return redirect()->route('bc30.show', $bc30->id)
                ->with('error', 'Dokumen tidak dapat dikembalikan ke DRAFT karena Billing / Respon Kepabeanan telah diterbitkan oleh CEISA DJBC.');
        }

        $user = auth()->user();

        if (!$user->isSuperAdmin() && !$user->hasPermission('document.edit_after_ceisa')) {
            abort(403, 'Akses Ditolak: Anda memerlukan hak akses izin "document.edit_after_ceisa" untuk membuka kembali dokumen yang sudah terkirim ke status DRAFT.');
        }

        $prevStatus = $bc30->status;
        $this->documentService->recordVersionSnapshot(
            $bc30,
            'REOPEN_DRAFT',
            'Dokumen dibuka kembali ke status DRAFT oleh ' . $user->name,
            $prevStatus,
            'DRAFT'
        );

        $bc30->update([
            'status' => 'DRAFT',
            'status_description' => 'Dokumen dibuka kembali ke status DRAFT oleh ' . $user->name . ' (Status sebelumnya: ' . $prevStatus . ') untuk revisi/perbaikan data.',
            'is_schema_valid' => false,
            'schema_validation_message' => 'Status dikembalikan ke DRAFT. Silakan lakukan validasi skema ulang sebelum pengiriman berikutnya.',
            'version_number' => max(1, ((int) $bc30->version_number) + 1),
        ]);

        CeisaApiLog::create([
            'nomor_aju' => $bc30->nomor_aju,
            'endpoint' => '/document/bc-30/reopen-draft',
            'method' => 'POST',
            'status_code' => 200,
            'request_header' => ['user_id' => $user->id, 'user_name' => $user->name],
            'request_body' => ['status_lama' => $prevStatus],
            'response_body' => ['message' => 'Dokumen berhasil dikembalikan ke status DRAFT.'],
            'duration_ms' => 0,
            'is_success' => true,
        ]);

        if ($bc30->shipment && in_array($bc30->shipment->status_tahap, ['CEISA_SUBMITTED', 'BILLING_ISSUED'])) {
            $bc30->shipment->update([
                'status_tahap' => 'DRAFT_REVIEW',
            ]);
        }

        return redirect()->route('bc30.show', $bc30->id)
            ->with('success', 'Dokumen BC 3.0 berhasil dikembalikan ke status DRAFT. Anda kini dapat mengedit data.');
    }

}
