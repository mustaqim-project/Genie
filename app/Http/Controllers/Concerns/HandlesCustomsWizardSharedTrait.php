<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CeisaDocument;
use App\Models\Shipment;
use App\Services\Tracking\LiveRadarTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

trait HandlesCustomsWizardSharedTrait
{
    /**
     * Hitung KPI Lartas secara hemat memori (chunked + cached 30 detik, auto-invalidated saat CeisaDocument saved/deleted).
     *
     * @return array{lartasDocsCount:int, lartasProductsCount:int, nonLartasDocsCount:int}
     */
    protected function getCachedLartasKpiStats(string $jenisDokumen): array
    {
        return Cache::remember("ceisa_lartas_kpi_{$jenisDokumen}", 30, function () use ($jenisDokumen) {
            $lartasDocsCount = 0;
            $lartasProductsCount = 0;
            $nonLartasDocsCount = 0;

            CeisaDocument::where('jenis_dokumen', $jenisDokumen)
                ->select(['id', 'raw_payload'])
                ->chunkById(200, function ($chunk) use (&$lartasDocsCount, &$lartasProductsCount, &$nonLartasDocsCount) {
                    CeisaDocument::preloadLartasCache($chunk);
                    foreach ($chunk as $statDoc) {
                        $info = $statDoc->lartas_info;
                        if ($info['has_lartas']) {
                            $lartasDocsCount++;
                            $lartasProductsCount += $info['lartas_count'];
                        } else {
                            $nonLartasDocsCount++;
                        }
                    }
                });

            return [
                'lartasDocsCount' => $lartasDocsCount,
                'lartasProductsCount' => $lartasProductsCount,
                'nonLartasDocsCount' => $nonLartasDocsCount,
            ];
        });
    }

    /**
     * Paginasi index BC 2.0 / BC 3.0 dengan filter Lartas hemat memori (chunkById + 10-row hydration).
     */
    protected function paginateCeisaDocumentsWithLartasFilter(
        \Illuminate\Database\Eloquent\Builder $query,
        Request $request,
        int $perPage = 10
    ): \Illuminate\Pagination\LengthAwarePaginator {
        $filterLartas = $request->lartas;
        if ($filterLartas === 'yes' || $filterLartas === '1' || $filterLartas === 'no' || $filterLartas === '0') {
            $wantLartas = ($filterLartas === 'yes' || $filterLartas === '1');
            $matchedPairs = [];

            (clone $query)
                ->select(['id', 'raw_payload', 'created_at'])
                ->chunkById(200, function ($chunk) use ($wantLartas, &$matchedPairs) {
                    CeisaDocument::preloadLartasCache($chunk);
                    foreach ($chunk as $doc) {
                        $isLartas = (bool) ($doc->lartas_info['has_lartas'] ?? false);
                        if ($wantLartas ? $isLartas : !$isLartas) {
                            $matchedPairs[] = [
                                'id' => $doc->id,
                                'ts' => $doc->created_at ? $doc->created_at->getTimestamp() : 0,
                            ];
                        }
                    }
                });

            usort($matchedPairs, static fn (array $a, array $b) => $b['ts'] <=> $a['ts']);
            $total = count($matchedPairs);
            $page = \Illuminate\Pagination\Paginator::resolveCurrentPage() ?: 1;
            $pageIds = array_column(array_slice($matchedPairs, ($page - 1) * $perPage, $perPage), 'id');

            $items = collect();
            if (!empty($pageIds)) {
                $hydrated = CeisaDocument::with(['shipment', 'shipment.client'])
                    ->whereIn('id', $pageIds)
                    ->get()
                    ->keyBy('id');
                $items = collect($pageIds)->map(fn ($id) => $hydrated->get($id))->filter()->values();
                CeisaDocument::preloadLartasCache($items);
            }

            return new \Illuminate\Pagination\LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $page,
                ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(), 'query' => $request->query()]
            );
        }

        $documents = $query->with([
            'shipment',
            'shipment.client',
        ])
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
        CeisaDocument::preloadLartasCache($documents->getCollection());

        return $documents;
    }

    /**
     * Validasi kunci fiskal (Billing/SPPB/NPE) dan izin RBAC (`document.edit_after_ceisa` untuk non-DRAFT)
     * sebelum mutasi data/lampiran/resync dokumen BC 2.0 & BC 3.0.
     */
    protected function guardCustomsDocumentMutation(
        CeisaDocument $doc,
        Request $request,
        bool $forceJson = false,
        ?string $showRouteName = null
    ): ?\Symfony\Component\HttpFoundation\Response {
        $wantsJson = $forceJson || $request->wantsJson() || $request->ajax();

        if (!$doc->canEditData()) {
            $docLabel = ((string) $doc->jenis_dokumen === '30') ? 'BC 3.0' : 'BC 2.0';
            $msg = "Dokumen {$docLabel} (Nomor Aju: {$doc->nomor_aju}) telah berstatus Billing / Respon Resmi dan terkunci permanen untuk menjaga integritas data pabean.";
            if ($wantsJson) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            if ($showRouteName) {
                return redirect()->route($showRouteName, $doc->id)->with('error', $msg);
            }
            abort(403, $msg);
        }

        $isDraft = (strtoupper((string) $doc->status) === 'DRAFT');
        $user = auth()->user();

        if (!$isDraft && !$doc->isFromCeisaPull()) {
            $hasPostSubmitPerm = $user && ($user->isSuperAdmin() || $user->hasPermission('document.edit_after_ceisa'));
            if (!$hasPostSubmitPerm) {
                $msg = 'Dokumen telah diajukan ke CEISA 4.0. Anda memerlukan hak akses izin "document.edit_after_ceisa" untuk mengubah data atau lampiran dokumen pasca-submit.';
                if ($wantsJson) {
                    return response()->json(['success' => false, 'message' => $msg], 403);
                }
                abort(403, $msg);
            }
        }

        return null;
    }

    protected function classifyFileForCustoms(string $originalName, string $sampleText = '', bool $isExport = false): array
    {
        if ($isExport) {
            return $this->classifyExportFileForCustoms($originalName, $sampleText);
        }

        return $this->classifyImportFileForCustoms($originalName, $sampleText);
    }

    protected function classifyImportFileForCustoms(string $originalName, string $sampleText = ''): array
    {
        return $this->classifyViaCentralClassifier($originalName, $sampleText, false);
    }

    protected function classifyExportFileForCustoms(string $originalName, string $sampleText = ''): array
    {
        return $this->classifyViaCentralClassifier($originalName, $sampleText, true);
    }

    protected function classifyViaCentralClassifier(string $originalName, string $sampleText = '', bool $isExport = false): array
    {
        $classified = app(\App\Services\Ceisa\CustomsDocumentClassifierService::class)
            ->classify($originalName, $sampleText, $isExport);

        if (in_array($classified['kode_dokumen'] ?? '', ['860', '861', '863', '864', '865'], true)) {
            $cooMeta = app(\App\Services\Shipment\DocumentExtractionService::class)
                ->extractCooMetadata($sampleText, [$originalName]);
            if (!empty($cooMeta['coo_number'])) {
                $classified['nomor_dokumen'] = $cooMeta['coo_number'];
            }
            if (!empty($cooMeta['coo_date'])) {
                $classified['tanggal_dokumen'] = $cooMeta['coo_date'];
            }
        }

        return $classified;
    }

    /**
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
     * Deteksi bendera kapal, posisi realtime, & ETA pengangkut via Open API gratis
     * (Open Waters AIS untuk laut, adsb.lol + OpenSky ADS-B untuk udara).
     */
    public function detectCarrier(Request $request, LiveRadarTrackingService $radarService): JsonResponse
    {
        $validated = $request->validate([
            'cara_angkut' => 'nullable|string|max:5',
            'nama_sarana_pengangkut' => 'nullable|string|max:255',
            'nomor_voyage' => 'nullable|string|max:100',
            'pelabuhan_muat' => 'nullable|string|max:50',
            'pelabuhan_bongkar' => 'nullable|string|max:50',
            'shipment_id' => 'nullable|uuid',
        ]);

        try {
            $result = $radarService->detectCarrierDetails($validated);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Carrier detection error: ' . $e->getMessage(), [
                'exception' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mendeteksi posisi & ETA pengangkut secara live. Silakan coba beberapa saat lagi.',
            ], 500);
        }
        if (!($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Nama sarana pengangkut atau nomor voyage wajib diisi.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['explanation'] ?? 'Deteksi sarana pengangkut selesai.',
            'data' => $result,
            'flag' => $result['flag'] ?? null,
            'flag_name' => $result['flag_name'] ?? null,
            'eta_date_ymd' => $result['eta_date_ymd'] ?? null,
            'actual_arrival_date_ymd' => $result['actual_arrival_date_ymd'] ?? null,
            'arrival_date_ymd' => $result['arrival_date_ymd'] ?? ($result['eta_date_ymd'] ?? null),
            'eta_date' => $result['eta_date'] ?? null,
            'eta_display' => $result['eta_display'] ?? null,
            'ref_updates' => $result['ref_updates'] ?? [],
        ]);
    }

    /**
     * Inisialisasi & pencatatan KPI Step 2 / Revisi Step 4 dari wizard BC 2.0 / BC 3.0.
     */
    protected function recordWizardDraftKpi(\App\Models\CeisaDocument $doc, Request $request, bool $isUpdate = false): void
    {
        $shipment = $doc->shipment ?? Shipment::where('ceisa_document_id', $doc->id)->first();
        if (!$shipment) {
            return;
        }

        try {
            $kpi = app(\App\Services\Shipment\WorkflowStepKpiService::class);
            $actorId = $request->user()?->id ? (string) $request->user()->id : null;
            $kpi->ensureInitialized($shipment);
            $docLabel = (string) $doc->jenis_dokumen === '30' ? 'PEB BC 3.0' : 'PIB BC 2.0';

            if ($isUpdate && $shipment->doc_review_sent_at !== null && !$shipment->isDocReviewApproved()) {
                $kpi->incrementRevision(
                    $shipment,
                    \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                    'DRAFTER_04_CLIENT_APPROVAL',
                    "Revisi draft {$docLabel} ({$doc->nomor_aju}) disimpan.",
                    $actorId
                );

                return;
            }

            $step2 = \App\Models\ShipmentStepLog::where('shipment_id', $shipment->id)
                ->where('track', \App\Models\ShipmentStepLog::TRACK_DRAFTER)
                ->where('step_code', 'DRAFTER_02_INPUT_GENERATE_PIB')
                ->first();

            if ($step2 && $step2->status !== \App\Models\ShipmentStepLog::STATUS_COMPLETED) {
                $kpi->completeStep(
                    $shipment,
                    \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                    'DRAFTER_02_INPUT_GENERATE_PIB',
                    $actorId,
                    "Draft {$docLabel} ({$doc->nomor_aju}) tersimpan."
                );
            } elseif ($isUpdate) {
                $kpi->incrementRevision(
                    $shipment,
                    \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                    'DRAFTER_02_INPUT_GENERATE_PIB',
                    "Pembaruan draft {$docLabel} ({$doc->nomor_aju}).",
                    $actorId,
                    false
                );
            }
        } catch (\Throwable) {
        }
    }

    /**
     * Eksekusi bersama Verifikasi Hasil Submit CEISA (Step 6) untuk BC 2.0 & BC 3.0.
     */
    protected function handleVerifyCeisaSubmission(Request $request, \App\Models\CeisaDocument $doc)
    {
        $actorId = $request->user()?->id ? (string) $request->user()->id : null;
        $res = $this->documentService->verifyPreCheckSubmission($doc, $actorId, $request->input('notes'));

        return back()->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    /**
     * Eksekusi bersama Submit Final (Step 7, isFinal=true) untuk BC 2.0 & BC 3.0.
     */
    protected function handleFinalCeisaSubmit(Request $request, \App\Models\CeisaDocument $doc)
    {
        $docLabel = (string) $doc->jenis_dokumen === '30' ? 'PEB' : 'PIB';
        if (!$doc->canSubmitCeisa() && strtoupper((string) $doc->status) !== 'SUBMITTED') {
            return back()->with('error', "Dokumen tidak dapat dilakukan Submit Final {$docLabel} karena sudah berstatus {$doc->status}.");
        }

        try {
            $result = $this->documentService->submit($doc, true, false);
            if (!($result['success'] ?? false)) {
                return back()->with('error', $result['message'] ?? "Submit Final {$docLabel} ke CEISA diblokir/gagal.");
            }

            $shipment = $doc->shipment ?? Shipment::where('ceisa_document_id', $doc->id)->first();
            if ($shipment) {
                $shipment->update(['ceisa_submitted_stage' => 'FINAL_SUBMITTED']);
                \App\Models\ShipmentEvent::create([
                    'shipment_id' => $shipment->id,
                    'process_code' => $docLabel . '_FINAL_SUBMITTED',
                    'from_status' => $shipment->status_tahap,
                    'to_status' => $shipment->status_tahap ?? 'CEISA_SUBMITTED',
                    'actor_id' => $request->user()?->id,
                    'note' => "Submit Final {$docLabel} ({$doc->nomor_aju}, isFinal=true) berhasil dikirim ke CEISA 4.0.",
                    'created_at' => now(),
                ]);
                try {
                    app(\App\Services\Shipment\WorkflowStepKpiService::class)->completeStep(
                        $shipment,
                        \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                        'DRAFTER_07_SUBMIT_PIB_FINAL',
                        $request->user()?->id ? (string) $request->user()->id : null,
                        "Submit {$docLabel} Final ({$doc->nomor_aju}) selesai."
                    );
                } catch (\Throwable) {
                }
            }

            return back()->with('success', "Submit {$docLabel} Final ({$doc->nomor_aju}) berhasil dikirim ke CEISA 4.0!");
        } catch (\Throwable $e) {
            return back()->with('error', "Gagal Submit {$docLabel} Final: " . $e->getMessage());
        }
    }

    /**
     * Tarik data paralel dari CEISA 4.0 berdasarkan Nomor Aju dan sinkronkan ke dokumen BC 2.0 / BC 3.0 + Shipment GENIE.
     */
    protected function handlePullFromCeisa(Request $request, \App\Models\CeisaDocument $doc)
    {
        $validated = $request->validate([
            'nomor_aju' => 'nullable|string|min:10|max:35',
            'ceisa_file' => 'nullable|file|mimes:xlsx,xls,json,pdf,txt|max:20480',
        ]);

        $actorId = $request->user()?->id ? (string) $request->user()->id : null;
        if ($request->hasFile('ceisa_file')) {
            $res = app(\App\Services\Ceisa\CeisaExportImportService::class)->importFromUploadedFile(
                $request->file('ceisa_file'),
                !empty($validated['nomor_aju']) ? trim((string) $validated['nomor_aju']) : $doc->nomor_aju,
                true,
                (string) ($doc->jenis_dokumen ?: '20'),
                $doc->shipment?->client_id ? (string) $doc->shipment->client_id : null,
                $actorId,
                $doc
            );
        } else {
            $res = app(\App\Services\Ceisa\CeisaDocumentSyncService::class)->pullIntoDocument(
                $doc,
                $validated['nomor_aju'] ?? null,
                $actorId
            );
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json($res, ($res['success'] ?? false) ? 200 : 422);
        }

        return back()->with(($res['success'] ?? false) ? 'success' : 'error', $res['message']);
    }

    /**
     * Tarik data dari CEISA berdasarkan Nomor Aju (atau + file ekspor Portal CEISA opsional)
     * dan buat langsung dokumen BC 2.0 / BC 3.0 & Shipment ke GENIE.
     */
    protected function handlePullByNomorAju(Request $request, string $expectedJenisDokumen)
    {
        $validated = $request->validate([
            'nomor_aju' => 'nullable|required_without:ceisa_file|string|min:10|max:35',
            'client_id' => 'nullable|uuid|exists:clients,id',
            'after_action' => 'nullable|in:show,edit,index',
            'ceisa_file' => 'nullable|file|mimes:xlsx,xls,json,pdf,txt|max:20480',
        ]);

        $actorId = $request->user()?->id ? (string) $request->user()->id : null;
        $routePrefix = $expectedJenisDokumen === '30' ? 'bc30' : 'bc20';

        if ($request->hasFile('ceisa_file')) {
            $overrideAju = trim((string) ($validated['nomor_aju'] ?? ''));
            $cleanAju = preg_replace('/[^0-9A-Za-z]/', '', $overrideAju);
            $prefixDoc = strlen((string) $cleanAju) >= 6 ? substr((string) $cleanAju, 4, 2) : '';
            if ($expectedJenisDokumen === '20' && $prefixDoc === '30') {
                return back()->withInput()->with('error', "Nomor Aju {$overrideAju} teridentifikasi sebagai PEB (BC 3.0), bukan BC 2.0.");
            }
            if ($expectedJenisDokumen === '30' && $prefixDoc === '20') {
                return back()->withInput()->with('error', "Nomor Aju {$overrideAju} teridentifikasi sebagai PIB (BC 2.0), bukan BC 3.0.");
            }

            $res = app(\App\Services\Ceisa\CeisaExportImportService::class)->importFromUploadedFile(
                $request->file('ceisa_file'),
                $overrideAju !== '' ? $overrideAju : null,
                true,
                $expectedJenisDokumen,
                $validated['client_id'] ?? null,
                $actorId
            );
        } else {
            $res = app(\App\Services\Ceisa\CeisaDocumentSyncService::class)->pullOrCreateByNomorAju(
                (string) $validated['nomor_aju'],
                $expectedJenisDokumen,
                $validated['client_id'] ?? null,
                $actorId
            );
        }

        $afterAction = $validated['after_action'] ?? 'show';
        $doc = $res['document'] ?? null;

        $redirectUrl = route($routePrefix . '.index');
        if ($doc && $afterAction === 'edit') {
            $redirectUrl = route($routePrefix . '.edit', $doc->id);
        } elseif ($doc && $afterAction === 'show') {
            $redirectUrl = route($routePrefix . '.show', $doc->id);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(array_merge($res, [
                'redirect_url' => $redirectUrl,
            ]), ($res['success'] ?? false) ? 200 : 422);
        }

        if (!($res['success'] ?? false)) {
            return back()->withInput()->with('error', $res['message']);
        }

        return redirect($redirectUrl)->with('success', $res['message']);
    }

    /**
     * Unduh PDF lampiran respon resmi CEISA (/download-respon?path=...) yang tercatat pada dataRespon dokumen.
     */
    protected function handleDownloadCeisaResponPdf(Request $request, \App\Models\CeisaDocument $doc)
    {
        $index = (int) $request->query('index', -1);
        $lastResponse = is_array($doc->last_response) ? $doc->last_response : [];
        $dataRespon = is_array($lastResponse['dataRespon'] ?? null) ? $lastResponse['dataRespon'] : [];

        if ($index < 0 || !isset($dataRespon[$index]) || !is_array($dataRespon[$index])) {
            abort(404, 'Item respon CEISA tidak ditemukan.');
        }

        $pdfPath = trim((string) ($dataRespon[$index]['pdf'] ?? ''));
        if ($pdfPath === '') {
            abort(404, 'Lampiran PDF tidak tersedia pada item respon CEISA ini.');
        }

        $dlEndpoint = config('ceisa.endpoints.download_respon', '/download-respon');
        $clientService = app(\App\Services\Ceisa\CeisaClientService::class);
        $res = $clientService->downloadBinary(
            $dlEndpoint,
            ['path' => $pdfPath],
            $doc->nomor_aju
        );

        if (empty($res['success']) || empty($res['content'])) {
            $altPath = str_starts_with($pdfPath, '/') ? ltrim($pdfPath, '/') : ('/' . $pdfPath);
            if ($altPath !== '' && $altPath !== $pdfPath) {
                $altRes = $clientService->downloadBinary(
                    $dlEndpoint,
                    ['path' => $altPath],
                    $doc->nomor_aju
                );
                if (!empty($altRes['success']) && !empty($altRes['content'])) {
                    $res = $altRes;
                }
            }
        }

        if (empty($res['success']) || empty($res['content'])) {
            $kodeResp = strtoupper(trim((string) ($dataRespon[$index]['kodeRespon'] ?? '')));
            $ketResp = strtoupper(trim((string) ($dataRespon[$index]['keterangan'] ?? '')));
            $pesanRaw = $dataRespon[$index]['pesan'] ?? '';
            $pesanText = is_array($pesanRaw)
                ? implode(' | ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $pesanRaw))
                : trim((string) $pesanRaw);
            $baseMsg = $res['message'] ?? 'Gagal mengunduh file PDF respon dari gateway CEISA 4.0.';
            if ($pesanText !== '') {
                $baseMsg .= ' Gateway CEISA tidak menyediakan lampiran PDF untuk respon ' . trim("{$kodeResp} {$ketResp}") . ' ini. Pesan CEISA: ' . \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $pesanText) ?? $pesanText, 220);
            }

            return back()->with('error', $baseMsg);
        }

        $kodeResp = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($dataRespon[$index]['kodeRespon'] ?? 'RESPON'));
        $filename = \App\Services\Security\CsvSanitizer::sanitizeFilename(
            "CEISA_{$kodeResp}_{$doc->nomor_aju}.pdf",
            'CEISA_RESPON.pdf'
        );

        return response($res['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Kumpulkan peta persyaratan dokumen Lartas dari `CeisaHsCodeService` untuk seluruh HS Code pada barang wizard.
     *
     * @param  array<int, array<string, mixed>>  $barangList
     * @return array<string, array<string, mixed>>
     */
    protected function buildLartasRequirementsMap(array $barangList): array
    {
        $codes = [];
        foreach ($barangList as $row) {
            if (!is_array($row)) {
                continue;
            }
            $clean = preg_replace('/[^0-9]/', '', (string) ($row['posTarif'] ?? ($row['hs_code'] ?? ($row['kode_hs'] ?? ''))));
            if (strlen($clean) >= 6) {
                $codes[$clean] = true;
            }
        }

        if (empty($codes)) {
            return [];
        }

        $hsService = app(\App\Services\Ceisa\CeisaHsCodeService::class);
        $map = [];
        foreach (array_keys($codes) as $cleanHs) {
            $tariff = $hsService->getTariffAndLartas($cleanHs, false);
            $map[$cleanHs] = [
                'code' => $tariff['code'] ?? $cleanHs,
                'has_lartas' => (bool) ($tariff['has_lartas'] ?? false),
                'lartas' => (string) ($tariff['lartas'] ?? ''),
                'required_documents' => array_values((array) ($tariff['required_documents'] ?? [])),
            ];
        }

        return $map;
    }

    /**
     * Simpan atau perbarui Nomor Billing MPN G3 secara manual / fallback
     * apabila portal CEISA Web sudah menerbitkan Billing namun API `/status` belum memunculkannya.
     */
    protected function handleUpdateBilling(Request $request, CeisaDocument $doc)
    {
        $validated = $request->validate([
            'kode_billing' => ['required', 'string', 'min:6', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/'],
            'total_billing' => 'nullable|numeric|min:0',
            'status_billing' => 'nullable|in:UNPAID,PAID',
            'tgl_jatuh_tempo_billing' => 'nullable|date',
        ]);

        $old = [
            'kode_billing' => $doc->kode_billing,
            'total_billing' => $doc->total_billing,
            'status_billing' => $doc->status_billing,
            'status' => $doc->status,
        ];

        $kodeBilling = trim((string) $validated['kode_billing']);
        $newStatusBilling = strtoupper((string) ($validated['status_billing'] ?? ($doc->status_billing ?: 'UNPAID')));
        $currentStatus = strtoupper((string) ($doc->status ?: 'DRAFT'));

        $updates = [
            'kode_billing' => $kodeBilling,
            'status_billing' => $newStatusBilling,
        ];

        if ($request->filled('total_billing')) {
            $updates['total_billing'] = (float) $validated['total_billing'];
        }
        if ($request->filled('tgl_jatuh_tempo_billing')) {
            $updates['tgl_jatuh_tempo_billing'] = $validated['tgl_jatuh_tempo_billing'];
        }
        if (in_array($currentStatus, ['DRAFT', 'SUBMITTED', 'PROSES', 'SIAP_KIRIM', ''], true)) {
            $updates['status'] = $newStatusBilling === 'PAID' ? 'PAID' : 'BILLING';
        }
        if (empty($doc->submitted_at)) {
            $updates['submitted_at'] = now();
        }
        if (empty($doc->status_description) || str_starts_with((string) $doc->status_description, 'Menunggu')) {
            $updates['status_description'] = "Billing MPN G3 ({$kodeBilling})";
        }

        $doc->update($updates);
        $freshDoc = $doc->fresh();

        $shipment = $freshDoc->shipment
            ?? Shipment::withoutGlobalScopes()->where('ceisa_document_id', $freshDoc->id)->first();
        if ($shipment) {
            $isExport = ((string) $freshDoc->jenis_dokumen === '30') || (bool) $shipment->is_export;
            $targetStage = \App\Services\Ceisa\CeisaDocumentSyncService::resolveShipmentStage(
                (string) $freshDoc->status,
                $freshDoc->jalur,
                $freshDoc->kode_billing,
                $shipment->status_tahap,
                $isExport
            );
            $shipUpdates = ['status_tahap' => $targetStage];
            if ($newStatusBilling === 'PAID' && empty($shipment->billing_paid_at)) {
                $shipUpdates['billing_paid_at'] = now();
            }
            $shipment->update($shipUpdates);
        }

        \App\Models\AuditLog::record(
            'UPDATE_CEISA_BILLING',
            CeisaDocument::class,
            $freshDoc->id,
            $old,
            [
                'kode_billing' => $freshDoc->kode_billing,
                'total_billing' => $freshDoc->total_billing,
                'status_billing' => $freshDoc->status_billing,
                'status' => $freshDoc->status,
            ],
            $request->user()?->id ? (string) $request->user()->id : null
        );

        $msg = "Kode Billing MPN G3 ({$kodeBilling}) berhasil disimpan untuk Nomor Aju {$freshDoc->nomor_aju}.";
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'kode_billing' => $freshDoc->kode_billing,
                'total_billing' => (float) ($freshDoc->total_billing ?? 0),
                'status' => $freshDoc->status,
                'status_billing' => $freshDoc->status_billing,
            ]);
        }

        return back()->with('success', $msg);
    }

}
