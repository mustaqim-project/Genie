<?php

namespace App\Services\Ceisa;

use App\Models\CeisaDocument;
use App\Models\CeisaDocumentVersion;
use App\Services\Security\DocumentUploadGuard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CeisaDocumentService
{
    protected CeisaClientService $client;

    public function __construct(CeisaClientService $client)
    {
        $this->client = $client;
    }

    /**
     * Validasi Pre-Check Skema JSON Dokumen Pabean ke Gateway DJBC (/document/check)
     */
    public function checkSchema(CeisaDocument $document): array
    {
        if ((bool) config('ceisa.api.read_only', true)) {
            return [
                'status_code' => 403,
                'success' => false,
                'message' => 'Mode Tarik Data Saja (Read-Only) aktif: validasi/upload skema ke CEISA diblokir.',
                'data' => ['message' => 'Mode Tarik Data Saja (Read-Only) aktif.'],
            ];
        }

        if (empty($document->raw_payload)) {
            $shipment = $document->shipment ?? \App\Models\Shipment::where('ceisa_document_id', $document->id)->first();
            if ($shipment) {
                app(\App\Services\Ceisa\CeisaHsCodeService::class)->generatePibOrPebFromPackingList($shipment);
                $document->refresh();
            }
        }

        $payload = $document->raw_payload;
        if (empty($payload)) {
            throw new \Exception('Payload dokumen belum disiapkan untuk validasi skema.');
        }

        $compliance = $this->runLocalCompliance($document, $payload);
        if ($compliance !== null && !($compliance['valid'] ?? true)) {
            $firstErrors = collect($compliance['errors'])->take(3)->pluck('message')->implode(' | ');
            return [
                'status_code' => 422,
                'success' => false,
                'message' => 'Pre-Check Lokal Gagal: ' . $firstErrors,
                'compliance' => $compliance,
                'data' => [
                    'status' => 'error',
                    'message' => 'Pre-Check Lokal Gagal: ' . $firstErrors,
                    'compliance' => $compliance,
                ],
            ];
        }

        $jenisDokumen = (string) ($document->jenis_dokumen ?? '20');
        $serializedPayload = CeisaPayloadSerializer::serialize($payload, $jenisDokumen);
        $officialSchema = CeisaPayloadSerializer::validateOfficialSchema($serializedPayload, $jenisDokumen);
        if (!($officialSchema['valid'] ?? true)) {
            $firstSchemaErrs = collect($officialSchema['errors'] ?? [])->take(3)->pluck('message')->implode(' | ');
            return [
                'status_code' => 422,
                'success' => false,
                'message' => 'Validasi JSON Schema Resmi CEISA gagal: ' . $firstSchemaErrs,
                'compliance' => $compliance,
                'official_schema' => $officialSchema,
                'data' => [
                    'status' => 'error',
                    'message' => 'Validasi JSON Schema Resmi CEISA gagal: ' . $firstSchemaErrs,
                    'official_schema' => $officialSchema,
                ],
            ];
        }

        $endpoint = config('ceisa.endpoints.check_schema', '/document/check');
        $result = $this->client->send('POST', $endpoint, $serializedPayload, $document->nomor_aju);
        if ($compliance !== null) {
            $result['compliance'] = $compliance;
        }
        $result['official_schema'] = $officialSchema;

        return $result;
    }

    /**
     * Kirim dokumen ke CEISA 4.0 DJBC (/document) dengan compliance gate (BC 2.0 & BC 3.0),
     * concurrency lock, strict payload serialization, anti-duplikat & versioning snapshot.
     */
    public function submit(CeisaDocument $document, bool $isFinal = false, bool $isRevision = false): array
    {
        if ((bool) config('ceisa.api.read_only', true)) {
            return [
                'status_code' => 403,
                'success' => false,
                'message' => 'Mode Tarik Data Saja (Read-Only) aktif: pengiriman/upload dokumen ke CEISA diblokir.',
                'data' => ['message' => 'Mode Tarik Data Saja (Read-Only) aktif.'],
            ];
        }

        $lock = Cache::lock('ceisa_submit_' . $document->id, 30);
        if (!$lock->get()) {
            return [
                'status_code' => 409,
                'success' => false,
                'duplicate_blocked' => true,
                'message' => "Pengiriman dokumen {$document->nomor_aju} sedang diproses oleh request lain. Tunggu beberapa detik untuk mencegah transaksi ganda.",
                'data' => [
                    'status' => 'conflict',
                    'message' => "Pengiriman dokumen {$document->nomor_aju} sedang diproses.",
                ],
            ];
        }

        try {
            $document->refresh();

            // Proteksi anti-pengiriman ganda (idempotency guard)
            // Izinkan Submit Final ($isFinal=true) bila dokumen berada pada tahap VERIFIED setelah cek ulang CEISA.
            $linkedShipment = $document->shipment ?? \App\Models\Shipment::where('ceisa_document_id', $document->id)->first();
            $currentStatus = strtoupper((string) $document->status);
            $canFinalSubmitVerified = $isFinal
                && $linkedShipment
                && $linkedShipment->ceisa_submitted_stage === 'VERIFIED'
                && in_array($currentStatus, ['SUBMITTED', 'TERKIRIM', 'PROSES'], true);
            $lockedSubmittedStatuses = ['SUBMITTED', 'TERKIRIM', 'PROSES', 'PAID', 'BILLING', 'SPPB', 'NPE', 'GATE_OUT', 'SELESAI'];
            if (!$isRevision && !$canFinalSubmitVerified && in_array($currentStatus, $lockedSubmittedStatuses, true)) {
                return [
                    'status_code' => 409,
                    'success' => false,
                    'duplicate_blocked' => true,
                    'message' => "Dokumen {$document->nomor_aju} sudah berstatus {$currentStatus} di CEISA 4.0. Gunakan Cek Status / Tarik Respon (atau Buka Kembali ke Draft jika perlu revisi) untuk menghindari pengiriman ganda.",
                    'data' => [
                        'status' => 'conflict',
                        'message' => "Dokumen sudah berstatus {$currentStatus}.",
                    ],
                ];
            }

            if ($linkedShipment && $linkedShipment->requiresDocReviewApprovalBlocking()) {
                return [
                    'status_code' => 422,
                    'success' => false,
                    'message' => 'Pengajuan CEISA diblokir: Draft PIB/PEB harus disetujui (Approve) oleh Customer atau SPV/Manager terlebih dahulu.',
                    'data' => [
                        'status' => 'blocked',
                        'message' => 'Menunggu persetujuan review dokumen (Client/SPV).',
                    ],
                ];
            }

            if ($isFinal && !$isRevision && (!$linkedShipment || $linkedShipment->ceisa_submitted_stage !== 'VERIFIED')) {
                return [
                    'status_code' => 409,
                    'success' => false,
                    'duplicate_blocked' => false,
                    'message' => 'Submit Final ditolak: Dokumen wajib disubmit Pra-Final ke CEISA (Step 5) dan diverifikasi sesuai hasil submit-nya (Step 6) terlebih dahulu.',
                    'data' => [
                        'status' => 'blocked',
                        'message' => 'Wajib melalui Step 5 (Submit CEISA) dan Step 6 (Verifikasi Kesesuaian) terlebih dahulu.',
                    ],
                ];
            }

            if (empty($document->raw_payload)) {
                $shipment = $linkedShipment;
                if ($shipment) {
                    app(\App\Services\Ceisa\CeisaHsCodeService::class)->generatePibOrPebFromPackingList($shipment);
                    $document->refresh();
                }
            }

            $payload = $document->raw_payload;
            if (empty($payload)) {
                throw new \Exception('Payload dokumen belum disiapkan.');
            }

            $jenisDokumen = (string) ($document->jenis_dokumen ?? '20');

            // Pre-submit compliance gate (BC 2.0 & BC 3.0 mencegah payload cacat terkirim ke DJBC)
            $compliance = $this->runLocalCompliance($document, $payload);
            if ($compliance !== null && !($compliance['valid'] ?? true)) {
                $firstErrors = collect($compliance['errors'])->take(3)->pluck('message')->implode(' | ');
                $docLabel = $jenisDokumen === '30' ? 'BC 3.0' : 'BC 2.0';
                return [
                    'status_code' => 422,
                    'success' => false,
                    'message' => "Validasi pra-kirim {$docLabel} gagal: " . $firstErrors,
                    'compliance' => $compliance,
                    'data' => [
                        'status' => 'error',
                        'message' => "Validasi pra-kirim {$docLabel} gagal: " . $firstErrors,
                        'compliance' => $compliance,
                    ],
                ];
            }

            $serializedPayload = CeisaPayloadSerializer::serialize($payload, $jenisDokumen);
            $officialSchema = CeisaPayloadSerializer::validateOfficialSchema($serializedPayload, $jenisDokumen);
            if (!($officialSchema['valid'] ?? true)) {
                $firstSchemaErrs = collect($officialSchema['errors'] ?? [])->take(3)->pluck('message')->implode(' | ');
                $docLabel = $jenisDokumen === '30' ? 'BC 3.0' : 'BC 2.0';
                return [
                    'status_code' => 422,
                    'success' => false,
                    'message' => "Validasi JSON Schema {$docLabel} gagal: " . $firstSchemaErrs,
                    'compliance' => $compliance,
                    'official_schema' => $officialSchema,
                    'data' => [
                        'status' => 'error',
                        'message' => "Validasi JSON Schema {$docLabel} gagal: " . $firstSchemaErrs,
                        'official_schema' => $officialSchema,
                    ],
                ];
            }
            $payloadHash = hash('sha256', json_encode($serializedPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');
            $correlationId = (string) Str::uuid();
            $nextRetryCount = in_array($currentStatus, ['SUBMISSION_PENDING_RETRY', 'REJECT'], true)
                ? ((int) $document->retry_count + 1)
                : (int) $document->retry_count;

            $this->recordVersionSnapshot(
                $document,
                $isRevision ? 'REVISION_SUBMIT' : 'PRE_SUBMIT',
                null,
                $currentStatus,
                $currentStatus,
                $serializedPayload,
                $payloadHash
            );

            $baseEndpoint = config('ceisa.endpoints.kirim_dokumen', '/document');
            $queryParams = [];
            if ($isFinal) {
                $queryParams['isFinal'] = 'true';
            }
            if ($isRevision) {
                $queryParams['isRevision'] = 'true';
            }
            $endpoint = !empty($queryParams) ? ($baseEndpoint . '?' . http_build_query($queryParams)) : $baseEndpoint;

            $result = $this->client->send('POST', $endpoint, $serializedPayload, $document->nomor_aju, $correlationId);
            $result['official_schema'] = $officialSchema;

            if ($result['success'] ?? false) {
                $resData = is_array($result['data'] ?? null) ? $result['data'] : [];
                $updates = [
                    'status' => 'SUBMITTED',
                    'status_description' => $resData['message'] ?? 'Dokumen berhasil dikirim ke gateway CEISA 4.0 DJBC, menunggu pemrosesan sistem.',
                    'last_response' => $resData,
                    'payload_sha256' => $payloadHash,
                    'submitted_at' => now(),
                    'submitted_by' => auth()->id(),
                    'retry_count' => $nextRetryCount,
                    'last_correlation_id' => $correlationId,
                ];

                if (!empty($resData['idHeader'])) {
                    $updates['ceisa_header_id'] = (string) $resData['idHeader'];
                }
                if (!empty($resData['nomorDaftar'])) {
                    $updates['nomor_daftar'] = (string) $resData['nomorDaftar'];
                }
                if (!empty($resData['tanggalDaftar'])) {
                    $updates['tanggal_daftar'] = (string) $resData['tanggalDaftar'];
                }
                if (!empty($resData['kodeBilling'])) {
                    $updates['kode_billing'] = (string) $resData['kodeBilling'];
                }
                if (isset($resData['totalBilling']) && (float) $resData['totalBilling'] > 0) {
                    $updates['total_billing'] = (float) $resData['totalBilling'];
                }

                $document->update($updates);
                $this->syncLinkedShipmentStage($document->fresh());

                if ($linkedShipment) {
                    $stageValue = $isFinal ? 'FINAL_SUBMITTED' : ($linkedShipment->ceisa_submitted_stage ?: 'PRE_CHECK');
                    $linkedShipment->update(['ceisa_submitted_stage' => $stageValue]);
                    try {
                        $kpi = app(\App\Services\Shipment\WorkflowStepKpiService::class);
                        $actorId = auth()->id() ? (string) auth()->id() : null;
                        if ($isFinal) {
                            $kpi->completeStep($linkedShipment, \App\Models\ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_07_SUBMIT_PIB_FINAL', $actorId, "Submit " . ($document->jenis_dokumen === '30' ? 'PEB' : 'PIB') . " Final ({$document->nomor_aju}) berhasil.");
                        } else {
                            $kpi->completeStep($linkedShipment, \App\Models\ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_05_SUBMIT_CEISA', $actorId, "Submit pra-final ke CEISA ({$document->nomor_aju}) berhasil.");
                        }
                    } catch (\Throwable) {
                    }
                }
            } else {
                $statusCode = (int) ($result['status_code'] ?? 0);
                $resData = is_array($result['data'] ?? null) ? $result['data'] : [];
                $isConfigError = !empty($result['config_error'])
                    || !empty($resData['config_error'])
                    || str_contains(strtolower((string) ($result['message'] ?? $resData['error'] ?? '')), 'kredensial');

                if ($isConfigError) {
                    $result['message'] = $result['message'] ?? ($resData['error'] ?? 'Kredensial CEISA 4.0 belum dikonfigurasi.');
                    return $result;
                }

                if ($statusCode >= 500 || $statusCode === 0 || $statusCode === 408 || $statusCode === 429) {
                    $document->update([
                        'status' => 'SUBMISSION_PENDING_RETRY',
                        'status_description' => 'Gateway CEISA 4.0 mengalami gangguan / timeout (HTTP ' . $statusCode . '). Dokumen aman untuk dikirim ulang tanpa duplikasi.',
                        'last_response' => $resData,
                        'retry_count' => $nextRetryCount,
                        'last_correlation_id' => $correlationId,
                    ]);
                    $result['message'] = $result['message'] ?? ('Gateway CEISA 4.0 tidak merespons (HTTP ' . $statusCode . '). Dokumen ditandai Siap Kirim Ulang (Retry).');
                } else {
                    $errDetail = $resData['message'] ?? $resData['error'] ?? json_encode($resData, JSON_UNESCAPED_UNICODE);
                    $document->update([
                        'status' => 'REJECT',
                        'status_description' => 'Penolakan gateway (HTTP ' . $statusCode . '): ' . $errDetail,
                        'last_response' => $resData,
                        'retry_count' => $nextRetryCount,
                        'last_correlation_id' => $correlationId,
                    ]);
                    $result['message'] = $result['message'] ?? ('Dokumen ditolak oleh CEISA 4.0: ' . $errDetail);
                }
            }

            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * Unggah Dokumen Pelengkap (Dokap) PDF ke CEISA 4.0 OpenAPI (/file/dokumen) sebelum kirim draft final.
     */
    public function uploadSupportingDocument(CeisaDocument $document, int $seriDokumen, string $filePath): array
    {
        $endpoint = config('ceisa.endpoints.upload_dokumen', '/file/dokumen');
        $npwp = preg_replace('/[^0-9]/', '', (string) ($document->npwp_perusahaan_lokal ?: config('ceisa.company.npwp', '')));

        return $this->client->sendMultipart(
            $endpoint,
            $filePath,
            [
                'nomorAju' => (string) $document->nomor_aju,
                'seriDokumen' => $seriDokumen,
                'npwp' => $npwp,
            ],
            (string) $document->nomor_aju
        );
    }

    public function recordVersionSnapshot(
        CeisaDocument $document,
        string $actionType,
        ?string $reason = null,
        ?string $statusBefore = null,
        ?string $statusAfter = null,
        ?array $serializedPayload = null,
        ?string $payloadHash = null
    ): void {
        try {
            if (!Schema::hasTable('ceisa_document_versions')) {
                return;
            }

            $raw = $document->raw_payload ?? [];
            $hash = $payloadHash ?: hash('sha256', json_encode($serializedPayload ?? $raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');
            $nextVer = max(1, ((int) $document->versions()->max('version_number')) + 1);

            CeisaDocumentVersion::create([
                'ceisa_document_id' => $document->id,
                'nomor_aju' => $document->nomor_aju,
                'version_number' => $nextVer,
                'action_type' => $actionType,
                'reason' => $reason,
                'status_before' => $statusBefore,
                'status_after' => $statusAfter,
                'payload_sha256' => $hash,
                'payload_snapshot' => $raw,
                'ceisa_payload_snapshot' => $serializedPayload,
                'actor_id' => auth()->id(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal menyimpan snapshot versi dokumen CEISA: ' . $e->getMessage());
        }
    }

    /**
     * Cek status dokumen ke CEISA 4.0 (GET /status/{nomorAju})
     */
    public function checkStatus(CeisaDocument $document): array
    {
        $baseEndpoint = config('ceisa.endpoints.status_dokumen', '/status');
        $endpoint = rtrim($baseEndpoint, '/') . '/' . $document->nomor_aju;

        $result = $this->client->send('GET', $endpoint, [], $document->nomor_aju);

        if ($result['success'] ?? false) {
            $this->applyParsedStatusResponse($document, $result['data'] ?? []);
        }

        return $result;
    }

    /**
     * Tarik Respon Resmi (Billing / SPPB / NPE) via GET /status/{nomorAju}
     */
    public function fetchResponse(CeisaDocument $document): array
    {
        $baseEndpoint = config('ceisa.endpoints.status_dokumen', '/status');
        $endpoint = rtrim($baseEndpoint, '/') . '/' . $document->nomor_aju;

        $result = $this->client->send('GET', $endpoint, [], $document->nomor_aju);

        if ($result['success'] ?? false) {
            $this->applyParsedStatusResponse($document, $result['data'] ?? []);
        }

        return $result;
    }

    protected function runLocalCompliance(CeisaDocument $document, array $payload): ?array
    {
        return match ((string) $document->jenis_dokumen) {
            '20' => DocumentBC20Service::validateCompliance($payload),
            '30' => DocumentBC30Service::validateCompliance($payload),
            default => null,
        };
    }

    protected function applyParsedStatusResponse(CeisaDocument $document, array $data): void
    {
        $ceisaData = is_array($data['data'] ?? null) ? $data['data'] : $data;
        $syncSvc = app(CeisaDocumentSyncService::class);
        $parsed = $syncSvc->enrichBillingFromCeisaApi(
            (string) $document->nomor_aju,
            CeisaDocumentSyncService::parseCeisaStatusResponse(
                $ceisaData,
                (string) ($document->jenis_dokumen ?? '20')
            )
        );

        $updates = [
            'last_response' => $data,
            'status' => $parsed['status'],
            'status_description' => $parsed['status_description'],
            'status_billing' => $parsed['status_billing'],
        ];

        if (!empty($parsed['nomor_daftar'])) {
            $updates['nomor_daftar'] = $parsed['nomor_daftar'];
        }
        if (!empty($parsed['tanggal_daftar'])) {
            $updates['tanggal_daftar'] = $parsed['tanggal_daftar'];
        }
        if (!empty($parsed['jalur'])) {
            $updates['jalur'] = strtoupper($parsed['jalur']);
        } elseif (strtoupper((string) ($parsed['status'] ?? '')) === 'REJECT') {
            $updates['jalur'] = null;
        }
        if (!empty($parsed['nomor_sppb_npe'])) {
            $updates['nomor_sppb_npe'] = $parsed['nomor_sppb_npe'];
        }
        if (!empty($parsed['tanggal_sppb_npe'])) {
            $updates['tanggal_sppb_npe'] = $parsed['tanggal_sppb_npe'];
        }
        if (!empty($parsed['kode_billing'])) {
            $updates['kode_billing'] = $parsed['kode_billing'];
        }
        if (!empty($parsed['total_billing'])) {
            $updates['total_billing'] = $parsed['total_billing'];
        }
        if (!empty($parsed['tgl_jatuh_tempo_billing'])) {
            $updates['tgl_jatuh_tempo_billing'] = $parsed['tgl_jatuh_tempo_billing'];
        }

        $document->update($updates);
        $freshDoc = $document->fresh();

        $shipment = \App\Models\Shipment::withoutGlobalScopes()
            ->where('ceisa_document_id', $freshDoc->id)
            ->first();

        if ($shipment) {
            app(CeisaDocumentSyncService::class)->syncShipmentFromCeisaData(
                $freshDoc,
                $shipment,
                $ceisaData,
                $parsed,
                auth()->id() ? (string) auth()->id() : null
            );
        } else {
            $this->syncLinkedShipmentStage($freshDoc);
        }
    }

    /**
     * Diagnosis error API CEISA & rekomendasi tindak lanjut operasional untuk Monitoring & Troubleshooting.
     *
     * @return array{category: string, summary: string, recommendation: string, can_retry: bool}
     */
    public static function diagnoseApiError(?int $statusCode, mixed $responseBody, ?string $docStatus = null): array
    {
        $bodyArr = is_array($responseBody) ? $responseBody : [];
        $rawMsg = trim((string) (
            $bodyArr['message']
            ?? $bodyArr['error']
            ?? (is_array($bodyArr['data'] ?? null) ? ($bodyArr['data']['message'] ?? $bodyArr['data']['error'] ?? '') : '')
        ));

        if ($statusCode === 403 || str_contains(strtolower($rawMsg), 'read-only')) {
            return [
                'category' => 'READ_ONLY_GUARD',
                'summary' => $rawMsg !== '' ? $rawMsg : 'Mode Tarik Data Saja (Read-Only) aktif.',
                'recommendation' => 'Nonaktifkan CEISA_READ_ONLY=false di .env / Pengaturan CEISA saat siap mengirim dokumen ke DJBC.',
                'can_retry' => false,
            ];
        }

        if (!empty($bodyArr['config_error']) || str_contains(strtolower($rawMsg), 'kredensial')) {
            return [
                'category' => 'CREDENTIAL_MISSING',
                'summary' => $rawMsg !== '' ? $rawMsg : 'Kredensial host-to-host CEISA 4.0 belum lengkap.',
                'recommendation' => 'Lengkapi CEISA_API_KEY, CEISA_USERNAME, dan CEISA_PASSWORD di konfigurasi .env.',
                'can_retry' => false,
            ];
        }

        if ($statusCode === 401) {
            return [
                'category' => 'AUTH_EXPIRED',
                'summary' => $rawMsg !== '' ? $rawMsg : 'Token autentikasi CEISA 4.0 ditolak / kedaluwarsa (HTTP 401).',
                'recommendation' => 'Periksa kredensial akun portal CEISA atau lakukan Kirim Ulang agar sistem mengambil JWT baru.',
                'can_retry' => true,
            ];
        }

        if (in_array($statusCode, [400, 422], true) || strtoupper((string) $docStatus) === 'REJECT') {
            return [
                'category' => 'SCHEMA_REJECT',
                'summary' => $rawMsg !== '' ? $rawMsg : 'Gateway DJBC menolak skema/field dokumen.',
                'recommendation' => 'Buka Wizard 9 Tahap & jalankan Pre-Check Kepatuhan (periksa HS 8-digit, PKB, Bank DHE, Pelabuhan, Dokumen 380/Lartas), lalu simpan & kirim ulang.',
                'can_retry' => true,
            ];
        }

        if ($statusCode === 0 || $statusCode === 408 || $statusCode === 429 || ($statusCode !== null && $statusCode >= 500) || strtoupper((string) $docStatus) === 'SUBMISSION_PENDING_RETRY') {
            return [
                'category' => 'GATEWAY_TIMEOUT',
                'summary' => $rawMsg !== '' ? $rawMsg : 'Timeout / gangguan koneksi gateway CEISA 4.0 (HTTP ' . ($statusCode ?? 0) . ').',
                'recommendation' => 'Cek Status terlebih dahulu untuk memastikan Nomor Aju belum masuk DJBC, lalu klik Kirim Ulang (Retry) yang aman.',
                'can_retry' => true,
            ];
        }

        return [
            'category' => 'OK',
            'summary' => $rawMsg !== '' ? $rawMsg : 'Komunikasi gateway CEISA 4.0 berjalan normal.',
            'recommendation' => 'Gunakan Cek Status / Tarik Respon NPE secara berkala hingga NPE terbit.',
            'can_retry' => in_array(strtoupper((string) $docStatus), ['DRAFT', 'REJECT', 'SUBMISSION_PENDING_RETRY'], true),
        ];
    }

    /**
     * Sinkronisasi status pengajuan CEISA (BC 2.0 / BC 3.0) ke alur tahap proyek Shipment (Water Flow).
     */
    public function syncLinkedShipmentStage(CeisaDocument $document): void
    {
        $shipment = \App\Models\Shipment::withoutGlobalScopes()
            ->where('ceisa_document_id', $document->id)
            ->first();

        if (!$shipment) {
            return;
        }

        $docStatus = strtoupper((string) $document->status);
        $isExport = $document->jenis_dokumen === '30' || $shipment->is_export;

        $targetStage = match ($docStatus) {
            'SUBMITTED', 'PROSES' => 'CEISA_SUBMITTED',
            'BILLING' => 'BILLING_ISSUED',
            'SPPB' => 'TRAFFIC_SPPB',
            'NPE' => 'NPE_ISSUED',
            'HOLD', 'SPJM', 'MERAH' => 'TRAFFIC_HOLD',
            default => null,
        };

        $updatePayload = [];
        if (!empty($document->jalur) && empty($shipment->customs_channel)) {
            $updatePayload['customs_channel'] = strtoupper((string) $document->jalur);
        } elseif (!empty($document->jalur) && strtoupper((string) $document->jalur) !== strtoupper((string) $shipment->customs_channel)) {
            $updatePayload['customs_channel'] = strtoupper((string) $document->jalur);
        }

        if ($targetStage !== null) {
            // Prioritas progresif agar stage operasional hilir (DO_RELEASED, GATE_OUT, POD, INVOICE) tidak mundur
            $stageRank = [
                'DOC_COLLECTING' => 1, 'DRAFT' => 1, 'P01_INTAKE' => 1,
                'DOC_READY' => 2, 'P02_DOCS_VERIFIED' => 2,
                'HS_DETECTED' => 3, 'DRAFT_REVIEW' => 3, 'P03_HS_DETECTED' => 3, 'P04_CEISA_DRAFT' => 3,
                'CEISA_SUBMITTED' => 4, 'P05_CEISA_SUBMITTED' => 4,
                'BILLING_ISSUED' => 5,
                'DO_PROCESSING' => 6, 'DO_REQUESTED' => 6, 'STUFFING' => 6, 'P07_DO_RELEASE' => 6,
                'DO_RELEASED' => 7, 'GATE_IN_CY' => 7, 'P06_CUSTOMS_CLEARANCE' => 7,
                'TRAFFIC_HOLD' => 8, 'INSPECTION_CUSTOMS' => 8,
                'TRAFFIC_SPPB' => 9, 'SPPB_RELEASED' => 9, 'NPE_ISSUED' => 9,
                'TRAFFIC_GATE_OUT' => 10, 'GATE_OUT' => 10, 'VESSEL_DEPARTED' => 10, 'P08_TRAFFIC_DELIVERY' => 10,
                'DELIVERED_POD' => 11,
                'INVOICED_P19' => 12, 'COMPLETED' => 12, 'P09_COMPLETED' => 12,
            ];

            $currentRank = $stageRank[$shipment->status_tahap ?? ''] ?? 0;
            $targetRank = $stageRank[$targetStage] ?? 0;

            if ($targetRank > $currentRank) {
                if ($isExport && $targetStage === 'TRAFFIC_SPPB') {
                    $targetStage = 'NPE_ISSUED';
                }
                $updatePayload['status_tahap'] = $targetStage;
            }
        }

        if (!empty($updatePayload)) {
            $shipment->update($updatePayload);
        }

        if (!empty($document->jalur) || in_array($docStatus, ['SPPB', 'NPE', 'HOLD', 'SPJM', 'MERAH', 'JALUR_HIJAU', 'JALUR_KUNING', 'JALUR_MERAH'], true)) {
            try {
                $kpi = app(\App\Services\Shipment\WorkflowStepKpiService::class);
                $actorId = auth()->id() ? (string) auth()->id() : null;
                $channel = strtoupper((string) ($document->jalur ?: $shipment->customs_channel ?: $docStatus));
                $kpi->completeStep(
                    $shipment,
                    \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                    'DRAFTER_09_CHANNEL_RESPONSE',
                    $actorId,
                    "Respon penjaluran diterima: {$channel}."
                );
            } catch (\Throwable) {
            }
        }
    }

    /**
     * Step 6 Tim Dok Drafter (BC 2.0 & BC 3.0): Verifikasi hasil submit pra-final CEISA sesuai data lokal GENIE.
     *
     * @return array{success: bool, message: string}
     */
    public function verifyPreCheckSubmission(CeisaDocument $document, ?string $actorId = null, ?string $notes = null): array
    {
        $status = strtoupper((string) $document->status);
        if (!in_array($status, ['SUBMITTED', 'TERKIRIM', 'PROSES', 'BILLING', 'SPPB', 'NPE'], true)) {
            return [
                'success' => false,
                'message' => 'Verifikasi hasil submit hanya dapat dilakukan setelah dokumen disubmit ke CEISA (Step 5).',
            ];
        }

        $shipment = $document->shipment ?? \App\Models\Shipment::where('ceisa_document_id', $document->id)->first();
        if ($shipment) {
            $shipment->update([
                'ceisa_submitted_stage' => 'VERIFIED',
                'ceisa_verified_at' => now(),
                'ceisa_verified_by_id' => $actorId,
            ]);

            \App\Models\ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'process_code' => 'CEISA_PRECHECK_VERIFIED',
                'from_status' => $shipment->status_tahap,
                'to_status' => $shipment->status_tahap ?? 'CEISA_SUBMITTED',
                'actor_id' => $actorId,
                'note' => trim((string) $notes) ?: "Hasil submit CEISA ({$document->nomor_aju}) diverifikasi sesuai data GENIE.",
                'created_at' => now(),
            ]);

            try {
                app(\App\Services\Shipment\WorkflowStepKpiService::class)->completeStep(
                    $shipment,
                    \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                    'DRAFTER_06_RECHECK_CEISA',
                    $actorId,
                    'Kesesuaian data submit CEISA dikonfirmasi Drafter.'
                );
            } catch (\Throwable) {
            }
        }

        $docLabel = (string) $document->jenis_dokumen === '30' ? 'PEB' : 'PIB';

        return [
            'success' => true,
            'message' => "Hasil submit CEISA ({$document->nomor_aju}) ditandai SESUAI. Lanjutkan ke Step 7 (Submit {$docLabel} Final).",
        ];
    }

    /**
     * Ekstrak arsip ZIP bundle wizard secara aman dengan proteksi Zip Slip,
     * pembatasan jumlah file (maks 50), whitelist ekstensi, dan batas ukuran stream (maks 15 MB).
     *
     * @return array{files: array<int, \Illuminate\Http\UploadedFile>, temp_dir: string|null}
     */
    /**
     * Pembaca entri ZIP yang kompatibel di semua runtime PHP (ZipArchive atau Pure-PHP Central Directory / gzinflate fallback).
     * Menerapkan proteksi Zip-Slip, kedalaman subdirektori aman (default maks 10 tingkat), nested ZIP, ukuran total & rasio kompresi.
     *
     * @return array<int, array{index:int,name:string,norm:string,base_name:string,ext:string,is_dir:bool,size:int,bytes:string}>
     */
    public static function readZipEntriesSafe(
        string $zipPath,
        int $maxEntries = 500,
        int $maxUncompressed = 2147483648,
        float $maxRatio = 100.0,
        int $maxFolderDepth = 10
    ): array {
        if (!@is_file($zipPath) || (@filesize($zipPath) ?: 0) < 22) {
            throw new \InvalidArgumentException('File arsip ZIP tidak valid atau rusak.');
        }

        $compressedSize = max(1, (int) @filesize($zipPath));
        $entriesMeta = [];

        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new \InvalidArgumentException('File arsip ZIP tidak valid atau rusak.');
            }
            if ($zip->numFiles > $maxEntries) {
                $numFiles = $zip->numFiles;
                $zip->close();
                throw new \InvalidArgumentException("Zip Bomb Terdeteksi: Jumlah entri ({$numFiles}) melebihi batas aman {$maxEntries} berkas.");
            }
            try {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    $name = (string) ($stat['name'] ?? '');
                    $norm = str_replace('\\', '/', $name);
                    if (str_contains($norm, '..') || str_contains($norm, "\0") || str_starts_with($norm, '/') || preg_match('/^[A-Za-z]:/', $norm) === 1) {
                        throw new \InvalidArgumentException("Zip Security Error: Path traversal tidak diizinkan ({$name}).");
                    }
                    $parts = array_values(array_filter(explode('/', rtrim($norm, '/')), fn ($p) => $p !== ''));
                    $baseName = $parts !== [] ? (string) end($parts) : basename($norm);
                    if (
                        in_array('__MACOSX', $parts, true)
                        || str_starts_with($baseName, '._')
                        || in_array(strtolower($baseName), ['.ds_store', 'thumbs.db', 'desktop.ini'], true)
                    ) {
                        continue;
                    }
                    $extAttr = (int) ($stat['external_attributes'] ?? 0);
                    $statSize = (int) ($stat['size'] ?? 0);
                    $isDir = str_ends_with($norm, '/')
                        || ($statSize === 0 && !str_contains($baseName, '.') && ((($extAttr & 0x10) !== 0) || ((($extAttr >> 16) & 0x4000) !== 0)));
                    $folderDepth = $isDir ? count($parts) : max(0, count($parts) - 1);
                    if ($folderDepth > $maxFolderDepth) {
                        throw new \InvalidArgumentException("Zip Security Error: Kedalaman subdirektori melebihi batas maksimal {$maxFolderDepth} tingkat ({$name}).");
                    }
                    $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
                    if (!$isDir && $ext === 'zip') {
                        throw new \InvalidArgumentException("Zip Security Error: Arsip ZIP bersarang tidak diizinkan ({$name}).");
                    }
                    $rawBytes = '';
                    if (!$isDir) {
                        $extracted = $zip->getFromIndex($i);
                        $rawBytes = is_string($extracted) ? $extracted : '';
                    }
                    $entriesMeta[] = [
                        'index' => $i,
                        'name' => $name,
                        'norm' => $norm,
                        'base_name' => $baseName,
                        'ext' => $ext,
                        'is_dir' => $isDir,
                        'size' => $statSize > 0 ? $statSize : strlen($rawBytes),
                        'bytes' => $rawBytes,
                    ];
                }
            } finally {
                $zip->close();
            }
        } else {
            // Pure-PHP ZIP Central Directory + Local Header fallback (ketika ekstensi php_zip/ZipArchive tidak aktif)
            $data = (string) @file_get_contents($zipPath, false, null, 0, 64 * 1024 * 1024);
            $len = strlen($data);
            $eocdPos = strrpos($data, "PK\x05\x06");
            if ($eocdPos === false || ($eocdPos + 22) > $len) {
                throw new \InvalidArgumentException('File arsip ZIP tidak valid atau rusak.');
            }
            $eocd = unpack('vtotalEntries/VcdSize/VcdOffset', substr($data, $eocdPos + 10, 12));
            $totalEntries = (int) ($eocd['totalEntries'] ?? 0);
            if ($totalEntries > $maxEntries) {
                throw new \InvalidArgumentException("Zip Bomb Terdeteksi: Jumlah entri ({$totalEntries}) melebihi batas aman {$maxEntries} berkas.");
            }
            $cdPos = (int) ($eocd['cdOffset'] ?? 0);
            $cdEnd = min($len, $cdPos + (int) ($eocd['cdSize'] ?? 0));
            $ptr = $cdPos;
            $idx = 0;

            while ($ptr + 46 <= $cdEnd && substr($data, $ptr, 4) === "PK\x01\x02" && $idx < $totalEntries) {
                $cdHdr = unpack('vmethod', substr($data, $ptr + 10, 2));
                $cdSizes = unpack('VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen', substr($data, $ptr + 20, 14));
                $lhOffset = (int) unpack('Voff', substr($data, $ptr + 42, 4))['off'];

                $nameLen = (int) $cdSizes['nameLen'];
                $extraLen = (int) $cdSizes['extraLen'];
                $commentLen = (int) $cdSizes['commentLen'];
                $compSize = (int) $cdSizes['compSize'];
                $uncompSize = (int) $cdSizes['uncompSize'];
                $method = (int) $cdHdr['method'];

                $name = substr($data, $ptr + 46, $nameLen);
                $ptr += 46 + $nameLen + $extraLen + $commentLen;
                $idx++;

                $norm = str_replace('\\', '/', $name);
                if (str_contains($norm, '..') || str_contains($norm, "\0") || str_starts_with($norm, '/') || preg_match('/^[A-Za-z]:/', $norm) === 1) {
                    throw new \InvalidArgumentException("Zip Security Error: Path traversal tidak diizinkan ({$name}).");
                }
                $parts = array_values(array_filter(explode('/', rtrim($norm, '/')), fn ($p) => $p !== ''));
                $baseName = $parts !== [] ? (string) end($parts) : basename($norm);
                if (
                    in_array('__MACOSX', $parts, true)
                    || str_starts_with($baseName, '._')
                    || in_array(strtolower($baseName), ['.ds_store', 'thumbs.db', 'desktop.ini'], true)
                ) {
                    continue;
                }
                $isDir = str_ends_with($norm, '/');
                $folderDepth = $isDir ? count($parts) : max(0, count($parts) - 1);
                if ($folderDepth > $maxFolderDepth) {
                    throw new \InvalidArgumentException("Zip Security Error: Kedalaman subdirektori melebihi batas maksimal {$maxFolderDepth} tingkat ({$name}).");
                }
                $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
                if (!$isDir && $ext === 'zip') {
                    throw new \InvalidArgumentException("Zip Security Error: Arsip ZIP bersarang tidak diizinkan ({$name}).");
                }

                $entryBytes = '';
                if (!$isDir && $lhOffset >= 0 && ($lhOffset + 30) <= $len && substr($data, $lhOffset, 4) === "PK\x03\x04") {
                    $lh = unpack('vnameLen/vextraLen', substr($data, $lhOffset + 26, 4));
                    $payloadStart = $lhOffset + 30 + (int) $lh['nameLen'] + (int) $lh['extraLen'];
                    if ($payloadStart + $compSize <= $len && $compSize > 0) {
                        $rawComp = substr($data, $payloadStart, $compSize);
                        if ($method === 0) {
                            $entryBytes = $rawComp;
                        } elseif ($method === 8) {
                            $inflated = @gzinflate($rawComp);
                            if ($inflated !== false) {
                                $entryBytes = $inflated;
                            }
                        }
                    }
                }

                $entriesMeta[] = [
                    'index' => $idx - 1,
                    'name' => $name,
                    'norm' => $norm,
                    'base_name' => $baseName,
                    'ext' => $ext,
                    'is_dir' => $isDir,
                    'size' => $uncompSize > 0 ? $uncompSize : strlen($entryBytes),
                    'bytes' => $entryBytes,
                ];
            }
        }

        $totalUncompressed = array_sum(array_column($entriesMeta, 'size'));
        $compressionRatio = $compressedSize > 0 ? ($totalUncompressed / $compressedSize) : 0;
        if ($totalUncompressed > $maxUncompressed || ($totalUncompressed > 65536 && $compressionRatio > $maxRatio)) {
            throw new \InvalidArgumentException("Zip Bomb Terdeteksi: Rasio kompresi ({$compressionRatio}:1) atau ukuran melebihi batas aman.");
        }

        return $entriesMeta;
    }

    /**
     * Ekstrak berkas dokumen pabean dari arsip ZIP wizard dengan proteksi penuh Zip-Slip & Zip-Bomb.
     *
     * @return array{files: array<int, \Illuminate\Http\UploadedFile>, temp_dir: string|null}
     */
    public static function extractSafeBundleZip(\Illuminate\Http\UploadedFile $zipFile, string $dirPrefix = 'genie_wiz_'): array
    {
        $entries = self::readZipEntriesSafe($zipFile->getRealPath(), 250);

        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $dirPrefix . uniqid('', true);
        if (!@mkdir($tmpDir, 0755, true) && !is_dir($tmpDir)) {
            throw new \RuntimeException('Gagal membuat direktori sementara ekstraksi ZIP.');
        }

        $allowedExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'xlsx', 'xls', 'csv', 'txt'];
        $maxBytes = 15 * 1024 * 1024;
        $totalBytes = 0;
        $extractedFiles = [];

        try {
            foreach ($entries as $i => $entry) {
                if ($entry['is_dir'] || str_contains($entry['norm'], '__MACOSX/')) {
                    continue;
                }
                $baseName = $entry['base_name'];
                if ($baseName === '' || str_starts_with($baseName, '._') || str_starts_with($baseName, '.')) {
                    continue;
                }
                $entryExt = $entry['ext'];
                if (!in_array($entryExt, $allowedExts, true)) {
                    continue;
                }
                $entryBytes = $entry['bytes'];
                if ($entryBytes === '') {
                    continue;
                }
                $totalBytes += strlen($entryBytes);
                if ($totalBytes > $maxBytes) {
                    throw new \InvalidArgumentException('Total ukuran ekstraksi arsip ZIP melebihi batas 15 MB.');
                }

                $guardCheck = \App\Services\Security\DocumentUploadGuard::validateBytes(
                    $entryExt,
                    $entryBytes,
                    \App\Services\Security\DocumentUploadGuard::ALLOWED_DOCUMENT_MIMES
                );
                if (!($guardCheck['ok'] ?? false)) {
                    continue;
                }

                $safeName = $i . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $baseName);
                $destPath = $tmpDir . DIRECTORY_SEPARATOR . $safeName;
                if (@file_put_contents($destPath, $entryBytes) === false) {
                    continue;
                }

                $extractedFiles[] = new \Illuminate\Http\UploadedFile(
                    $destPath,
                    $baseName,
                    ($guardCheck['mime'] ?? '') !== '' ? $guardCheck['mime'] : (@mime_content_type($destPath) ?: null),
                    null,
                    true
                );
            }
        } catch (\Throwable $e) {
            foreach (glob($tmpDir . DIRECTORY_SEPARATOR . '*') ?: [] as $leftover) {
                if (is_file($leftover)) {
                    @unlink($leftover);
                }
            }
            @rmdir($tmpDir);
            throw $e;
        }

        return ['files' => $extractedFiles, 'temp_dir' => $tmpDir];
    }
}
