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
    protected CeisaDocumentService $documentService;
    protected \App\Services\Ceisa\CeisaKursService $kursService;
    protected \App\Services\Shipment\ShipmentWorkflowService $workflowService;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:document.view', only: ['index', 'show', 'exportJson', 'complianceCheck']),
            new Middleware('permission:document.create', only: ['create', 'store', 'cloneDraft']),
            new Middleware('permission:document.create|document.edit|document.delete', only: ['destroy']),
            new Middleware('permission:document.edit|document.edit_after_ceisa', only: ['edit', 'update', 'uploadWizardDocument', 'uploadWizardBundle', 'resyncExtraction']),
            new Middleware('permission:document.edit_after_ceisa', only: ['reopenDraft']),
            new Middleware('permission:ceisa.submit', only: ['submit', 'retrySubmit', 'checkSchema', 'checkStatus', 'fetchResponse']),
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

        // Hitung statistik Lartas produk & dokumen dalam 1 batch lookup (hindari N+1)
        $statsRows = CeisaDocument::where('jenis_dokumen', '30')->get(['id', 'raw_payload']);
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
            ])
                ->latest()
                ->get();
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
        $defaultNomorAju = DocumentBC30Service::generateNomorAju();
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
            'ndbm_kurs' => 'required|numeric|gt:0',
            'kode_valuta' => 'required|string|max:5',
            'fob' => 'required|numeric|min:0.01',
            'freight' => 'nullable|numeric|min:0',
            'asuransi' => 'nullable|numeric|min:0',
            'bruto' => 'required|numeric|min:0.01',
            'netto' => 'required|numeric|min:0.01|lte:bruto',
            'buyer_nama' => 'required|string|max:255',
            'buyer_negara' => 'required|string|max:5',
            'buyer_alamat' => 'nullable|string|max:500',
            'invoice_no' => 'required|string|max:100',
            'invoice_date' => 'required|date',
            'nama_sarana_pengangkut' => 'required|string|max:255',
            'nomor_voyage' => 'nullable|string|max:50',
            'pelabuhan_muat' => 'required|string|max:10',
            'pelabuhan_bongkar' => 'required|string|max:10',
            'nomor_kontainer' => 'nullable|string|max:30',
            'ukuran_kontainer' => 'nullable|string|max:10',
            'pic_pembuat' => 'nullable|string|max:120',
            'telepon_pembuat' => 'nullable|string|max:50',
            'lokasi_siap_periksa' => 'nullable|string|max:255',
            'tanggal_periksa' => 'nullable|date',
            'bank_kode' => 'nullable|string|max:20',
            'bank_nama' => 'nullable|string|max:255',
            'barang' => 'required|array|min:1',
        ]);

        $nomorAju = DocumentBC30Service::generateNomorAju($validated['kode_kantor']);
        $validated['nomor_aju'] = $nomorAju;

        $payload = DocumentBC30Service::buildPayload($validated);
        $compliance = DocumentBC30Service::validateCompliance($payload);

        $fob = $payload['header']['fob'];
        $fobRupiah = $payload['header']['fobRupiah'];
        $kantorName = (\App\Models\CeisaReference::options('kantor_pabean')[$validated['kode_kantor']] ?? null)
            ?? config('ceisa.kantor_pabean.' . $validated['kode_kantor'], 'KPU Tanjung Priok');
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
            'nama_perusahaan_lokal' => config('ceisa.company.name'),
            'npwp_perusahaan_lokal' => config('ceisa.company.npwp'),
            'nama_mitra_luar_negeri' => $validated['buyer_nama'],
            'negara_mitra_luar_negeri' => strtoupper(substr($validated['buyer_negara'], 0, 2)),
            'pic_pembuat' => $payload['kesiapanBarang'][0]['namaPic'] ?? ($validated['pic_pembuat'] ?? null),
            'telepon_pembuat' => $payload['kesiapanBarang'][0]['nomorTelpPic'] ?? ($validated['telepon_pembuat'] ?? null),
            'lokasi_siap_periksa' => $payload['kesiapanBarang'][0]['lokasiSiapPeriksa'] ?? ($validated['lokasi_siap_periksa'] ?? null),
            'tanggal_periksa' => $payload['kesiapanBarang'][0]['tanggalPkb'] ?? ($validated['tanggal_periksa'] ?? null),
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
            }
        }

        return redirect()->route('bc30.edit', $doc->id)
            ->with('success', "Dokumen BC 3.0 (PEB) berhasil dibuat dengan Nomor Aju: {$nomorAju}. Silakan tinjau pada wizard 9 tahap.");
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

        $dokumenRef = config('ceisa.kode_dokumen', [
            '380' => 'Commercial Invoice',
            '217' => 'Packing List',
            '705' => 'Bill of Lading / Booking Confirmation',
            '861' => 'Certificate of Origin (e-COO)',
            '430' => 'Polis Asuransi',
        ]);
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
        $initialCompliance = DocumentBC30Service::validateCompliance($payload);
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

        if (!$bc30->canEditData()) {
            $msg = "Dokumen BC 3.0 (Nomor Aju: {$bc30->nomor_aju}) telah berstatus Billing / Respon Resmi dan terkunci permanen untuk menjaga integritas data pabean.";
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            return redirect()->route('bc30.show', $bc30->id)->with('error', $msg);
        }

        $user = auth()->user();
        $isDraft = ($bc30->status === 'DRAFT');

        $wizardInput = $request->input('wizard_payload');
        if (is_string($wizardInput)) {
            $decoded = json_decode($wizardInput, true);
            $wizardInput = is_array($decoded) ? $decoded : null;
        }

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
                'pelabuhan_muat' => 'required|string|max:10',
                'pelabuhan_bongkar' => 'required|string|max:10',
                'barang' => 'required|array|min:1',
            ]);
        }

        $validated['nomor_aju'] = $bc30->nomor_aju;
        \App\Models\CeisaReference::syncFromData($validated);

        $payload = DocumentBC30Service::buildPayload($validated);
        $compliance = DocumentBC30Service::validateCompliance($payload);

        $fob = $payload['header']['fob'];
        $fobRupiah = $payload['header']['fobRupiah'];
        $kodeKantor = $validated['kode_kantor'] ?? $bc30->kode_kantor;
        $kantorName = (\App\Models\CeisaReference::options('kantor_pabean')[$kodeKantor] ?? null)
            ?? config('ceisa.kantor_pabean.' . $kodeKantor, $bc30->nama_kantor);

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
            'bank_kode' => $validated['bank_kode'] ?? ($payload['bankDevisa'][0]['kodeBank'] ?? null),
            'bank_nama' => $validated['bank_nama'] ?? ($payload['bankDevisa'][0]['namaBank'] ?? null),
            'raw_payload' => $payload,
            'is_schema_valid' => (bool) ($compliance['valid'] ?? false),
            'schema_validation_message' => ($compliance['valid'] ?? false)
                ? 'Validasi kepatuhan lokal lolos (Skor ' . ($compliance['score'] ?? 100) . '%). Siap Validasi Skema DJBC.'
                : 'Ditemukan ' . count($compliance['errors'] ?? []) . ' hal perlu dilengkapi: ' . (collect($compliance['errors'])->first()['message'] ?? ''),
        ]);

        if ($bc30->shipment) {
            $containerJoined = collect($payload['kontainer'] ?? [])->pluck('nomorKontainer')->filter()->implode(', ');
            $bc30->shipment->update([
                'kode_valuta' => strtoupper((string) ($validated['kode_valuta'] ?? $bc30->kode_valuta)),
                'ndbm_kurs' => $validated['ndbm_kurs'],
                'total_nilai_valuta' => $fob,
                'total_nilai_idr' => $fobRupiah,
                'total_bruto' => $validated['bruto'],
                'total_netto' => $validated['netto'],
                'total_kemasan' => $totalKemasan,
                'total_kontainer' => $totalKontainer,
                'nomor_kontainer' => $containerJoined !== '' ? $containerJoined : $bc30->shipment->nomor_kontainer,
            ]);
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

        $validated = $request->validate([
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,txt,csv|max:10240',
            'kode_dokumen' => 'nullable|string|max:10',
            'nomor_dokumen' => 'nullable|string|max:100',
            'tanggal_dokumen' => 'nullable|date',
            'purpose' => 'nullable|string|in:dokumen,pebdraft,freight',
            'doc_index' => 'nullable|integer',
            'use_ai' => 'nullable',
            'ai_model' => 'nullable|string|max:100',
        ]);

        $shipment = $bc30->shipment ?? $this->workflowService->ensureShipmentForCeisaDocument($bc30);
        $kodeDok = $validated['kode_dokumen'] ?? '380';
        $purpose = $validated['purpose'] ?? 'dokumen';
        $nomorDokInput = $validated['nomor_dokumen'] ?? null;
        $tglDokInput = $validated['tanggal_dokumen'] ?? null;

        $slot = match ($kodeDok) {
            '380' => 'INVOICE',
            '705', '740' => 'BL_AWB',
            '217' => 'PACKING_LIST',
            '861' => 'COO_FORME',
            '430' => 'INSURANCE',
            default => 'PERIJINAN_LARTAS',
        };

        $notePrefix = match ($purpose) {
            'pebdraft' => 'Draft PEB / Booking',
            'freight' => 'Bukti Freight Ekspor',
            default => "Lampiran CEISA 3.0 Kode {$kodeDok}",
        };

        $file = $request->file('file');
        $doc = $this->workflowService->uploadDocument(
            $shipment,
            $slot,
            $file,
            "{$notePrefix}: " . ($nomorDokInput ?: $file->getClientOriginalName())
        );

        $previewEntry = $this->formatPreviewFileEntry($shipment, $doc);
        $docEntry = [
            'kodeDokumen' => $kodeDok,
            'nomorDokumen' => $nomorDokInput ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            'tanggalDokumen' => $tglDokInput ?: date('Y-m-d'),
            'shipmentDocumentId' => $doc->id,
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
                    if (empty($nomorDokInput)) {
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
                    if (empty($tglDokInput)) {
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

        foreach ($filesToProcess as $file) {
            $origName = $file->getClientOriginalName();
            $text = $extractionService->extractTextFromFile($file);

            $classification = $this->classifyFileForCustoms($origName, $text, true);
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

            $matchedIdx = -1;
            foreach ($currentDokumen as $idx => $row) {
                if (($row['kodeDokumen'] ?? '') === $kodeDok && empty($row['shipmentDocumentId'])) {
                    $matchedIdx = $idx;
                    break;
                }
            }

            if ($matchedIdx !== -1) {
                $currentDokumen[$matchedIdx]['shipmentDocumentId'] = $doc->id;
                if (empty($currentDokumen[$matchedIdx]['nomorDokumen']) || $currentDokumen[$matchedIdx]['nomorDokumen'] === '-') {
                    $currentDokumen[$matchedIdx]['nomorDokumen'] = $nomorDok;
                }
                if (empty($currentDokumen[$matchedIdx]['tanggalDokumen']) || $currentDokumen[$matchedIdx]['tanggalDokumen'] === '-') {
                    $currentDokumen[$matchedIdx]['tanggalDokumen'] = $tglDok;
                }
                $matchedRows++;
            } else {
                $currentDokumen[] = [
                    'seriDokumen' => count($currentDokumen) + 1,
                    'kodeDokumen' => $kodeDok,
                    'nomorDokumen' => $nomorDok,
                    'tanggalDokumen' => $tglDok,
                    'shipmentDocumentId' => $doc->id,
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
    protected function classifyFileForCustoms(string $originalName, string $sampleText = '', bool $isExport = true): array
    {
        $upperName = strtoupper($originalName);
        $normalizedName = strtoupper(trim((string) preg_replace('/[_\-.]+/', ' ', pathinfo($originalName, PATHINFO_FILENAME))));
        $upperText = strtoupper(substr($sampleText, 0, 4000));
        $combined = $normalizedName . ' ' . $upperText;

        if (preg_match('/\b(COMMERCIAL\s+INVOICE|PROFORMA\s+INVOICE|INVOICE|INV|FAKTUR)\b/i', $combined) || preg_match('/(?:^|_)INV(?:OICE)?(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '380';
            $slot = 'INVOICE';
            $label = 'Commercial Invoice Ekspor';
        } elseif (preg_match('/\b(PACKING\s+LIST|WEIGHT\s+LIST|PACKING|PKL|P\/L)\b/i', $combined) || preg_match('/(?:^|_)(?:EXP_)?PL(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '217';
            $slot = 'PACKING_LIST';
            $label = 'Packing List Ekspor';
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
        } elseif (preg_match('/\b(BILL\s+OF\s+LADING|OCEAN\s+B\/L|HOUSE\s+B\/L|HOUSE\s+BL|HBL|B\/L|BOOKING\s+CONFIRMATION|SHIPPING\s+INSTRUCTION|BOOKING|S\/I)\b/i', $combined) || preg_match('/(?:^|_)BL(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '705';
            $slot = 'BL_AWB';
            $label = 'Bill of Lading / Booking Ekspor';
        } elseif (preg_match('/\b(E-?COO|E-?CO|ELECTRONIC\s+CERTIFICATE\s+OF\s+ORIGIN)\b/i', $combined)) {
            $kode = '861';
            $slot = 'COO_FORME';
            $label = 'Certificate of Origin (e-COO / Form SKA)';
        } elseif (preg_match('/\b(CERTIFICATE\s+OF\s+ORIGIN|COO|SKA|ACFTA|ATIGA|FORM[\s_\-]*[ED]|FORM[\s_\-]*AK|FORM[\s_\-]*AI)\b/i', $combined) || preg_match('/(?:^|[^A-Z0-9])(?:COO|SKA|FORME|FE|FD)(?:[^A-Z0-9]|$)/i', $upperName)) {
            $kode = '861';
            $slot = 'COO_FORME';
            $label = 'Certificate of Origin (COO / SKA)';
        } elseif (preg_match('/\b(V-?LEGAL|SVLK|FLEGT)\b/i', $combined)) {
            $kode = '854';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Dokumen V-Legal / FLEGT';
        } elseif (preg_match('/\b(LAPORAN\s+SURVEYOR|SURVEYOR\s+REPORT)\b/i', $combined) || preg_match('/(?:^|_)LS(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '880';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Laporan Surveyor Ekspor (LS)';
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
        } elseif (preg_match('/\b(PERSETUJUAN\s+EKSPOR|PE\s+KEMENDAG|ET-?KOPI)\b/i', $combined) || preg_match('/(?:^|_)PE(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '810';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Persetujuan Ekspor (PE Kemendag)';
        } elseif (preg_match('/\b(LETTER\s+OF\s+CREDIT|L\/C)\b/i', $combined)) {
            $kode = '465';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Letter of Credit (L/C)';
        } elseif (preg_match('/\b(DHE|DEVISA\s+HASIL\s+EKSPOR)\b/i', $combined)) {
            $kode = '111';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Bank Devisa Hasil Ekspor (DHE)';
        } elseif (preg_match('/\b(INSURANCE|ASURANSI|POLIS|MARINE\s+CARGO)\b/i', $combined)) {
            $kode = '999';
            $slot = 'INSURANCE';
            $label = 'Polis Asuransi Kargo';
        } else {
            $kode = '999';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Dokumen Pelengkap Ekspor';
        }

        $nomor = null;
        if (preg_match('/(?:INVOICE\s*NO\.?|INV\s*NO\.?|COMMERCIAL\s+INVOICE\s*NO\.?|PACKING\s*LIST\s*NO\.?|P\/?L\s*NO\.?|PACKING\s*NO\.?|B\/?L\s*NO\.?|BL#|AWB\s*NO\.?|MAWB\s*NO\.?|HAWB\s*NO\.?|BKG\s*NO\.?|BOOKING\s*NO\.?|COO\s*NO\.?|SKA\s*NO\.?|CERTIFICATE\s+NO\.?|REFERENCE\s+NO\.?|REF\.?\s*NO\.?|FORM\s+[A-Z]+\s+NO\.?|DOCUMENT\s*NO\.?)[\s:#\-]+([A-Z0-9\-\/]{4,30})/i', $upperText, $m)) {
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
            $cleanName = preg_replace('/^(EXP_INV|EXP_PL|INVOICE|INV|PACKING_LIST|PACKING|PKL|PL|BL|AWB|MAWB|HAWB|COO|FORME|SKA|FE|FD|INSURANCE|DOC)[_\-\s]*/i', '', $baseName);
            $nomor = !empty($cleanName) && strlen($cleanName) >= 3 ? strtoupper($cleanName) : strtoupper($baseName);
        }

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
     * Petakan hasil ekstraksi DocumentExtractionService ke struktur sinkronisasi Wizard BC 3.0.
     *
     * @param  array<string, mixed>  $extracted
     * @return array{sync_data: array<string, mixed>, extracted: array<string, mixed>, summary: array<string, mixed>}
     */
    protected function buildBc30WizardSyncPayload(array $extracted): array
    {
        $pol = $extracted['port_of_loading_code'] ?? $extracted['port_of_loading'] ?? null;
        $pod = $extracted['port_of_discharge_code'] ?? $extracted['port_of_discharge'] ?? null;

        $syncData = [
            'header' => [
                'kode_kantor' => $extracted['kode_kantor'] ?? null,
                'pelabuhan_muat' => $pol,
                'pelabuhan_ekspor' => $pol,
                'pelabuhan_bongkar' => $pod,
            ],
            'entitas' => [
                'buyer_nama' => $extracted['buyer_nama'] ?? ($extracted['exporter_name'] ?? null),
                'buyer_negara' => $extracted['buyer_negara'] ?? ($extracted['exporter_country'] ?? null),
                'buyer_alamat' => $extracted['buyer_alamat'] ?? ($extracted['exporter_address'] ?? null),
                'eksportir_nama' => $extracted['client_name'] ?? null,
                'eksportir_npwp' => $extracted['client_npwp'] ?? null,
                'eksportir_alamat' => $extracted['client_address'] ?? null,
            ],
            'pengangkut' => [
                'nama_sarana_pengangkut' => $extracted['vessel_name'] ?? null,
                'voyage_no' => $extracted['voyage_number'] ?? null,
                'bendera_sarana_pengangkut' => $extracted['bendera_kapal'] ?? ($extracted['vessel_flag'] ?? null),
                'cara_angkut' => $extracted['cara_pengangkutan'] ?? '1',
                'pelabuhan_muat' => $pol,
                'pelabuhan_bongkar' => $pod,
                'tanggal_ekspor' => $extracted['etd_date'] ?? ($extracted['tgl_bl'] ?? ($extracted['eta'] ?? null)),
            ],
            'transaksi' => [
                'kode_valuta' => $extracted['currency'] ?? 'USD',
                'ndbm_kurs' => (float) ($extracted['ndbm_kurs'] ?? 0),
                'kode_incoterm' => $extracted['incoterm'] ?? null,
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
            'buyer' => $syncData['entitas']['buyer_nama'] ?: '-',
            'bl' => $syncData['dokumen_nomor']['bl'] ?: '-',
            'invoice' => $syncData['dokumen_nomor']['invoice'] ?: '-',
            'vessel' => trim(($syncData['pengangkut']['nama_sarana_pengangkut'] ?? '') . ' ' . ($syncData['pengangkut']['voyage_no'] ?? '')) ?: '-',
            'fob' => $currency . ' ' . number_format((float) $syncData['transaksi']['fob'], 2),
            'bruto' => number_format((float) $syncData['transaksi']['bruto'], 2) . ' KGM',
            'containers' => $syncData['kemasan']['nomor_kontainer'] ?: '-',
            'items_count' => count($syncData['items']),
        ];

        return [
            'sync_data' => $syncData,
            'extracted' => $extracted,
            'summary' => $summary,
        ];
    }

    /**
     * Konfigurasi & status kesiapan AI/Vision untuk wizard BC 3.0.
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
     * Baca ulang seluruh berkas PDF/dokumen fisik tersimpan dan ekstrak data kepabeanan untuk form wizard BC 3.0
     */
    public function resyncExtraction(CeisaDocument $bc30, Request $request, \App\Services\Shipment\DocumentExtractionService $extractionService)
    {
        $this->ensureBc30($bc30);

        if (!$bc30->canEditData()) {
            return response()->json(['success' => false, 'message' => 'Dokumen telah terbit Billing / NPE resmi di CEISA dan terkunci permanen.'], 403);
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
            $this->persistExtractedSyncToDocument($bc30, $shipment, $payload['sync_data'], $extracted, null, null, true);
            $aiUsed = (bool) ($extracted['ai_used'] ?? false);

            return response()->json([
                'success' => true,
                'message' => 'Berhasil membaca ulang ' . count($filePaths) . ' berkas fisik ekspor' . ($aiUsed ? ' menggunakan AI/Vision' : ' (Rule Engine)') . ' dan menyinkronkan data PEB BC 3.0.',
                'files_count' => count($filePaths),
                'sync_data' => $payload['sync_data'],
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
            'schema_validation_message' => 'Draft hasil clone — silakan perbarui nomor Invoice/Booking/B/L, tanggal PKB, dan lakukan Pre-Check.',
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

    /**
     * Format entri preview dokumen untuk split-screen viewer
     */
    protected function formatPreviewFileEntry(Shipment $shipment, ShipmentDocument $doc): array
    {
        $ext = strtolower(pathinfo((string) ($doc->nama_file ?? $doc->file_path), PATHINFO_EXTENSION));
        $previewable = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'txt', 'csv'], true);

        return [
            'id' => $doc->id,
            'nama_file' => $doc->nama_file ?? basename((string) $doc->file_path),
            'jenis_dokumen' => $doc->jenis_dokumen,
            'ext' => strtoupper($ext ?: 'PDF'),
            'file_path' => $doc->file_path,
            'preview_url' => route('core.document.preview-doc', ['id' => $shipment->id, 'docId' => $doc->id], false),
            'download_url' => route('core.document.download-doc', ['id' => $shipment->id, 'docId' => $doc->id], false),
            'is_image' => in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true),
            'is_pdf' => ($ext === 'pdf'),
            'is_previewable' => $previewable,
            'status' => $doc->status,
            'catatan' => $doc->catatan,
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

    protected function buildPreviewAndLinkedDocs(Shipment $shipment, array $payload): array
    {
        $uploadedDocs = $shipment->documents
            ->filter(fn ($d) => !empty($d->file_path) && $this->resolveDocumentDisk($d->file_path) !== null)
            ->sortByDesc(fn ($d) => ($d->is_current ? 1 : 0) . '_' . optional($d->created_at)->timestamp)
            ->values();

        $previewFiles = $uploadedDocs->map(fn ($d) => $this->formatPreviewFileEntry($shipment, $d))->values()->all();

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
                ['seriDokumen' => 2, 'kodeDokumen' => '217', 'nomorDokumen' => 'PL/' . ($shipment->nomor_bl_awb ?? date('Ymd')), 'tanggalDokumen' => $docDate],
                ['seriDokumen' => 3, 'kodeDokumen' => '705', 'nomorDokumen' => $shipment->nomor_bl_awb ?? ('BL-' . date('Ymd')), 'tanggalDokumen' => $docDate],
            ];
        }

        $dokumenList = [];
        foreach ($rawDokumen as $idx => $d) {
            $kode = (string) ($d['kodeDokumen'] ?? '380');
            $docId = $d['shipmentDocumentId'] ?? null;
            if (!$docId && isset($kodeToSlotMap[$kode])) {
                $matched = $uploadedDocs->firstWhere(fn ($u) => in_array($u->jenis_dokumen, $kodeToSlotMap[$kode], true));
                $docId = $matched?->id;
            }
            $dokumenList[] = [
                'seriDokumen' => (int) ($d['seriDokumen'] ?? ($idx + 1)),
                'kodeDokumen' => $kode,
                'nomorDokumen' => (string) ($d['nomorDokumen'] ?? ''),
                'tanggalDokumen' => (string) ($d['tanggalDokumen'] ?? date('Y-m-d')),
                'shipmentDocumentId' => $docId,
            ];
        }

        return [$previewFiles, $dokumenList];
    }

    /**
     * Ambil daftar path berkas fisik aktif (is_current = true) pada shipment untuk ekstraksi dokumen PEB.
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
     * Persist hasil ekstraksi ke raw_payload CEISA BC 3.0 & kolom Shipment agar tidak hilang saat refresh halaman.
     *
     * @param  array<string, mixed>  $syncData
     * @param  array<string, mixed>  $extracted
     * @param  array<int, array<string, mixed>>|null  $overrideDokumen
     * @param  array<string, mixed>|null  $singleDocEntry
     */
    protected function persistExtractedSyncToDocument(
        CeisaDocument $bc30,
        Shipment $shipment,
        array $syncData,
        array $extracted = [],
        ?array $overrideDokumen = null,
        ?array $singleDocEntry = null,
        bool $forceReplaceBarang = false
    ): void {
        if (!$bc30->canEditData()) {
            return;
        }

        $payload = is_array($bc30->raw_payload) ? $bc30->raw_payload : [];
        \App\Models\CeisaReference::syncFromData(array_merge($syncData, [
            'port_of_loading_label' => $extracted['port_of_loading_label'] ?? ($extracted['port_of_loading'] ?? null),
            'port_of_discharge_label' => $extracted['port_of_discharge_label'] ?? ($extracted['port_of_discharge'] ?? null),
        ]));

        // 0. Header Kantor & Pelabuhan
        $hSync = $syncData['header'] ?? [];
        $pSync = $syncData['pengangkut'] ?? [];

        if (!empty($hSync['kode_kantor']) && empty($bc30->kode_kantor)) {
            $payload['kodeKantor'] = (string) $hSync['kode_kantor'];
            $bc30->kode_kantor = (string) $hSync['kode_kantor'];
        }
        $pol = trim((string) ($hSync['pelabuhan_muat'] ?? ($pSync['pelabuhan_muat'] ?? '')));
        if ($pol !== '') {
            $payload['kodePelMuat'] = strtoupper($pol);
            $payload['kodePelEkspor'] = strtoupper((string) ($hSync['pelabuhan_ekspor'] ?? $pol));
            if (is_array($payload['header'] ?? null)) {
                $payload['header']['kodePelMuat'] = strtoupper($pol);
                $payload['header']['kodePelEkspor'] = strtoupper((string) ($hSync['pelabuhan_ekspor'] ?? $pol));
            }
            $shipment->pelabuhan_muat = strtoupper($pol);
        }
        $pod = trim((string) ($hSync['pelabuhan_bongkar'] ?? ($pSync['pelabuhan_bongkar'] ?? '')));
        if ($pod !== '') {
            $payload['kodePelTujuan'] = strtoupper($pod);
            $payload['kodePelBongkar'] = strtoupper($pod);
            if (is_array($payload['header'] ?? null)) {
                $payload['header']['kodePelBongkar'] = strtoupper($pod);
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
            $payload['kodeJenisPengangkutan'] = (string) $pSync['cara_angkut'];
        }
        if (!empty($pSync['nama_sarana_pengangkut'])) {
            $angkut['namaPengangkut'] = (string) $pSync['nama_sarana_pengangkut'];
            $shipment->nama_kapal = (string) $pSync['nama_sarana_pengangkut'];
        }
        $voyage = trim((string) ($pSync['voyage_no'] ?? ($pSync['nomor_voyage'] ?? '')));
        if ($voyage !== '') {
            $angkut['nomorPengangkut'] = $voyage;
            $shipment->voyage_no = $voyage;
        }
        $flag = trim((string) ($pSync['bendera_sarana_pengangkut'] ?? ($pSync['bendera_kapal'] ?? '')));
        if ($flag !== '') {
            $angkut['kodeBendera'] = strtoupper($flag);
        }
        if (!empty($pSync['tanggal_ekspor'])) {
            $payload['tanggalEkspor'] = (string) $pSync['tanggal_ekspor'];
            $angkut['tanggalKeberangkatan'] = (string) $pSync['tanggal_ekspor'];
            $shipment->etd_date = $pSync['tanggal_ekspor'];
        }
        $payload['pengangkut'] = [$angkut];

        // 2. Kontainer & Kemasan
        $kSync = $syncData['kemasan'] ?? [];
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

        $totKemasan = (int) ($kSync['total_kemasan'] ?? 0);
        if ($totKemasan > 0) {
            $jenisKem = (string) (($kSync['jenis_kemasan'] ?? '') ?: 'PK');
            $merkKem = (string) (($kSync['merk_kemasan'] ?? '') ?: 'N/M');
            $payload['kemasan'] = [[
                'seriKemasan' => 1,
                'kodeJenisKemasan' => $jenisKem,
                'jumlahKemasan' => $totKemasan,
                'merkKemasan' => $merkKem,
            ]];
            $bc30->total_kemasan = $totKemasan;
            $shipment->total_kemasan = $totKemasan;
            $shipment->jenis_kemasan = $jenisKem;
        }

        // 3. Transaksi & Bobot
        $tSync = $syncData['transaksi'] ?? [];
        if (!empty($tSync['kode_valuta'])) {
            $bc30->kode_valuta = (string) $tSync['kode_valuta'];
            $shipment->kode_valuta = (string) $tSync['kode_valuta'];
            $payload['kodeValuta'] = (string) $tSync['kode_valuta'];
        }
        if ((float) ($tSync['ndbm_kurs'] ?? 0) > 0) {
            $bc30->ndbm_kurs = (float) $tSync['ndbm_kurs'];
            $shipment->ndbm_kurs = (float) $tSync['ndbm_kurs'];
            $payload['ndpbm'] = (float) $tSync['ndbm_kurs'];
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
            $bc30->total_nilai = $fobVal;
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
            $bc30->total_bruto = (float) $tSync['bruto'];
            $shipment->total_bruto = (float) $tSync['bruto'];
        }
        if ((float) ($tSync['netto'] ?? 0) > 0) {
            $payload['netto'] = (float) $tSync['netto'];
            $bc30->total_netto = (float) $tSync['netto'];
            $shipment->total_netto = (float) $tSync['netto'];
        }

        // 4. Entitas Buyer Luar Negeri
        $eSync = $syncData['entitas'] ?? [];
        $entitas = is_array($payload['entitas'] ?? null) ? $payload['entitas'] : [];
        if (!empty($eSync['buyer_nama'])) {
            $bc30->nama_mitra_luar_negeri = (string) $eSync['buyer_nama'];
            if (!empty($eSync['buyer_negara'])) {
                $bc30->negara_mitra_luar_negeri = strtoupper((string) $eSync['buyer_negara']);
                $payload['kodeNegaraTujuan'] = strtoupper((string) $eSync['buyer_negara']);
            }
            $foundIdx = null;
            foreach ($entitas as $ei => $row) {
                if (in_array((string) ($row['kodeEntitas'] ?? ''), ['6', '8'], true)) {
                    $foundIdx = $ei;
                    break;
                }
            }
            $entry = $foundIdx !== null ? $entitas[$foundIdx] : ['kodeEntitas' => '6'];
            $entry['namaEntitas'] = (string) $eSync['buyer_nama'];
            if (!empty($eSync['buyer_negara'])) {
                $entry['kodeNegara'] = strtoupper((string) $eSync['buyer_negara']);
            }
            if (!empty($eSync['buyer_alamat'])) {
                $entry['alamatEntitas'] = (string) $eSync['buyer_alamat'];
            }
            if ($foundIdx !== null) {
                $entitas[$foundIdx] = $entry;
            } else {
                $entitas[] = $entry;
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
            ['codes' => ['380'], 'default' => '380', 'num' => $dNomor['invoice'] ?? null, 'date' => $dNomor['tgl_invoice'] ?? null],
            ['codes' => ['217'], 'default' => '217', 'num' => $dNomor['packing_list'] ?? null, 'date' => $dNomor['tgl_packing_list'] ?? ($dNomor['tgl_invoice'] ?? null)],
            ['codes' => ['705', '704', '740', '741'], 'default' => '705', 'num' => $dNomor['bl'] ?? null, 'date' => $dNomor['tgl_bl'] ?? null],
            ['codes' => ['861'], 'default' => '861', 'num' => $dNomor['coo'] ?? null, 'date' => $dNomor['tgl_coo'] ?? null],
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
            } else {
                $dokumenList[] = [
                    'seriDokumen' => count($dokumenList) + 1,
                    'kodeDokumen' => $target['default'],
                    'nomorDokumen' => $num,
                    'tanggalDokumen' => ($targetDate !== '' ? $targetDate : date('Y-m-d')),
                ];
            }
        }
        foreach ($dokumenList as $di => &$dRow) {
            $dRow['seriDokumen'] = $di + 1;
        }
        unset($dRow);
        $payload['dokumen'] = $dokumenList;

        // 6. Barang Ekspor (isi jika kosong/belum terklasifikasi, atau timpa ulang saat user menjalankan Re-Sync Ekstraksi)
        $syncItems = $syncData['items'] ?? [];
        $existingBarang = is_array($payload['barang'] ?? null) ? $payload['barang'] : [];
        if (!empty($syncItems) && ($forceReplaceBarang || $this->shouldReplaceBarangPayload($existingBarang))) {
            $newBarang = [];
            foreach (array_values($syncItems) as $idx => $it) {
                $hs = preg_replace('/[^0-9]/', '', (string) ($it['kode_hs'] ?? ($it['pos_tarif'] ?? '')));
                $newBarang[] = [
                    'seriBarang' => $idx + 1,
                    'posTarif' => $hs,
                    'uraian' => (string) ($it['uraian_barang'] ?? ''),
                    'merk' => (string) (($it['merk'] ?? '') ?: 'TANPA MEREK'),
                    'tipe' => (string) (($it['tipe'] ?? '') ?: 'TANPA TIPE'),
                    'ukuran' => (string) (($it['ukuran'] ?? '') ?: '-'),
                    'jumlahSatuan' => (float) ($it['jumlah_satuan'] ?? ($it['jumlah_kemasan'] ?? 1)),
                    'kodeSatuanBarang' => (string) ($it['satuan_barang'] ?? ($it['kode_satuan'] ?? 'PCE')),
                    'satuanCipl' => !empty($it['satuan_cipl']) ? strtoupper(trim((string) $it['satuan_cipl'])) : null,
                    'jumlahKemasan' => (float) ($it['jumlah_kemasan'] ?? 1),
                    'kodeJenisKemasan' => (string) ($it['jenis_kemasan'] ?? ($kSync['jenis_kemasan'] ?? 'PK')),
                    'netto' => (float) ($it['berat_netto'] ?? 0),
                    'fob' => (float) ($it['nilai_fob'] ?? ($it['nilai_barang'] ?? 0)),
                    'tarifBk' => (float) ($it['tarif_bk_persen'] ?? 0.0),
                    'nilaiDanaSawit' => 0.0,
                    'kodeDaerahAsal' => '3171',
                    'pernyataanLartas' => !empty($it['has_lartas']) ? 'Y' : 'T',
                    'barangDokumen' => [],
                ];
            }
            $payload['barang'] = $newBarang;
            $bc30->total_barang = count($newBarang);

            if ($forceReplaceBarang) {
                $shipment->items()->delete();
                foreach (array_values($syncItems) as $idx => $it) {
                    $shipment->items()->create([
                        'nomor_urut' => (int) ($it['nomor_urut'] ?? ($idx + 1)),
                        'uraian_barang' => (string) ($it['uraian_barang'] ?? ''),
                        'kode_hs' => $it['kode_hs'] ?? null,
                        'hs_confidence_score' => $it['hs_confidence_score'] ?? 0.90,
                        'hs_legal_basis' => $it['hs_legal_basis'] ?? null,
                        'negara_asal' => $it['negara_asal'] ?? 'ID',
                        'jumlah_kemasan' => (int) ($it['jumlah_kemasan'] ?? 1),
                        'jumlah_satuan' => (float) ($it['jumlah_satuan'] ?? ($it['jumlah_kemasan'] ?? 1)),
                        'jenis_kemasan' => (string) ($it['jenis_kemasan'] ?? ($kSync['jenis_kemasan'] ?? 'PK')),
                        'satuan_barang' => (string) ($it['satuan_barang'] ?? ($it['kode_satuan'] ?? 'PCE')),
                        'berat_netto' => (float) ($it['berat_netto'] ?? 0),
                        'berat_bruto' => (float) ($it['berat_bruto'] ?? 0),
                        'nilai_fob' => (float) ($it['nilai_fob'] ?? ($it['nilai_barang'] ?? 0)),
                        'tarif_bm_persen' => 0.0,
                        'tarif_ppn_persen' => 0.0,
                        'tarif_pph_persen' => 0.0,
                        'has_lartas' => (bool) ($it['has_lartas'] ?? false),
                        'lartas_info' => $it['lartas_info'] ?? 'Non-Lartas',
                    ]);
                }
            }
        }

        $bc30->raw_payload = $payload;
        $bc30->save();
        $shipment->save();
    }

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
            'SGSIN' => 'SGSIN - Port of Singapore',
            'MYPKG' => 'MYPKG - Port Klang, Malaysia',
            'THLCH' => 'THLCH - Laem Chabang, Thailand',
            'VNSGN' => 'VNSGN - Ho Chi Minh City (Cat Lai), Vietnam',
            'INNSA' => 'INNSA - Nhava Sheva (JNPT), India',
            'NLRTM' => 'NLRTM - Rotterdam, Netherlands',
            'DEHAM' => 'DEHAM - Hamburg, Germany',
            'USLAX' => 'USLAX - Los Angeles, United States',
        ];
        $fallbackNegara = [
            'US' => 'US - United States',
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
            'DE' => 'DE - Germany',
            'NL' => 'NL - Netherlands',
            'GB' => 'GB - United Kingdom',
            'AU' => 'AU - Australia',
            'ID' => 'ID - Indonesia',
        ];

        return [
            'pelabuhan' => array_merge($fallbackPelabuhan, \App\Models\CeisaReference::labeledOptions('pelabuhan', $fallbackPelabuhan)),
            'jenis_ekspor' => \App\Models\CeisaReference::labeledOptions('jenis_ekspor', [
                '1' => '1 - Ekspor Biasa',
                '2' => '2 - Ekspor Terikat Fasilitas (KITE/KB)',
                '3' => '3 - Ekspor Kembali (Re-Ekspor)',
                '4' => '4 - Ekspor Komoditas Khusus',
            ]),
            'kategori_ekspor' => \App\Models\CeisaReference::labeledOptions('kategori_ekspor', [
                '1' => '1 - Umum (General Cargo)',
                '2' => '2 - Barang Curah (Bulk Cargo)',
                '3' => '3 - Minyak & Gas (Oil & Gas)',
                '4' => '4 - Hasil Perikanan & Pertanian',
            ]),
            'cara_dagang' => \App\Models\CeisaReference::labeledOptions('cara_dagang', [
                '1' => '1 - Biasa / Normal',
                '2' => '2 - Imbal Dagang (Barter/Counter Trade)',
                '3' => '3 - Konsinyasi (Consignment)',
            ]),
            'cara_bayar' => \App\Models\CeisaReference::labeledOptions('cara_bayar', [
                '1' => '1 - Pembayaran Kemudian (Open Account)',
                '2' => '2 - Letter of Credit (L/C)',
                '3' => '3 - Pembayaran Dimuka (Advance Payment)',
                '4' => '4 - Collection / Dokumen Penagihan',
            ]),
            'cara_angkut' => \App\Models\CeisaReference::labeledOptions('cara_angkut', [
                '1' => '1 - LAUT',
                '2' => '2 - KERETA API',
                '3' => '3 - DARAT',
                '4' => '4 - UDARA',
                '5' => '5 - POS',
                '6' => '6 - MULTIMODA',
                '7' => '7 - INSTALASI / PIPA',
                '8' => '8 - PERAIRAN',
                '9' => '9 - LAINNYA',
            ]),
            'valuta' => \App\Models\CeisaReference::labeledOptions('valuta', [
                'USD' => 'USD - United States Dollar',
                'EUR' => 'EUR - Euro',
                'SGD' => 'SGD - Singapore Dollar',
                'JPY' => 'JPY - Japanese Yen',
                'CNY' => 'CNY - Chinese Yuan',
                'IDR' => 'IDR - Indonesian Rupiah',
            ]),
            'negara' => array_merge($fallbackNegara, \App\Models\CeisaReference::labeledOptions('negara', $fallbackNegara)),
            'incoterm' => \App\Models\CeisaReference::codes('incoterm', ['FOB', 'CIF', 'CFR', 'EXW', 'FCA']),
            'kemasan' => \App\Models\CeisaReference::labeledOptions('kemasan', [
                'PK' => 'PK - Package',
                'BG' => 'BG - Bag',
                'CT' => 'CT - Carton',
                'PX' => 'PX - Pallet',
                'DR' => 'DR - Drum',
                'CS' => 'CS - Case',
                'RO' => 'RO - Roll',
            ]),
            'satuan_labels' => \App\Models\CeisaReference::satuanOptionsWithCipl(),
            'satuan' => array_keys(\App\Models\CeisaReference::satuanOptionsWithCipl()),
            'satuan_cipl_hints' => \App\Models\CeisaReference::satuanCiplHintMap(),
            'ukuran_kontainer' => \App\Models\CeisaReference::codes('ukuran_kontainer', ['20', '40', '45', '60']),
            'bank_devisa' => \App\Models\CeisaReference::labeledOptions('bank_devisa', [
                'BMRI' => 'BMRI - Bank Mandiri',
                'BBCA' => 'BBCA - Bank Central Asia',
                'BBNI' => 'BBNI - Bank Negara Indonesia',
                'BBRI' => 'BBRI - Bank Rakyat Indonesia',
            ]),
            'tps' => \App\Models\CeisaReference::tpsOptions(),
            'kode_dokumen' => \App\Models\CeisaReference::options('dokumen') ?: config('ceisa.kode_dokumen', [
                '380' => 'Commercial Invoice',
                '217' => 'Packing List',
                '705' => 'Bill of Lading / Booking Confirmation',
                '740' => 'Air Waybill / Shipping Instruction',
                '861' => 'Certificate of Origin (e-COO)',
                '430' => 'Polis Asuransi',
                '854' => 'Laporan Surveyor Ekspor (LS)',
                '860' => 'Persetujuan Ekspor (PE Kemendag)',
                '880' => 'Dokumen V-Legal / SVLK (KLHK)',
                '831' => 'Phytosanitary / Sertifikat Karantina',
                '999' => 'Lain-lain / Dokumen Pendukung',
            ]),
        ];
    }

    protected function buildInitialWizardState(
        CeisaDocument $bc30,
        array $payload,
        array $header,
        array $barangList,
        array $dokumenList,
        ?Shipment $shipment
    ): array {
        $entitasByKode = collect($payload['entitas'] ?? [])->keyBy('kodeEntitas');
        $eEksp = $entitasByKode->get('2', []);
        $ePemilik = $entitasByKode->get('7', []);
        $eBuyer = $entitasByKode->get('6', $entitasByKode->get('8', []));
        $ePpjk = $entitasByKode->get('4', []);

        $angkut = $payload['pengangkut'][0] ?? [];
        $kesiapan = $payload['kesiapanBarang'][0] ?? [];
        $bankDevisa = $payload['bankDevisa'][0] ?? [];

        if (empty($barangList) && $shipment && $shipment->items->isNotEmpty()) {
            $barangList = $shipment->items->map(function ($it, $idx) use ($bc30) {
                return [
                    'seriBarang' => $idx + 1,
                    'posTarif' => $it->kode_hs ?? '',
                    'uraian' => $it->uraian_barang ?? '',
                    'merk' => $it->merk ?? '-',
                    'tipe' => $it->tipe ?? '-',
                    'ukuran' => $it->ukuran ?? '-',
                    'jumlahSatuan' => (float) ($it->jumlah_satuan ?: ($it->jumlah_kemasan ?? 1)),
                    'kodeSatuanBarang' => $it->satuan ?? 'KGM',
                    'jumlahKemasan' => (float) ($it->jumlah_kemasan ?? 1),
                    'kodeJenisKemasan' => $it->jenis_kemasan ?? 'PK',
                    'netto' => (float) ($it->berat_netto ?? 0),
                    'fob' => (float) ($it->nilai_fob ?? ($bc30->total_nilai ?: 0)),
                    'tarifBk' => (float) ($it->tarif_bk ?? 0.0),
                    'nilaiDanaSawit' => 0.0,
                    'kodeDaerahAsal' => '3171',
                    'pernyataanLartas' => !empty($it->is_lartas) ? 'Y' : 'T',
                    'barangDokumen' => [],
                ];
            })->all();
        }

        $formattedBarang = array_values(array_map(function ($b, $idx) {
            $tarifBk = 0.0;
            foreach (($b['barangTarif'] ?? []) as $bt) {
                if (strtoupper((string) ($bt['kodeJenisPungutan'] ?? '')) === 'BK') {
                    $tarifBk = (float) ($bt['tarif'] ?? 0.0);
                    break;
                }
            }
            if ($tarifBk == 0.0) {
                $tarifBk = (float) ($b['tarifBk'] ?? ($b['tarif_bk'] ?? 0.0));
            }
            $linkedDocs = [];
            foreach (($b['barangDokumen'] ?? []) as $bd) {
                if (is_array($bd) && isset($bd['seriDokumen'])) {
                    $linkedDocs[] = (int) $bd['seriDokumen'];
                } elseif (is_numeric($bd)) {
                    $linkedDocs[] = (int) $bd;
                }
            }

            return [
                'seri' => (int) ($b['seriBarang'] ?? ($idx + 1)),
                'hs_code' => (string) ($b['posTarif'] ?? ($b['hs_code'] ?? ($b['kodeHs'] ?? ''))),
                'uraian' => (string) ($b['uraian'] ?? ($b['uraianBarang'] ?? '')),
                'merk' => (string) ($b['merk'] ?? '-'),
                'tipe' => (string) ($b['tipe'] ?? '-'),
                'ukuran' => (string) ($b['ukuran'] ?? '-'),
                'jumlah' => (float) ($b['jumlahSatuan'] ?? ($b['jumlah'] ?? 1)),
                'satuan' => (string) ($b['kodeSatuanBarang'] ?? ($b['satuan'] ?? 'KGM')),
                'satuan_cipl' => (string) ($b['satuanCipl'] ?? ($b['satuan_cipl'] ?? '')),
                'jumlah_kemasan' => (float) ($b['jumlahKemasan'] ?? ($b['jumlah_kemasan'] ?? 1)),
                'kemasan' => (string) ($b['kodeJenisKemasan'] ?? ($b['jenisKemasan'] ?? 'PK')),
                'netto' => (float) ($b['netto'] ?? 0),
                'fob' => (float) ($b['fob'] ?? ($b['cif'] ?? 0)),
                'tarif_bk' => $tarifBk,
                'nilai_dana_sawit' => (float) ($b['nilaiDanaSawit'] ?? ($b['nilai_dana_sawit'] ?? 0.0)),
                'daerah_asal' => (string) ($b['kodeDaerahAsal'] ?? '3171'),
                'pernyataan_lartas' => (string) ($b['pernyataanLartas'] ?? 'T'),
                'has_lartas' => (($b['pernyataanLartas'] ?? 'T') === 'Y'),
                'barang_dokumen' => $linkedDocs,
            ];
        }, $barangList, array_keys($barangList)));

        // Multi-row kemasan & kontainer aligned dengan DocumentBC30Service
        $kemasanRows = array_values(array_map(function ($row, $idx) {
            return [
                'seri' => (int) ($row['seriKemasan'] ?? ($idx + 1)),
                'jumlah' => (int) ($row['jumlahKemasan'] ?? 1),
                'jenis' => (string) ($row['kodeJenisKemasan'] ?? 'PK'),
                'merk' => (string) ($row['merkKemasan'] ?? '-'),
            ];
        }, $payload['kemasan'] ?? [], array_keys($payload['kemasan'] ?? [])));

        if (empty($kemasanRows)) {
            $kemasanRows = [[
                'seri' => 1,
                'jumlah' => (int) ($bc30->total_kemasan > 0 ? $bc30->total_kemasan : ($shipment?->total_kemasan ?? 1)),
                'jenis' => (string) ($shipment?->jenis_kemasan ?? 'PK'),
                'merk' => '-',
            ]];
        }

        $rawKontainer = $payload['kontainer'] ?? ($payload['petiKemas'] ?? []);
        $kontainerRows = array_values(array_filter(array_map(function ($row, $idx) {
            $no = (string) ($row['nomorKontainer'] ?? ($row['nomorPetiKemas'] ?? ''));
            return [
                'seri' => (int) ($row['seriKontainer'] ?? ($idx + 1)),
                'nomor' => $no,
                'ukuran' => (string) ($row['kodeUkuranKontainer'] ?? ($row['kodeUkuranPetiKemas'] ?? '40')),
                'jenis' => (string) ($row['kodeJenisKontainer'] ?? '8'),
                'tipe' => (string) ($row['kodeTipeKontainer'] ?? ($row['kodeTipePetiKemas'] ?? '1')),
            ];
        }, $rawKontainer, array_keys($rawKontainer)), fn ($c) => $c['nomor'] !== ''));

        $kursVal = (float) ($bc30->ndbm_kurs > 0 ? $bc30->ndbm_kurs : ($payload['ndpbm'] ?? ($header['ndbm'] ?? 15850)));
        $fobVal = (float) ($bc30->total_nilai > 0 ? $bc30->total_nilai : ($payload['fob'] ?? ($header['fob'] ?? 0)));

        $namaTtd = (string) ($payload['namaTtd'] ?? ($header['namaTtd'] ?? ($bc30->pic_pembuat ?: 'JOHANA MEGAWATI')));
        $tanggalTtd = (string) ($payload['tanggalTtd'] ?? ($header['tanggalTtd'] ?? date('Y-m-d')));
        $kotaTtd = (string) ($payload['kotaTtd'] ?? ($header['kotaTtd'] ?? 'JAKARTA'));
        $jabatanTtd = (string) ($payload['jabatanTtd'] ?? ($header['jabatanTtd'] ?? 'KUASA EKSPORTIR / PPJK'));

        return [
            'header' => [
                'pelabuhan_muat' => (string) ($payload['kodePelMuat'] ?? ($header['kodePelMuat'] ?? ($shipment?->pelabuhan_muat ?? 'IDTPP'))),
                'pelabuhan_ekspor' => (string) ($payload['kodePelEkspor'] ?? ($header['kodePelEkspor'] ?? ($shipment?->pelabuhan_muat ?? 'IDTPP'))),
                'pelabuhan_bongkar' => (string) ($payload['kodePelTujuan'] ?? ($payload['kodePelBongkar'] ?? ($header['kodePelBongkar'] ?? ($shipment?->pelabuhan_bongkar ?? '')))),
                'kode_kantor' => (string) ($bc30->kode_kantor ?? ($payload['kodeKantor'] ?? '040300')),
                'kode_jenis_ekspor' => (string) ($payload['kodeJenisEkspor'] ?? '1'),
                'kode_kategori_ekspor' => (string) ($payload['kodeKategoriEkspor'] ?? '1'),
                'kode_cara_dagang' => (string) ($payload['kodeCaraDagang'] ?? '1'),
                'kode_cara_bayar' => (string) ($payload['kodeCaraBayar'] ?? '1'),
                'flag_curah' => (string) ($payload['flagCurah'] ?? '2'),
                'flag_migas' => (string) ($payload['flagMigas'] ?? '2'),
                'flag_barkir' => (string) ($payload['flagBarkir'] ?? 'T'),
            ],
            'entitas' => [
                'eksportir_jenis_identitas' => (string) ($eEksp['kodeJenisIdentitas'] ?? '6'),
                'eksportir_npwp' => (string) ($eEksp['nomorIdentitas'] ?? ($bc30->npwp_perusahaan_lokal ?? config('ceisa.company.npwp'))),
                'eksportir_nama' => (string) ($eEksp['namaEntitas'] ?? ($bc30->nama_perusahaan_lokal ?? config('ceisa.company.name'))),
                'eksportir_status' => (string) ($eEksp['kodeStatus'] ?? 'LAINNYA'),
                'eksportir_nib' => (string) ($eEksp['nibEntitas'] ?? ($shipment?->client?->nib ?? config('ceisa.company.nib'))),
                'eksportir_alamat' => (string) ($eEksp['alamatEntitas'] ?? ($shipment?->client?->address ?? config('ceisa.company.address'))),

                'pemilik_npwp' => (string) ($ePemilik['nomorIdentitas'] ?? ($eEksp['nomorIdentitas'] ?? '')),
                'pemilik_nama' => (string) ($ePemilik['namaEntitas'] ?? ($eEksp['namaEntitas'] ?? '')),
                'pemilik_alamat' => (string) ($ePemilik['alamatEntitas'] ?? ($eEksp['alamatEntitas'] ?? '')),

                'buyer_nama' => (string) ($eBuyer['namaEntitas'] ?? ($bc30->nama_mitra_luar_negeri ?? '')),
                'buyer_negara' => (string) ($eBuyer['kodeNegara'] ?? ($payload['kodeNegaraTujuan'] ?? ($bc30->negara_mitra_luar_negeri ?? ''))),
                'buyer_alamat' => (string) ($eBuyer['alamatEntitas'] ?? ''),

                'ppjk_npwp' => (string) ($ePpjk['nomorIdentitas'] ?? ''),
                'ppjk_nama' => (string) ($ePpjk['namaEntitas'] ?? ''),
                'ppjk_alamat' => (string) ($ePpjk['alamatEntitas'] ?? ''),
            ],
            'dokumen' => $dokumenList,
            'pengangkut' => [
                'cara_angkut' => (string) ($angkut['kodeCaraAngkut'] ?? ($payload['kodeJenisPengangkutan'] ?? '1')),
                'nama_sarana_pengangkut' => (string) ($angkut['namaPengangkut'] ?? ($angkut['namaSaranaPengangkut'] ?? ($shipment?->nama_kapal ?? ''))),
                'voyage_no' => (string) ($angkut['nomorPengangkut'] ?? ($angkut['nomorVoyageFlight'] ?? ($shipment?->voyage_no ?? ''))),
                'bendera_sarana_pengangkut' => (string) ($angkut['kodeBendera'] ?? ''),
                'tanggal_ekspor' => (string) ($payload['tanggalEkspor'] ?? ($angkut['tanggalKeberangkatan'] ?? ($shipment?->etd_date?->format('Y-m-d') ?? date('Y-m-d')))),
                'kode_tps' => (string) ($payload['kodeTps'] ?? ($bc30->kode_tps ?? 'TPS1')),
                'lokasi_siap_periksa' => (string) ($kesiapan['lokasiSiapPeriksa'] ?? ($bc30->lokasi_siap_periksa ?? '')),
            ],
            'kemasan' => [
                'rows' => $kemasanRows,
                'kontainer_rows' => $kontainerRows,
                'nomor_kontainer' => $kontainerRows[0]['nomor'] ?? ($shipment?->nomor_kontainer ?? ''),
                'kode_ukuran_kontainer' => $kontainerRows[0]['ukuran'] ?? '40',
                'kode_tipe_kontainer' => $kontainerRows[0]['jenis'] ?? '8',
                'total_kontainer' => count($kontainerRows),
                'jumlah_kemasan' => (int) collect($kemasanRows)->sum('jumlah'),
                'kode_kemasan' => $kemasanRows[0]['jenis'] ?? 'PK',
                'bruto' => (float) ($bc30->total_bruto > 0 ? $bc30->total_bruto : ($shipment?->total_bruto ?? 0)),
                'netto' => (float) ($bc30->total_netto > 0 ? $bc30->total_netto : ($shipment?->total_netto ?? 0)),
            ],
            'kesiapan' => [
                'kode_jenis_gudang' => (string) ($kesiapan['kodeJenisGudang'] ?? '2'),
                'pic_pembuat' => (string) ($kesiapan['namaPic'] ?? ($bc30->pic_pembuat ?? '')),
                'telepon_pembuat' => (string) ($kesiapan['nomorTelpPic'] ?? ($bc30->telepon_pembuat ?? '')),
                'lokasi_siap_periksa' => (string) ($kesiapan['lokasiSiapPeriksa'] ?? ($bc30->lokasi_siap_periksa ?? '')),
                'alamat_kesiapan' => (string) ($kesiapan['alamat'] ?? ($eEksp['alamatEntitas'] ?? '')),
                'tanggal_periksa' => (string) ($kesiapan['tanggalPkb'] ?? ($bc30->tanggal_periksa?->format('Y-m-d') ?? date('Y-m-d'))),
            ],
            'transaksi' => [
                'kode_valuta' => (string) ($bc30->kode_valuta ?? ($header['kodeValuta'] ?? 'USD')),
                'ndbm_kurs' => $kursVal,
                'kode_incoterm' => (string) ($payload['kodeIncoterm'] ?? ($header['kodeIncoterm'] ?? 'FOB')),
                'fob' => $fobVal,
                'freight' => (float) ($payload['freight'] ?? ($header['freight'] ?? 0)),
                'asuransi' => (float) ($payload['asuransi'] ?? ($header['asuransi'] ?? 0)),
                'nilai_maklon' => (float) ($payload['nilaiMaklon'] ?? ($header['nilaiMaklon'] ?? 0)),
                'bank_kode' => (string) ($bankDevisa['kodeBank'] ?? ($bc30->bank_kode ?? 'BMRI')),
                'bank_nama' => (string) ($bankDevisa['namaBank'] ?? ($bc30->bank_nama ?? 'PT BANK MANDIRI (PERSERO) TBK')),
            ],
            'barang' => $formattedBarang,
            'pernyataan' => [
                'nama_ttd' => $namaTtd,
                'tanggal_ttd' => $tanggalTtd,
                'kota_ttd' => $kotaTtd,
                'jabatan_ttd' => $jabatanTtd,
            ],
        ];
    }

    protected function mergeWizardPayloadToBuildInput(array $w, CeisaDocument $bc30): array
    {
        $h = $w['header'] ?? [];
        $e = $w['entitas'] ?? [];
        $p = $w['pengangkut'] ?? [];
        $t = $w['transaksi'] ?? [];
        $k = $w['kemasan'] ?? [];
        $pkb = $w['kesiapan'] ?? [];
        $pernyataan = $w['pernyataan'] ?? [];

        $kemasanRows = !empty($k['rows']) && is_array($k['rows'])
            ? array_values(array_map(function ($row, $idx) {
                return [
                    'seriKemasan' => (int) ($row['seri'] ?? ($idx + 1)),
                    'jumlahKemasan' => (int) ($row['jumlah'] ?? 1),
                    'kodeJenisKemasan' => (string) ($row['jenis'] ?? 'PK'),
                    'merkKemasan' => (string) ($row['merk'] ?? '-'),
                ];
            }, $k['rows'], array_keys($k['rows'])))
            : null;

        $kontainerRows = isset($k['kontainer_rows']) && is_array($k['kontainer_rows'])
            ? array_values(array_filter(array_map(function ($row, $idx) {
                $no = strtoupper(trim((string) ($row['nomor'] ?? '')));
                return [
                    'seriKontainer' => $idx + 1,
                    'nomorKontainer' => $no,
                    'kodeUkuranKontainer' => (string) ($row['ukuran'] ?? '40'),
                    'kodeJenisKontainer' => (string) ($row['jenis'] ?? '8'),
                    'kodeTipeKontainer' => (string) ($row['tipe'] ?? '1'),
                ];
            }, $k['kontainer_rows'], array_keys($k['kontainer_rows'])), fn ($c) => $c['nomorKontainer'] !== ''))
            : null;

        return [
            'kode_kantor' => (string) ($h['kode_kantor'] ?? $bc30->kode_kantor),
            'kode_jenis_ekspor' => (string) ($h['kode_jenis_ekspor'] ?? '1'),
            'kode_kategori_ekspor' => (string) ($h['kode_kategori_ekspor'] ?? '1'),
            'kode_cara_dagang' => (string) ($h['kode_cara_dagang'] ?? '1'),
            'kode_cara_bayar' => (string) ($h['kode_cara_bayar'] ?? '1'),
            'flag_curah' => (string) ($h['flag_curah'] ?? '2'),
            'flag_migas' => (string) ($h['flag_migas'] ?? '2'),
            'flag_barkir' => (string) ($h['flag_barkir'] ?? 'T'),
            'ndbm_kurs' => (float) ($t['ndbm_kurs'] ?? 15850.0),
            'kode_valuta' => (string) ($t['kode_valuta'] ?? 'USD'),
            'kode_incoterm' => (string) ($t['kode_incoterm'] ?? 'FOB'),
            'fob' => (float) ($t['fob'] ?? 0.0),
            'freight' => (float) ($t['freight'] ?? 0.0),
            'asuransi' => (float) ($t['asuransi'] ?? 0.0),
            'nilai_maklon' => (float) ($t['nilai_maklon'] ?? 0.0),
            'bruto' => (float) ($k['bruto'] ?? 0.0),
            'netto' => (float) ($k['netto'] ?? 0.0),
            'kemasan' => $kemasanRows,
            'kontainer' => $kontainerRows,
            'jumlah_kemasan' => $kemasanRows ? (int) collect($kemasanRows)->sum('jumlahKemasan') : (int) ($k['jumlah_kemasan'] ?? 1),
            'kode_kemasan' => $kemasanRows[0]['kodeJenisKemasan'] ?? (string) ($k['kode_kemasan'] ?? 'PK'),
            'nomor_kontainer' => $kontainerRows !== null ? ($kontainerRows[0]['nomorKontainer'] ?? '') : (string) ($k['nomor_kontainer'] ?? ''),
            'ukuran_kontainer' => $kontainerRows[0]['kodeUkuranKontainer'] ?? (string) ($k['kode_ukuran_kontainer'] ?? '40'),
            'tipe_kontainer' => $kontainerRows[0]['kodeJenisKontainer'] ?? (string) ($k['kode_tipe_kontainer'] ?? '8'),
            'jumlah_kontainer' => $kontainerRows !== null ? count($kontainerRows) : (int) ($k['total_kontainer'] ?? 0),

            'buyer_nama' => (string) ($e['buyer_nama'] ?? $bc30->nama_mitra_luar_negeri),
            'buyer_negara' => (string) ($e['buyer_negara'] ?? $bc30->negara_mitra_luar_negeri),
            'buyer_alamat' => (string) ($e['buyer_alamat'] ?? ''),
            'eksportir_jenis_identitas' => (string) ($e['eksportir_jenis_identitas'] ?? '6'),
            'eksportir_status' => (string) ($e['eksportir_status'] ?? 'LAINNYA'),
            'eksportir_nama' => (string) ($e['eksportir_nama'] ?? config('ceisa.company.name')),
            'eksportir_npwp' => (string) ($e['eksportir_npwp'] ?? config('ceisa.company.npwp')),
            'eksportir_nib' => (string) ($e['eksportir_nib'] ?? config('ceisa.company.nib')),
            'eksportir_alamat' => (string) ($e['eksportir_alamat'] ?? config('ceisa.company.address')),
            'pemilik_npwp' => (string) ($e['pemilik_npwp'] ?? ''),
            'pemilik_nama' => (string) ($e['pemilik_nama'] ?? ''),
            'pemilik_alamat' => (string) ($e['pemilik_alamat'] ?? ''),
            'ppjk_npwp' => (string) ($e['ppjk_npwp'] ?? ''),
            'ppjk_nama' => (string) ($e['ppjk_nama'] ?? ''),
            'ppjk_alamat' => (string) ($e['ppjk_alamat'] ?? ''),

            'nama_sarana_pengangkut' => (string) ($p['nama_sarana_pengangkut'] ?? ''),
            'nomor_voyage' => (string) ($p['voyage_no'] ?? ''),
            'cara_angkut' => (string) ($p['cara_angkut'] ?? '1'),
            'bendera_kapal' => (string) ($p['bendera_sarana_pengangkut'] ?? ''),
            'tanggal_ekspor' => (string) ($p['tanggal_ekspor'] ?? date('Y-m-d')),
            'kode_tps' => (string) ($p['kode_tps'] ?? 'TPS1'),
            'pelabuhan_muat' => (string) ($h['pelabuhan_muat'] ?? 'IDTPP'),
            'pelabuhan_ekspor' => (string) ($h['pelabuhan_ekspor'] ?? ($h['pelabuhan_muat'] ?? 'IDTPP')),
            'pelabuhan_bongkar' => (string) ($h['pelabuhan_bongkar'] ?? ''),

            'kode_jenis_gudang' => (string) ($pkb['kode_jenis_gudang'] ?? '2'),
            'pic_pembuat' => trim((string) ($pkb['pic_pembuat'] ?? '')) ?: (string) ($pernyataan['nama_ttd'] ?? ''),
            'telepon_pembuat' => (string) ($pkb['telepon_pembuat'] ?? ''),
            'lokasi_siap_periksa' => trim((string) ($pkb['lokasi_siap_periksa'] ?? '')) ?: (string) ($p['lokasi_siap_periksa'] ?? ''),
            'alamat_kesiapan' => (string) ($pkb['alamat_kesiapan'] ?? ''),
            'tanggal_periksa' => (string) ($pkb['tanggal_periksa'] ?? date('Y-m-d')),

            'bank_kode' => (string) ($t['bank_kode'] ?? 'BMRI'),
            'bank_nama' => (string) ($t['bank_nama'] ?? 'PT BANK MANDIRI (PERSERO) TBK'),

            'nama_ttd' => (string) ($pernyataan['nama_ttd'] ?? ''),
            'tanggal_ttd' => (string) ($pernyataan['tanggal_ttd'] ?? date('Y-m-d')),
            'kota_ttd' => (string) ($pernyataan['kota_ttd'] ?? ''),
            'jabatan_ttd' => (string) ($pernyataan['jabatan_ttd'] ?? ''),

            'dokumen' => array_values(array_map(function ($d, $idx) {
                return [
                    'seriDokumen' => $idx + 1,
                    'kodeDokumen' => (string) ($d['kodeDokumen'] ?? '380'),
                    'nomorDokumen' => (string) ($d['nomorDokumen'] ?? ''),
                    'tanggalDokumen' => (string) ($d['tanggalDokumen'] ?? date('Y-m-d')),
                    'shipmentDocumentId' => $d['shipmentDocumentId'] ?? null,
                ];
            }, $w['dokumen'] ?? [], array_keys($w['dokumen'] ?? []))),

            'barang' => array_values(array_map(function ($b, $idx) {
                return [
                    'seriBarang' => $idx + 1,
                    'posTarif' => preg_replace('/[^0-9]/', '', (string) ($b['hs_code'] ?? '')),
                    'uraian' => (string) ($b['uraian'] ?? ''),
                    'merk' => (string) ($b['merk'] ?? '-'),
                    'tipe' => (string) ($b['tipe'] ?? '-'),
                    'ukuran' => (string) ($b['ukuran'] ?? '-'),
                    'jumlahSatuan' => (float) ($b['jumlah'] ?? 1),
                    'kodeSatuanBarang' => (string) ($b['satuan'] ?? 'KGM'),
                    'satuanCipl' => !empty($b['satuan_cipl']) ? strtoupper(trim((string) $b['satuan_cipl'])) : null,
                    'jumlahKemasan' => (float) ($b['jumlah_kemasan'] ?? 1),
                    'kodeJenisKemasan' => (string) ($b['kemasan'] ?? 'PK'),
                    'netto' => (float) ($b['netto'] ?? 0),
                    'fob' => (float) ($b['fob'] ?? 0),
                    'tarifBk' => (float) ($b['tarif_bk'] ?? 0.0),
                    'nilaiDanaSawit' => (float) ($b['nilai_dana_sawit'] ?? 0.0),
                    'kodeDaerahAsal' => (string) ($b['daerah_asal'] ?? '3171'),
                    'pernyataanLartas' => (string) ($b['pernyataan_lartas'] ?? (!empty($b['has_lartas']) ? 'Y' : 'T')),
                    'barangDokumen' => array_values(array_map(fn ($sd) => ['seriDokumen' => (int) $sd], $b['barang_dokumen'] ?? [])),
                ];
            }, $w['barang'] ?? [], array_keys($w['barang'] ?? []))),
        ];
    }
}
