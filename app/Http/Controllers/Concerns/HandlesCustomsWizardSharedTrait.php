<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Shipment;
use App\Services\Tracking\LiveRadarTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

trait HandlesCustomsWizardSharedTrait
{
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
        ]);

        $actorId = $request->user()?->id ? (string) $request->user()->id : null;
        $res = app(\App\Services\Ceisa\CeisaDocumentSyncService::class)->pullIntoDocument(
            $doc,
            $validated['nomor_aju'] ?? null,
            $actorId
        );

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json($res, ($res['success'] ?? false) ? 200 : 422);
        }

        return back()->with(($res['success'] ?? false) ? 'success' : 'error', $res['message']);
    }

}
