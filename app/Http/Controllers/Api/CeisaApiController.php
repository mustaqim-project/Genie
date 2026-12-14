<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CeisaDocument;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CeisaApiController extends Controller
{
    protected CeisaDocumentService $documentService;
    protected \App\Services\Ceisa\CeisaKursService $kursService;
    protected \App\Services\Ceisa\CeisaHsCodeService $hsCodeService;

    public function __construct(
        CeisaDocumentService $documentService,
        \App\Services\Ceisa\CeisaKursService $kursService,
        \App\Services\Ceisa\CeisaHsCodeService $hsCodeService
    ) {
        $this->documentService = $documentService;
        $this->kursService = $kursService;
        $this->hsCodeService = $hsCodeService;
    }

    /**
     * Endpoint H2H: Submit Dokumen Impor BC 2.0 (PIB)
     */
    public function submitBC20(Request $request): JsonResponse
    {
        if ((bool) config('ceisa.api.read_only', true)) {
            return response()->json([
                'success' => false,
                'message' => 'Mode Tarik Data Saja (Read-Only) aktif: upload BC 2.0 ke CEISA diblokir.',
            ], 403);
        }

        $validated = $request->validate([
            'kode_kantor' => 'nullable|string|max:10',
            'ndbm_kurs' => 'nullable|numeric|gt:0',
            'kode_valuta' => 'nullable|string|max:5',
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
            'barang' => 'required|array|min:1',
        ]);

        $nomorAju = DocumentBC20Service::generateNomorAju($validated['kode_kantor'] ?? null);
        $validated['nomor_aju'] = $nomorAju;
        $payload = DocumentBC20Service::buildPayload($validated);

        $compliance = DocumentBC20Service::validateCompliance($payload);
        if (!($compliance['valid'] ?? true)) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi kepatuhan lokal BC 2.0 gagal sebelum dikirim ke CEISA.',
                'compliance' => $compliance,
            ], 422);
        }

        $doc = CeisaDocument::create([
            'nomor_aju' => $nomorAju,
            'jenis_dokumen' => '20',
            'kode_kantor' => $payload['header']['kodeKantor'],
            'nama_kantor' => (\App\Models\CeisaReference::options('kantor_pabean')[$payload['header']['kodeKantor']] ?? null)
                ?? config('ceisa.kantor_pabean.' . $payload['header']['kodeKantor'], 'Kantor Bea Cukai'),
            'status' => 'DRAFT',
            'status_description' => 'Disiapkan via REST API H2H',
            'kode_valuta' => $payload['header']['kodeValuta'],
            'ndbm_kurs' => $payload['header']['ndbm'],
            'total_nilai' => $payload['header']['cif'],
            'total_nilai_idr' => $payload['header']['cifRupiah'],
            'total_bruto' => $validated['bruto'],
            'total_netto' => $validated['netto'],
            'total_kemasan' => collect($payload['kemasan'] ?? [])->sum('jumlahKemasan') ?: ($request->jumlah_kemasan ?? 100),
            'total_kontainer' => count($payload['kontainer'] ?? []),
            'total_barang' => count($validated['barang']),
            'total_billing' => (float) ($payload['header']['totalPungutan'] ?? 0),
            'nama_perusahaan_lokal' => config('ceisa.company.name'),
            'npwp_perusahaan_lokal' => config('ceisa.company.npwp'),
            'nama_mitra_luar_negeri' => $validated['supplier_nama'],
            'negara_mitra_luar_negeri' => $validated['supplier_negara'],
            'raw_payload' => $payload,
        ]);

        $submitResult = $this->documentService->submit($doc);
        $isSuccess = (bool) ($submitResult['success'] ?? false);
        $httpStatus = $isSuccess ? 200 : ((int) ($submitResult['status_code'] ?? 422) >= 400 ? (int) $submitResult['status_code'] : 422);

        return response()->json([
            'success' => $isSuccess,
            'message' => $submitResult['message'] ?? ($isSuccess ? 'Dokumen BC 2.0 berhasil dikirim ke CEISA 4.0.' : 'Pengiriman BC 2.0 gagal.'),
            'nomor_aju' => $nomorAju,
            'document_id' => $doc->id,
            'status' => $doc->fresh()->status,
            'compliance' => $compliance,
            'ceisa_response' => $submitResult['data'] ?? [],
        ], $httpStatus);
    }

    /**
     * Endpoint H2H: Submit Dokumen Ekspor BC 3.0 (PEB)
     */
    public function submitBC30(Request $request): JsonResponse
    {
        if ((bool) config('ceisa.api.read_only', true)) {
            return response()->json([
                'success' => false,
                'message' => 'Mode Tarik Data Saja (Read-Only) aktif: upload BC 3.0 ke CEISA diblokir.',
            ], 403);
        }

        $validated = $request->validate([
            'kode_kantor' => 'nullable|string|max:10',
            'ndbm_kurs' => 'required|numeric|gt:0',
            'kode_valuta' => 'nullable|string|max:5',
            'fob' => 'required|numeric|min:0.01',
            'freight' => 'nullable|numeric|min:0',
            'asuransi' => 'nullable|numeric|min:0',
            'bruto' => 'required|numeric|min:0.01',
            'netto' => 'required|numeric|min:0.01|lte:bruto',
            'buyer_nama' => 'required|string|max:255',
            'buyer_negara' => 'required|string|max:5',
            'invoice_no' => 'required|string|max:100',
            'invoice_date' => 'required|date',
            'nama_sarana_pengangkut' => 'required|string|max:255',
            'pelabuhan_muat' => 'required|string|max:10',
            'pelabuhan_bongkar' => 'required|string|max:10',
            'bank_kode' => 'nullable|string|max:20',
            'bank_nama' => 'nullable|string|max:255',
            'nomor_kontainer' => 'nullable|string|max:30',
            'barang' => 'required|array|min:1',
        ]);

        $extra = $request->validate([
            'freight' => 'nullable|numeric|min:0',
            'asuransi' => 'nullable|numeric|min:0',
            'buyer_alamat' => 'nullable|string|max:500',
            'nomor_voyage' => 'nullable|string|max:50',
            'ukuran_kontainer' => 'nullable|string|max:10',
            'pic_pembuat' => 'nullable|string|max:120',
            'telepon_pembuat' => 'nullable|string|max:50',
            'lokasi_siap_periksa' => 'nullable|string|max:255',
            'tanggal_periksa' => 'nullable|date',
            'kode_cara_bayar' => 'nullable|string|max:10',
            'kode_incoterm' => 'nullable|string|max:10',
            'kode_jenis_ekspor' => 'nullable|string|max:10',
        ]);

        $nomorAju = DocumentBC30Service::generateNomorAju($validated['kode_kantor'] ?? null);
        $buildInput = array_merge($extra, $validated, ['nomor_aju' => $nomorAju]);
        $payload = DocumentBC30Service::buildPayload($buildInput);

        $compliance = DocumentBC30Service::validateCompliance($payload);
        if (!($compliance['valid'] ?? true)) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi kepatuhan lokal BC 3.0 gagal sebelum dikirim ke CEISA.',
                'compliance' => $compliance,
            ], 422);
        }

        $doc = CeisaDocument::create([
            'nomor_aju' => $nomorAju,
            'jenis_dokumen' => '30',
            'kode_kantor' => $payload['header']['kodeKantor'],
            'nama_kantor' => (\App\Models\CeisaReference::options('kantor_pabean')[$payload['header']['kodeKantor']] ?? null)
                ?? config('ceisa.kantor_pabean.' . $payload['header']['kodeKantor'], 'Kantor Bea Cukai'),
            'status' => 'DRAFT',
            'status_description' => 'Disiapkan via REST API H2H',
            'kode_valuta' => $payload['header']['kodeValuta'],
            'ndbm_kurs' => $payload['header']['ndbm'],
            'total_nilai' => $payload['header']['fob'],
            'total_nilai_idr' => $payload['header']['fobRupiah'],
            'total_bruto' => $validated['bruto'],
            'total_netto' => $validated['netto'],
            'total_kemasan' => collect($payload['kemasan'] ?? [])->sum('jumlahKemasan') ?: ($request->jumlah_kemasan ?? 1),
            'total_kontainer' => count($payload['kontainer'] ?? []),
            'total_barang' => count($validated['barang']),
            'total_billing' => (float) ($payload['header']['totalPungutanIdr'] ?? 0),
            'nama_perusahaan_lokal' => config('ceisa.company.name'),
            'npwp_perusahaan_lokal' => config('ceisa.company.npwp'),
            'nama_mitra_luar_negeri' => $validated['buyer_nama'],
            'negara_mitra_luar_negeri' => strtoupper(substr($validated['buyer_negara'], 0, 2)),
            'pic_pembuat' => $payload['kesiapanBarang'][0]['namaPic'] ?? null,
            'telepon_pembuat' => $payload['kesiapanBarang'][0]['nomorTelpPic'] ?? null,
            'lokasi_siap_periksa' => $payload['kesiapanBarang'][0]['lokasiSiapPeriksa'] ?? null,
            'tanggal_periksa' => $payload['kesiapanBarang'][0]['tanggalPkb'] ?? null,
            'bank_kode' => $payload['bankDevisa'][0]['kodeBank'] ?? null,
            'bank_nama' => $payload['bankDevisa'][0]['namaBank'] ?? null,
            'is_schema_valid' => true,
            'schema_validation_message' => 'Validasi kepatuhan lokal BC 3.0 lolos (Skor ' . ($compliance['score'] ?? 100) . '%).',
            'raw_payload' => $payload,
        ]);

        $submitResult = $this->documentService->submit($doc);
        $isSuccess = (bool) ($submitResult['success'] ?? false);
        $rawStatus = (int) ($submitResult['status_code'] ?? 0);
        $httpStatus = $isSuccess ? 200 : ($rawStatus >= 400 ? $rawStatus : ($rawStatus === 0 ? 504 : 502));

        return response()->json([
            'success' => $isSuccess,
            'message' => $submitResult['message'] ?? ($isSuccess ? 'Dokumen BC 3.0 berhasil dikirim ke CEISA 4.0.' : 'Pengiriman BC 3.0 gagal.'),
            'nomor_aju' => $nomorAju,
            'document_id' => $doc->id,
            'status' => $doc->fresh()->status,
            'compliance' => $compliance,
            'ceisa_response' => $submitResult['data'] ?? [],
        ], $httpStatus);
    }

    /**
     * Endpoint H2H: Cek Status & Respon Dokumen by Nomor Aju
     */
    public function getStatus(string $nomorAju): JsonResponse
    {
        $doc = CeisaDocument::where('nomor_aju', $nomorAju)->first();

        if (!$doc) {
            return response()->json(['success' => false, 'message' => 'Dokumen tidak ditemukan'], 404);
        }

        $this->documentService->checkStatus($doc);
        $this->documentService->fetchResponse($doc);

        return response()->json([
            'success' => true,
            'data' => $doc->fresh(),
        ]);
    }

    /**
     * Endpoint: Dapatkan Kurs NDPBM Kepabeanan Aktif
     */
    public function getKurs(string $valuta, Request $request): JsonResponse
    {
        $date = $request->query('tanggal');
        $forceRefresh = $request->boolean('refresh');
        $kurs = $this->kursService->getActiveKurs($valuta, $date, $forceRefresh);

        return response()->json($kurs);
    }

    /**
     * Endpoint: Sinkronisasi Seluruh Kurs Utama dari CEISA 4.0
     */
    public function syncKurs(): JsonResponse
    {
        $rates = $this->kursService->syncMajorRates();

        return response()->json([
            'success' => true,
            'message' => 'Sinkronisasi kurs pabean berhasil dilakukan.',
            'data' => $rates,
        ]);
    }

    /**
     * Endpoint: Dapatkan Pos Tarif HS Code, Komponen Bea/Pajak & Regulasi Lartas
     */
    public function getTarifHs(string $hsCode): JsonResponse
    {
        $result = $this->hsCodeService->getTariffAndLartas($hsCode);

        return response()->json($result);
    }

    /**
     * Endpoint API: Rekomendasi Cerdas HS Code BTKI 2022 (Single / Batch Item)
     */
    public function recommendHs(Request $request): JsonResponse
    {
        $direction = $request->input('direction', 'IMPORT');
        $limit = (int) $request->input('limit', 5);

        // Jika request batch items
        if ($request->has('items') && is_array($request->input('items'))) {
            $items = $request->input('items');
            $recommendations = $this->hsCodeService->recommendForMultipleItems($items, $direction);

            return response()->json([
                'success' => true,
                'mode' => 'batch',
                'count' => count($recommendations),
                'data' => $recommendations,
            ]);
        }

        // Single query
        $query = $request->input('keyword') ?? $request->input('query') ?? $request->input('description') ?? $request->input('uraian') ?? $request->input('text') ?? $request->input('q') ?? '';
        if (empty(trim($query))) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter kata kunci/uraian barang tidak boleh kosong.',
                'candidates' => [],
            ], 422);
        }

        $candidates = $this->hsCodeService->recommendHsCandidates($query, $direction, $limit);

        return response()->json([
            'success' => true,
            'mode' => 'single',
            'query' => $query,
            'count' => count($candidates),
            'top_recommendation' => $candidates[0] ?? null,
            'candidates' => $candidates,
        ]);
    }

    /**
     * Endpoint Autocomplete / Live Search Database BTKI 2022
     */
    public function searchHs(Request $request): JsonResponse
    {
        $q = trim((string) ($request->input('q') ?? $request->input('keyword') ?? ''));
        $browse = $request->boolean('browse', false);
        if ($q === '' && !$browse) {
            return response()->json(['success' => true, 'count' => 0, 'data' => []]);
        }
        if (strlen($q) < 2 && !$browse) {
            return response()->json(['success' => true, 'count' => 0, 'data' => []]);
        }

        $cleanQ = str_replace(['.', ' ', '-'], '', $q);

        try {
            $query = \App\Models\HsCode::query();

            if ($q !== '') {
                $words = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $query->where(function ($sub) use ($q, $cleanQ, $words) {
                    $sub->where('code', 'like', "%{$q}%");
                    if ($cleanQ !== '') {
                        $sub->orWhereRaw("REPLACE(REPLACE(REPLACE(code, '.', ''), ' ', ''), '-', '') LIKE ?", ["%{$cleanQ}%"]);
                    }
                    $sub->orWhere('description', 'like', "%{$q}%");
                    if (count($words) > 1 && preg_match('/[a-z]/i', $q)) {
                        $sub->orWhere(function ($wordQuery) use ($words) {
                            foreach ($words as $w) {
                                if (strlen($w) >= 2) {
                                    $wordQuery->where('description', 'like', "%{$w}%");
                                }
                            }
                        });
                    }
                });
            }

            $rows = $query->orderBy('code')->limit(25)->get();

            if ($rows->isEmpty() && strlen($cleanQ) >= 6 && ctype_digit($cleanQ)) {
                $rows = \App\Models\HsCode::query()
                    ->whereRaw("REPLACE(REPLACE(REPLACE(code, '.', ''), ' ', ''), '-', '') LIKE ?", [substr($cleanQ, 0, 6) . '%'])
                    ->orderBy('code')
                    ->limit(25)
                    ->get();
            }

            if ($rows->isEmpty() && $browse) {
                $rows = \App\Models\HsCode::query()->orderBy('code')->limit(25)->get();
            }

            $results = $rows->map(function ($item) {
                return [
                    'code' => $item->code,
                    'clean_code' => str_replace(['.', ' ', '-'], '', $item->code),
                    'description' => $item->description,
                    'duty_bm' => (float) ($item->duty_bm ?? 0),
                    'duty_ppn' => (float) ($item->duty_ppn ?? 11),
                    'duty_pph' => (float) ($item->duty_pph ?? 2.5),
                    'duty_bk' => (float) ($item->duty_bk ?? 0),
                    'satuan' => $item->satuan ?? 'PCE',
                    'has_lartas' => (bool) $item->has_lartas,
                    'lartas_desc' => $item->lartas_desc ?? ($item->has_lartas ? 'LARTAS' : 'NON LARTAS'),
                ];
            });

            return response()->json([
                'success' => true,
                'count' => count($results),
                'data' => $results,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mencari pos tarif: ' . $e->getMessage(),
                'data' => [],
            ], 500);
        }
    }

    /**
     * Endpoint: Sinkronisasi Master Pos Tarif BTKI 2022 dari Bea Cukai ke Database
     */
    public function syncHsCodes(\App\Services\Ceisa\CeisaBtkiTariffSyncService $syncService): JsonResponse
    {
        $result = $syncService->syncFromBtkiRegistry(true);

        return response()->json([
            'success' => $result['success'] ?? false,
            'message' => 'Sinkronisasi master data HS Code BTKI 2022 selesai.',
            'data' => $result,
        ]);
    }

    /**
     * Endpoint Webhook / Callback Resmi dari CEISA 4.0 DJBC
     * Bea Cukai mengirimkan callback HTTP POST secara real-time saat status pabean,
     * penjaluran (Jalur Merah/Kuning/Hijau), kode billing MPN G3, SPPB, atau NPE terbit.
     */
    public function handleWebhook(Request $request): JsonResponse
    {
        $startTime = microtime(true);
        $payload = $request->all();

        // Verifikasi wajib webhook secret / token (fail-closed)
        $configuredSecret = (string) config('ceisa.api.webhook_secret', '');
        $allowQueryToken = (bool) config('ceisa.api.webhook_allow_query_token', true);
        $providedSecret = (string) (
            $request->header('X-CEISA-Webhook-Secret')
            ?: $request->header('X-Webhook-Token')
            ?: $request->bearerToken()
            ?: ($allowQueryToken ? (string) $request->query('token', '') : '')
        );
        $sanitizedHeaders = $this->sanitizeHeaders($request->headers->all());

        if ($configuredSecret === '' || !hash_equals($configuredSecret, $providedSecret)) {
            \App\Models\CeisaApiLog::create([
                'nomor_aju' => $request->input('nomorAju') ?? $request->input('nomor_aju'),
                'endpoint' => '/api/v1/ceisa/webhook',
                'method' => 'POST',
                'status_code' => 401,
                'request_header' => $sanitizedHeaders,
                'request_body' => $payload,
                'response_body' => [
                    'status' => 'error',
                    'message' => $configuredSecret === ''
                        ? 'Webhook secret CEISA belum dikonfigurasi (fail-closed).'
                        : 'Token callback webhook CEISA tidak valid.',
                ],
                'duration_ms' => (int) ((microtime(true) - $startTime) * 1000),
                'is_success' => false,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized: Token callback webhook CEISA tidak sah atau belum dikonfigurasi.',
            ], 401);
        }

        $nomorAju = $request->input('nomorAju') 
            ?? $request->input('nomor_aju') 
            ?? $request->input('dataStatus.0.nomorAju')
            ?? $request->input('dataRespon.0.nomorAju');

        $duration = (int) ((microtime(true) - $startTime) * 1000);

        if (!$nomorAju) {
            \App\Models\CeisaApiLog::create([
                'nomor_aju' => null,
                'endpoint' => '/api/v1/ceisa/webhook',
                'method' => 'POST',
                'status_code' => 400,
                'request_header' => $sanitizedHeaders,
                'request_body' => $payload,
                'response_body' => ['status' => 'error', 'message' => 'Nomor Aju tidak ditemukan dalam payload webhook.'],
                'duration_ms' => $duration,
                'is_success' => false,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Parameter nomorAju wajib ada dalam payload.',
            ], 400);
        }

        // Cari dokumen pabean dengan format standar atau format tanda hubung
        $cleanAju = str_replace('-', '', $nomorAju);
        $doc = CeisaDocument::where('nomor_aju', $nomorAju)
            ->orWhereRaw("REPLACE(nomor_aju, '-', '') = ?", [$cleanAju])
            ->first();

        $updates = [
            'last_response' => $payload,
        ];

        // 1. Tangani Data Status & Penjaluran
        if (!empty($payload['dataStatus']) && is_array($payload['dataStatus'])) {
            $statusItem = end($payload['dataStatus']);
            if (!empty($statusItem['nomorDaftar'])) {
                $updates['nomor_daftar'] = $statusItem['nomorDaftar'];
            }
            if (!empty($statusItem['tanggalDaftar'])) {
                $updates['tanggal_daftar'] = $statusItem['tanggalDaftar'];
            }
            if (!empty($statusItem['keterangan'])) {
                $updates['status_description'] = $statusItem['keterangan'];
            }
        }

        if (!empty($payload['nomorDaftar'])) {
            $updates['nomor_daftar'] = $payload['nomorDaftar'];
        }
        if (!empty($payload['tanggalDaftar'])) {
            $updates['tanggal_daftar'] = $payload['tanggalDaftar'];
        }
        if (!empty($payload['jalur'])) {
            $updates['jalur'] = strtoupper($payload['jalur']);
        }
        if (!empty($payload['status'])) {
            $candidateStatus = strtoupper(trim((string) $payload['status']));
            $allowedStatuses = ['DRAFT', 'READY', 'SUBMITTED', 'TERKIRIM', 'PROSES', 'BILLING', 'BILLING_ISSUED', 'BILLING_PAID', 'SPPB', 'NPE', 'SPJM', 'NOTUL', 'REJECT', 'REJECTED', 'CANCELLED'];
            if (in_array($candidateStatus, $allowedStatuses, true)) {
                $updates['status'] = $candidateStatus;
            }
        }
        if (!empty($payload['keterangan'])) {
            $updates['status_description'] = $payload['keterangan'];
        }

        // 2. Tangani Respon Resmi (SPPB / NPE / Reject)
        if (!empty($payload['dataRespon']) && is_array($payload['dataRespon'])) {
            $responItem = end($payload['dataRespon']);
            $kodeRespon = strtoupper($responItem['kodeRespon'] ?? '');

            if ($kodeRespon === 'SPPB') {
                $updates['nomor_sppb_npe'] = $responItem['nomorRespon'] ?? null;
                $updates['tanggal_sppb_npe'] = $responItem['tanggalRespon'] ?? now();
                $updates['status'] = 'SPPB';
            } elseif ($kodeRespon === 'NPE') {
                $updates['nomor_sppb_npe'] = $responItem['nomorRespon'] ?? null;
                $updates['tanggal_sppb_npe'] = $responItem['tanggalRespon'] ?? now();
                $updates['status'] = 'NPE';
            } elseif (str_contains($kodeRespon, 'REJECT') || str_contains($kodeRespon, 'TOLAK')) {
                $updates['status'] = 'REJECT';
            }

            if (!empty($responItem['keterangan'])) {
                $updates['status_description'] = $responItem['keterangan'];
            }
        }

        // 3. Tangani Kode Billing MPN G3
        if (!empty($payload['billing'])) {
            $updates['kode_billing'] = $payload['billing']['kodeBilling'] ?? null;
            $updates['total_billing'] = $payload['billing']['totalNominal'] ?? null;
            $updates['tgl_jatuh_tempo_billing'] = $payload['billing']['tglKadaluarsa'] ?? null;
            $updates['status_billing'] = 'UNPAID';
        }

        // 4. Fallback root SPPB / NPE
        if (!empty($payload['sppb'])) {
            $updates['nomor_sppb_npe'] = $payload['sppb']['nomorSppb'] ?? null;
            $updates['tanggal_sppb_npe'] = $payload['sppb']['tanggalSppb'] ?? null;
            $updates['status'] = 'SPPB';
        }
        if (!empty($payload['npe'])) {
            $updates['nomor_sppb_npe'] = $payload['npe']['nomorNpe'] ?? null;
            $updates['tanggal_sppb_npe'] = $payload['npe']['tanggalNpe'] ?? null;
            $updates['status'] = 'NPE';
        }

        if ($doc) {
            $doc->update($updates);
            $doc->refresh();

            // Update status shipment sesuai tahapan di Genie jika terhubung
            if ($doc->shipment) {
                $shipUpdates = [
                    'status_tahap' => \App\Services\Ceisa\CeisaDocumentSyncService::resolveShipmentStage(
                        $doc->status,
                        $doc->jalur,
                        $doc->kode_billing,
                        $doc->shipment->status_tahap,
                        (string) $doc->jenis_dokumen === '30' || (bool) $doc->shipment->is_export
                    ),
                ];
                if (!empty($doc->jalur)) {
                    $shipUpdates['customs_channel'] = strtoupper($doc->jalur);
                }
                if (in_array(strtoupper((string) $doc->status), ['SPPB', 'NPE'], true)) {
                    $shipUpdates['sppb_received'] = true;
                } elseif (str_contains(strtoupper((string) $doc->status), 'SPJM')) {
                    $shipUpdates['spjm_received'] = true;
                }
                $doc->shipment->update($shipUpdates);
            }
        }

        $duration = (int) ((microtime(true) - $startTime) * 1000);

        \App\Models\CeisaApiLog::create([
            'nomor_aju' => $nomorAju,
            'endpoint' => '/api/v1/ceisa/webhook',
            'method' => 'POST',
            'status_code' => 200,
            'request_header' => $sanitizedHeaders,
            'request_body' => $payload,
            'response_body' => [
                'status' => 'success',
                'message' => 'Webhook berhasil diproses',
                'document_found' => (bool) $doc,
                'nomor_aju' => $nomorAju,
            ],
            'duration_ms' => $duration,
            'is_success' => true,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Callback webhook CEISA 4.0 berhasil diterima dan diproses.',
            'nomor_aju' => $nomorAju,
            'document_updated' => (bool) $doc,
        ], 200);
    }

    /**
     * Redaksi header sensitif (token/secret/API key/cookie) sebelum disimpan ke ceisa_api_logs.
     */
    protected function sanitizeHeaders(array $headers): array
    {
        $sensitive = [
            'authorization',
            'x-ceisa-webhook-secret',
            'x-webhook-token',
            'beacukai-api-key',
            'x-api-key',
            'x-ceisa-api-key',
            'cookie',
        ];

        $sanitized = [];
        foreach ($headers as $key => $val) {
            if (in_array(strtolower((string) $key), $sensitive, true)) {
                $sanitized[$key] = ['[REDACTED]'];
            } else {
                $sanitized[$key] = $val;
            }
        }

        return $sanitized;
    }
}
