<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\AuditLog;
use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\CeisaReference;
use App\Models\Client;
use App\Models\ClientHsCode;
use App\Models\HsCode;
use App\Models\Shipment;
use App\Services\Ai\OpenAiCustomsService;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\CeisaHsCodeService;
use App\Services\Ceisa\CeisaKursService;
use App\Services\Ceisa\CeisaPayloadSerializer;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use App\Services\Security\DocumentUploadGuard;
use App\Services\Shipment\DocumentExtractionService;
use App\Services\Shipment\ShipmentWorkflowService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

abstract class AbstractCustomsDeclarationTool implements McpToolInterface
{
    abstract protected function getJenisDokumen(): string; // '20' or '30'

    abstract protected function getDeclarationTypeCode(): string; // 'BC20' or 'BC30'

    abstract protected function getDocumentTitle(): string; // 'PIB (BC 2.0)' or 'PEB (BC 3.0)'

    public function getCategory(): string
    {
        return 'Kepabeanan & CEISA 4.0';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => [
                        'list',
                        'get',
                        'create',
                        'update',
                        'edit',
                        'upsert_item',
                        'remove_item',
                        'match_hs_codes',
                        'validate',
                        'sync_status',
                        'reopen_draft',
                        'clone_draft',
                        'delete_draft',
                    ],
                    'description' => 'Aksi pengelolaan data lokal dokumen pabean ' . $this->getDocumentTitle() . ' (create, edit/update menyeluruh, upsert_item/remove_item, match_hs_codes, validasi lokal, sync status. Catatan: submit/kirim data ke CEISA 4.0 via MCP dinonaktifkan — pengiriman wajib manual di web GENIE).',
                ],
                'document_id' => ['type' => 'string', 'description' => 'UUID CeisaDocument target.'],
                'nomor_aju' => ['type' => 'string', 'description' => 'Nomor Aju 26 digit.'],
                'shipment_id' => ['type' => 'string', 'description' => 'UUID atau Nomor Proyek Shipment (misal: SHP-202612-0001).'],
                'client_id' => ['type' => 'string', 'description' => 'Opsional UUID Client/Importir/Eksportir untuk memakai Kamus HS Code Klien.'],
                'status' => ['type' => 'string', 'description' => 'Filter status untuk action=list (misal: DRAFT, SUBMITTED, BILLING, SPPB, NPE).'],
                'jalur' => ['type' => 'string', 'description' => 'Filter jalur untuk action=list (HIJAU, KUNING, MERAH).'],
                'kode_kantor' => ['type' => 'string', 'description' => 'Filter kode kantor pabean (misal: 040300).'],
                'search' => ['type' => 'string', 'description' => 'Kata kunci pencarian (nomor aju, mitra, NPWP, no daftar).'],
                'limit' => ['type' => 'integer', 'description' => 'Jumlah maksimum data untuk list (default 20, maks 100).'],
                'raw_text' => ['type' => 'string', 'description' => 'Teks mentah Invoice/PL/BL untuk ekstraksi otomatis saat create.'],
                'file_base64' => ['type' => 'string', 'description' => 'Dokumen PDF/Excel/CSV/Gambar base64 untuk ekstraksi otomatis saat create.'],
                'file_name' => ['type' => 'string', 'description' => 'Nama berkas untuk file_base64.'],
                'use_ai' => ['type' => 'string', 'enum' => ['auto', 'false', 'true'], 'description' => 'Mode AI saat create atau match_hs_codes: false (Tanpa AI), auto (AI jika tersedia + fallback offline), true (Wajib AI).'],
                'ai_model' => ['type' => 'string', 'description' => 'Opsional model AI spesifik.'],
                'seri_barang' => ['description' => 'Nomor seri barang (1-based) untuk upsert_item/remove_item, atau integer/array seri untuk filter match_hs_codes.'],
                'item' => [
                    'type' => 'object',
                    'description' => 'Objek detail 1 produk/barang untuk action=upsert_item (uraian, hs_code, jumlah, satuan, jumlah_kemasan, jenis_kemasan, netto, bruto, fob, merk, tipe, ukuran, tarif_bm, tarif_ppn, tarif_pph, tarif_bk, pernyataan_lartas, negara_asal, dll).',
                ],
                'auto_match_hs' => ['type' => 'boolean', 'description' => 'Untuk upsert_item: otomatis cocokkan HS Code dari uraian produk jika hs_code kosong (default true).'],
                'force_match_hs' => ['type' => 'boolean', 'description' => 'Untuk upsert_item: paksa pencocokan ulang HS Code walau hs_code sudah diisi (default false).'],
                'products' => [
                    'type' => 'array',
                    'description' => 'Untuk match_hs_codes tanpa dokumen: daftar nama produk atau objek {uraian, hs_code, merk, spesifikasi}.',
                ],
                'apply' => ['type' => 'boolean', 'description' => 'Untuk match_hs_codes pada dokumen: true untuk langsung menyimpan HS Code, tarif, & Lartas ke dokumen PIB/PEB.'],
                'only_empty' => ['type' => 'boolean', 'description' => 'Untuk match_hs_codes dengan apply=true: hanya isi item yang hs_code-nya kosong/belum 8 digit.'],
                'save_to_client_dictionary' => ['type' => 'boolean', 'description' => 'Untuk match_hs_codes dengan apply=true: simpan juga pemetaan HS <-> Produk ke Kamus HS Code Klien.'],
                'remote_check' => ['type' => 'boolean', 'description' => 'Dinonaktifkan pada MCP (validasi selalu dijalankan secara lokal agar tidak mengirim data PIB/PEB ke CEISA).'],
                'reason' => ['type' => 'string', 'description' => 'Alasan perubahan/reopen untuk audit trail versi dokumen.'],
                'data' => [
                    'type' => 'object',
                    'description' => 'Payload field ' . $this->getDocumentTitle() . ' lengkap untuk create/update/edit (entitas importir/eksportir/pemilik/supplier/seller/consignee/buyer/ppjk, kantor, valuta, kurs, fob/freight/asuransi/biaya_tambahan/biaya_pengurang, BC 1.1, pelabuhan, pengangkut, kemasan[], kontainer[], dokumen[], PKB kesiapanBarang, bankDevisa, dan barang[]).',
                ],
            ],
            'required' => ['action'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $action = strtolower(trim((string) ($arguments['action'] ?? 'list')));

        return match ($action) {
            'list' => $this->handleList($arguments),
            'get', 'detail' => $this->handleGet($arguments),
            'create' => $this->handleCreate($arguments),
            'update', 'edit' => $this->handleUpdate($arguments),
            'upsert_item' => $this->handleUpsertItem($arguments),
            'remove_item' => $this->handleRemoveItem($arguments),
            'match_hs_codes' => $this->handleMatchHsCodes($arguments),
            'validate', 'audit' => $this->handleValidate($arguments),
            'submit', 'send', 'submit_ceisa', 'submit_final', 'retry_submit', 'kirim', 'kirim_ceisa' => $this->handleSubmit($arguments),
            'sync_status', 'sync' => $this->handleSyncStatus($arguments),
            'reopen_draft', 'reopen' => $this->handleReopenDraft($arguments),
            'clone_draft', 'clone' => $this->handleCloneDraft($arguments),
            'delete_draft', 'delete' => $this->handleDeleteDraft($arguments),
            default => ['success' => false, 'error' => "Aksi '{$action}' tidak dikenali untuk " . $this->getDocumentTitle() . '.'],
        };
    }

    protected function isExport(): bool
    {
        return $this->getJenisDokumen() === '30';
    }

    protected function resolveDocument(array $arguments): ?CeisaDocument
    {
        $jenis = $this->getJenisDokumen();
        if (!empty($arguments['document_id'])) {
            return CeisaDocument::where('jenis_dokumen', $jenis)->find($arguments['document_id']);
        }
        if (!empty($arguments['nomor_aju'])) {
            return CeisaDocument::where('jenis_dokumen', $jenis)
                ->where('nomor_aju', trim((string) $arguments['nomor_aju']))
                ->first();
        }
        if (!empty($arguments['shipment_id'])) {
            $shp = Shipment::where('id', $arguments['shipment_id'])
                ->orWhere('project_no', $arguments['shipment_id'])
                ->first();
            if ($shp && $shp->ceisaDocument && (string) $shp->ceisaDocument->jenis_dokumen === $jenis) {
                return $shp->ceisaDocument;
            }
        }

        return null;
    }

    protected function handleList(array $arguments): array
    {
        $limit = max(1, min(100, (int) ($arguments['limit'] ?? 20)));
        $query = CeisaDocument::with('shipment:id,project_no,ceisa_document_id,nomor_bl_awb,status_tahap')
            ->where('jenis_dokumen', $this->getJenisDokumen())
            ->latest();

        if (!empty($arguments['status'])) {
            $query->where('status', strtoupper(trim((string) $arguments['status'])));
        }
        if (!empty($arguments['jalur'])) {
            $query->where('jalur', strtoupper(trim((string) $arguments['jalur'])));
        }
        if (!empty($arguments['kode_kantor'])) {
            $query->where('kode_kantor', trim((string) $arguments['kode_kantor']));
        }
        if (!empty($arguments['search'])) {
            $term = '%' . trim((string) $arguments['search']) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('nomor_aju', 'like', $term)
                    ->orWhere('nomor_daftar', 'like', $term)
                    ->orWhere('nama_perusahaan_lokal', 'like', $term)
                    ->orWhere('nama_mitra_luar_negeri', 'like', $term)
                    ->orWhere('npwp_perusahaan_lokal', 'like', $term)
                    ->orWhere('nomor_sppb_npe', 'like', $term);
            });
        }

        $total = (clone $query)->count();
        $rows = $query->take($limit)->get()->map(function (CeisaDocument $doc) {
            return [
                'document_id' => $doc->id,
                'jenis_dokumen' => $doc->jenis_dokumen,
                'nomor_aju' => $doc->nomor_aju,
                'nomor_daftar' => $doc->nomor_daftar,
                'status' => $doc->status,
                'jalur' => $doc->jalur,
                'kode_kantor' => $doc->kode_kantor,
                'kode_valuta' => $doc->kode_valuta,
                'total_nilai' => (float) $doc->total_nilai,
                'total_nilai_idr' => (float) $doc->total_nilai_idr,
                'total_billing' => (float) $doc->total_billing,
                'total_barang' => (int) $doc->total_barang,
                'nama_mitra_luar_negeri' => $doc->nama_mitra_luar_negeri,
                'nomor_sppb_npe' => $doc->nomor_sppb_npe,
                'shipment_project_no' => $doc->shipment?->project_no,
                'nomor_bl_awb' => $doc->shipment?->nomor_bl_awb,
                'can_edit_data' => $doc->canEditData(),
                'can_submit_ceisa' => $doc->canSubmitCeisa(),
                'is_draft_deletable' => $doc->isDraftDeletable(),
                'updated_at' => $doc->updated_at?->toIso8601String(),
            ];
        })->values()->all();

        return [
            'success' => true,
            'document_type' => $this->getDocumentTitle(),
            'total_matching' => $total,
            'returned_count' => count($rows),
            'documents' => $rows,
        ];
    }

    protected function handleGet(array $arguments): array
    {
        $doc = $this->resolveDocument($arguments);
        if (!$doc) {
            return ['success' => false, 'error' => 'Dokumen ' . $this->getDocumentTitle() . ' tidak ditemukan. Berikan document_id, nomor_aju, atau shipment_id yang valid.'];
        }

        $doc->loadMissing(['shipment', 'logs', 'versions']);
        $payload = is_array($doc->raw_payload) ? $doc->raw_payload : [];
        $compliance = $this->runCompliance($payload);
        $serialized = CeisaPayloadSerializer::serialize($payload, $this->getJenisDokumen());
        $schemaCheck = CeisaPayloadSerializer::validateOfficialSchema($serialized, $this->getJenisDokumen());
        $latestErrLog = $doc->logs->firstWhere('is_success', false);

        return [
            'success' => true,
            'document' => [
                'document_id' => $doc->id,
                'jenis_dokumen' => $doc->jenis_dokumen,
                'jenis_dokumen_label' => $doc->jenis_dokumen_label,
                'nomor_aju' => $doc->nomor_aju,
                'nomor_daftar' => $doc->nomor_daftar,
                'tanggal_daftar' => $doc->tanggal_daftar?->format('Y-m-d'),
                'status' => $doc->status,
                'status_description' => $doc->status_description,
                'jalur' => $doc->jalur,
                'kode_kantor' => $doc->kode_kantor,
                'nama_kantor' => $doc->nama_kantor,
                'kode_valuta' => $doc->kode_valuta,
                'ndbm_kurs' => (float) $doc->ndbm_kurs,
                'total_nilai' => (float) $doc->total_nilai,
                'total_nilai_idr' => (float) $doc->total_nilai_idr,
                'total_bruto' => (float) $doc->total_bruto,
                'total_netto' => (float) $doc->total_netto,
                'total_kemasan' => (int) $doc->total_kemasan,
                'total_kontainer' => (int) $doc->total_kontainer,
                'total_barang' => (int) $doc->total_barang,
                'total_billing' => (float) $doc->total_billing,
                'kode_billing' => $doc->kode_billing,
                'status_billing' => $doc->status_billing,
                'nomor_sppb_npe' => $doc->nomor_sppb_npe,
                'tanggal_sppb_npe' => $doc->tanggal_sppb_npe?->toIso8601String(),
                'nama_perusahaan_lokal' => $doc->nama_perusahaan_lokal,
                'npwp_perusahaan_lokal' => $doc->npwp_perusahaan_lokal,
                'nama_mitra_luar_negeri' => $doc->nama_mitra_luar_negeri,
                'negara_mitra_luar_negeri' => $doc->negara_mitra_luar_negeri,
                'is_schema_valid' => (bool) $doc->is_schema_valid,
                'schema_validation_message' => $doc->schema_validation_message,
                'version_number' => (int) ($doc->version_number ?? 1),
                'can_edit_data' => $doc->canEditData(),
                'can_submit_ceisa' => $doc->canSubmitCeisa(),
                'is_draft_deletable' => $doc->isDraftDeletable(),
                'shipment' => $doc->shipment ? [
                    'id' => $doc->shipment->id,
                    'project_no' => $doc->shipment->project_no,
                    'status_tahap' => $doc->shipment->status_tahap,
                    'nomor_bl_awb' => $doc->shipment->nomor_bl_awb,
                ] : null,
                'payload' => [
                    'root_fields' => array_filter($payload, fn ($v) => !is_array($v)),
                    'header' => $payload['header'] ?? [],
                    'entitas' => $payload['entitas'] ?? [],
                    'pengangkut' => $payload['pengangkut'] ?? [],
                    'kemasan' => $payload['kemasan'] ?? [],
                    'kontainer' => $payload['kontainer'] ?? [],
                    'dokumen' => $payload['dokumen'] ?? [],
                    'barang' => $payload['barang'] ?? [],
                    'pungutan' => $payload['pungutan'] ?? null,
                    'bankDevisa' => $payload['bankDevisa'] ?? null,
                    'kesiapanBarang' => $payload['kesiapanBarang'] ?? null,
                ],
                'versions' => $doc->versions->take(10)->map(fn ($v) => [
                    'version_number' => (int) $v->version_number,
                    'change_type' => $v->change_type,
                    'change_summary' => $v->change_summary,
                    'status_before' => $v->status_before,
                    'status_after' => $v->status_after,
                    'created_at' => $v->created_at?->toIso8601String(),
                ])->values()->all(),
                'recent_logs' => $doc->logs->take(5)->map(fn ($l) => [
                    'endpoint' => $l->endpoint,
                    'method' => $l->method,
                    'status_code' => $l->status_code,
                    'is_success' => (bool) $l->is_success,
                    'created_at' => $l->created_at?->toIso8601String(),
                ])->values()->all(),
                'lartas_info' => $doc->lartas_info,
                'compliance' => $compliance,
                'official_schema_validation' => $schemaCheck,
                'error_diagnosis' => $latestErrLog
                    ? CeisaDocumentService::diagnoseApiError($latestErrLog->status_code, $latestErrLog->response_body, $doc->status)
                    : null,
            ],
        ];
    }

    protected function handleCreate(array $arguments): array
    {
        $data = is_array($arguments['data'] ?? null) ? $arguments['data'] : [];
        $shipment = null;

        if (!empty($arguments['shipment_id'])) {
            $shipment = Shipment::where('id', $arguments['shipment_id'])
                ->orWhere('project_no', $arguments['shipment_id'])
                ->first();
            if (!$shipment) {
                return ['success' => false, 'error' => "Shipment '{$arguments['shipment_id']}' tidak ditemukan."];
            }
        }

        // Jalur 1: Ekstrak dari file_base64 / raw_text jika disertakan (mendukung mode Tanpa-AI atau Auto-AI)
        $extractionMode = null;
        if (!empty($arguments['file_base64']) || !empty($arguments['raw_text'])) {
            $extractedData = $this->extractInputFromDocumentArguments($arguments, $shipment);
            if (!($extractedData['success'] ?? false)) {
                return $extractedData;
            }
            $extractionMode = $extractedData['extraction_mode'] ?? 'RULE_ENGINE_NO_AI';
            $data = array_merge($extractedData['build_input'], $data);
        } elseif ($shipment && empty($data)) {
            // Jalur 2: Generate langsung dari proyek Shipment existing via ShipmentWorkflowService
            $workflowResult = app(ShipmentWorkflowService::class)->generateDeclarationDraft(
                $shipment->id,
                $this->getDeclarationTypeCode()
            );
            return $workflowResult;
        }

        if (empty($data)) {
            return [
                'success' => false,
                'error' => 'Berikan shipment_id, raw_text, file_base64, atau object data untuk membuat draft ' . $this->getDocumentTitle() . '.',
            ];
        }

        $data = $this->normalizePatchPayload($data);
        $input = $this->normalizeBuildInput($data, null, $shipment);
        if (empty($input['barang']) || !is_array($input['barang'])) {
            return [
                'success' => false,
                'error' => 'Minimal 1 rincian barang (data.barang[]) wajib tersedia untuk membuat ' . $this->getDocumentTitle() . '.',
            ];
        }

        $nomorAju = $this->generateNomorAju($input['kode_kantor'] ?? null);
        $input['nomor_aju'] = $nomorAju;
        CeisaReference::syncFromData($input);
        $payload = $this->buildPayload($input);
        $compliance = $this->runCompliance($payload);
        $serialized = CeisaPayloadSerializer::serialize($payload, $this->getJenisDokumen());
        $officialValidation = CeisaPayloadSerializer::validateOfficialSchema($serialized, $this->getJenisDokumen());

        $doc = DB::transaction(function () use ($nomorAju, $input, $payload, $compliance, $officialValidation, $shipment, $arguments) {
            $doc = CeisaDocument::create($this->buildDocumentAttributes($nomorAju, $input, $payload, $compliance, $officialValidation, 'DRAFT'));

            if ($shipment && !$shipment->ceisa_document_id) {
                $shipment->update([
                    'ceisa_document_id' => $doc->id,
                    'status_tahap' => 'DRAFT_REVIEW',
                ]);
            }

            app(CeisaDocumentService::class)->recordVersionSnapshot(
                $doc,
                'MCP_CREATE',
                (string) ($arguments['reason'] ?? 'Pembuatan draft ' . $this->getDocumentTitle() . ' melalui MCP Tool.'),
                null,
                'DRAFT',
                null,
                null
            );

            AuditLog::record(
                'MCP_CREATE_' . $this->getDeclarationTypeCode(),
                CeisaDocument::class,
                $doc->id,
                null,
                ['nomor_aju' => $nomorAju, 'jenis_dokumen' => $this->getJenisDokumen()],
                auth()->id()
            );

            return $doc;
        });

        if ($shipment) {
            try {
                app(ShipmentWorkflowService::class)->syncShipmentFromCeisaDocument($doc->fresh(), $shipment->fresh(), true);
            } catch (\Throwable) {
            }
        }

        return [
            'success' => true,
            'message' => 'Draft ' . $this->getDocumentTitle() . " ({$doc->nomor_aju}) berhasil dibuat via MCP.",
            'extraction_mode' => $extractionMode,
            'document_id' => $doc->id,
            'nomor_aju' => $doc->nomor_aju,
            'status' => $doc->status,
            'total_nilai' => (float) $doc->total_nilai,
            'total_nilai_idr' => (float) $doc->total_nilai_idr,
            'total_billing' => (float) $doc->total_billing,
            'total_barang' => (int) $doc->total_barang,
            'compliance' => $compliance,
            'official_schema_validation' => $officialValidation,
        ];
    }

    protected function handleUpdate(array $arguments): array
    {
        $doc = $this->resolveDocument($arguments);
        if (!$doc) {
            return ['success' => false, 'error' => 'Dokumen ' . $this->getDocumentTitle() . ' tidak ditemukan.'];
        }
        if (!$doc->canEditData()) {
            return ['success' => false, 'error' => 'Dokumen telah terbit Kode Billing / SPPB / NPE resmi dan terkunci permanen.'];
        }

        $patch = is_array($arguments['data'] ?? null)
            ? $arguments['data']
            : (is_array($arguments['payload'] ?? null) ? $arguments['payload'] : []);
        if (empty($patch)) {
            $metaKeys = [
                'action', 'document_id', 'nomor_aju', 'shipment_id', 'client_id',
                'reason', 'use_ai', 'ai_model', 'idempotency_key', 'data', 'payload',
            ];
            foreach ($arguments as $k => $v) {
                if (!in_array((string) $k, $metaKeys, true)) {
                    $patch[$k] = $v;
                }
            }
        }
        if (empty($patch)) {
            return ['success' => false, 'error' => 'Parameter data wajib diisi untuk memperbarui dokumen ' . $this->getDocumentTitle() . '.'];
        }

        $patch = $this->normalizePatchPayload($patch);

        $existingInput = $this->extractBuildInputFromDocument($doc);
        $mergedRaw = array_merge($existingInput, $patch);

        // Sinkronisasi shorthand dokumen pelengkap pabean (Invoice, B/L, Packing List, Form E / SKA 861)
        if (!array_key_exists('dokumen', $patch) && is_array($mergedRaw['dokumen'] ?? null)) {
            $shorthandDocs = [
                '380' => ['no' => 'invoice_no', 'date' => 'invoice_date', 'matchCodes' => ['380']],
                (($mergedRaw['cara_angkut'] ?? '1') === '4' ? '740' : '705') => [
                    'no' => 'bl_no',
                    'date' => 'bl_date',
                    'matchCodes' => ['704', '705', '740', '741'],
                ],
                '217' => ['no' => 'pl_no', 'date' => 'pl_date', 'matchCodes' => ['217']],
                '861' => ['no' => 'form_e_no', 'date' => 'form_e_date', 'matchCodes' => ['861', '860', '862', '864', '865']],
            ];
            $dokRows = $mergedRaw['dokumen'];
            foreach ($shorthandDocs as $kode => $meta) {
                $kodeStr = (string) $kode;
                $noKey = $meta['no'];
                $dateKey = $meta['date'];
                if (!array_key_exists($noKey, $patch) && !array_key_exists($dateKey, $patch)) {
                    continue;
                }
                $foundIdx = null;
                foreach ($dokRows as $idx => $dr) {
                    $drCode = (string) ($dr['kodeDokumen'] ?? ($dr['kode_dokumen'] ?? ''));
                    if ($drCode === $kodeStr || in_array($drCode, $meta['matchCodes'], true)) {
                        $foundIdx = $idx;
                        break;
                    }
                }
                if ($foundIdx !== null) {
                    if (array_key_exists($noKey, $patch) && $patch[$noKey] !== null && $patch[$noKey] !== '') {
                        $dokRows[$foundIdx]['nomorDokumen'] = trim((string) $patch[$noKey]);
                    }
                    if (array_key_exists($dateKey, $patch) && $patch[$dateKey] !== null && $patch[$dateKey] !== '') {
                        $dokRows[$foundIdx]['tanggalDokumen'] = (string) $patch[$dateKey];
                    }
                } elseif (!empty($patch[$noKey]) || !empty($patch[$dateKey])) {
                    $dokRows[] = [
                        'seriDokumen' => count($dokRows) + 1,
                        'kodeDokumen' => $kodeStr,
                        'nomorDokumen' => trim((string) ($patch[$noKey] ?? ($kodeStr === '861' ? 'FORM-E' : ''))),
                        'tanggalDokumen' => (string) ($patch[$dateKey] ?? date('Y-m-d')),
                    ];
                }
            }
            $mergedRaw['dokumen'] = array_values($dokRows);
        }

        // Sinkronisasi shorthand nomor_kontainer & kemasan apabila user tidak mengirim kontainer[] / kemasan[] penuh
        if (!array_key_exists('kontainer', $patch) && array_key_exists('nomor_kontainer', $patch)) {
            unset($mergedRaw['kontainer']);
        }
        if (!array_key_exists('kemasan', $patch) && (
            array_key_exists('jumlah_kemasan', $patch)
            || array_key_exists('kode_kemasan', $patch)
            || array_key_exists('merek_kemasan', $patch)
        )) {
            if (is_array($mergedRaw['kemasan'] ?? null) && count($mergedRaw['kemasan']) <= 1) {
                unset($mergedRaw['kemasan']);
            } elseif (!empty($mergedRaw['kemasan'][0]) && is_array($mergedRaw['kemasan'][0])) {
                if (array_key_exists('jumlah_kemasan', $patch)) {
                    $mergedRaw['kemasan'][0]['jumlahKemasan'] = (int) $patch['jumlah_kemasan'];
                }
                if (array_key_exists('kode_kemasan', $patch)) {
                    $mergedRaw['kemasan'][0]['kodeJenisKemasan'] = (string) $patch['kode_kemasan'];
                }
                if (array_key_exists('merek_kemasan', $patch)) {
                    $mergedRaw['kemasan'][0]['merkKemasan'] = (string) $patch['merek_kemasan'];
                }
            }
        }

        if (isset($patch['barang'])) {
            if (!array_key_exists('fob', $patch) && !array_key_exists('cif', $patch)) {
                $mergedRaw['fob'] = 0;
            }
            if (!array_key_exists('netto', $patch)) {
                $mergedRaw['netto'] = 0;
            }
            if (!array_key_exists('bruto', $patch)) {
                $mergedRaw['bruto'] = 0;
            }
        }

        $costChanged = array_key_exists('fob', $patch)
            || array_key_exists('freight', $patch)
            || array_key_exists('asuransi', $patch)
            || array_key_exists('biaya_tambahan', $patch)
            || array_key_exists('biaya_pengurang', $patch)
            || array_key_exists('barang', $patch);
        if ($costChanged && !array_key_exists('cif', $patch)) {
            unset($mergedRaw['cif']);
        }

        $saved = $this->persistUpdatedDocument(
            $doc,
            $mergedRaw,
            'MCP_UPDATE',
            (string) ($arguments['reason'] ?? 'Pembaruan data ' . $this->getDocumentTitle() . ' melalui MCP Tool.'),
            'MCP_UPDATE_' . $this->getDeclarationTypeCode()
        );

        return [
            'success' => true,
            'message' => 'Dokumen ' . $this->getDocumentTitle() . " ({$saved['doc']->nomor_aju}) berhasil diperbarui via MCP.",
            'document_id' => $saved['doc']->id,
            'nomor_aju' => $saved['doc']->nomor_aju,
            'kode_valuta' => $saved['doc']->kode_valuta,
            'ndbm_kurs' => (float) $saved['doc']->ndbm_kurs,
            'version_number' => (int) $saved['doc']->version_number,
            'total_nilai' => (float) $saved['doc']->total_nilai,
            'total_nilai_idr' => (float) $saved['doc']->total_nilai_idr,
            'total_billing' => (float) $saved['doc']->total_billing,
            'total_barang' => (int) $saved['doc']->total_barang,
            'compliance' => $saved['compliance'],
            'official_schema_validation' => $saved['official_schema_validation'],
        ];
    }

    /**
     * @param  array<string, mixed>  $mergedRaw
     * @return array{doc:CeisaDocument,compliance:array<string,mixed>,official_schema_validation:array<string,mixed>}
     */
    protected function persistUpdatedDocument(
        CeisaDocument $doc,
        array $mergedRaw,
        string $changeType,
        string $reason,
        string $auditAction
    ): array {
        $mergedRaw['nomor_aju'] = $doc->nomor_aju;
        $input = $this->normalizeBuildInput($mergedRaw, $doc, $doc->shipment);

        try {
            CeisaReference::syncFromData($input);
        } catch (\Throwable) {
        }
        $payload = $this->buildPayload($input);
        $compliance = $this->runCompliance($payload);
        $serialized = CeisaPayloadSerializer::serialize($payload, $this->getJenisDokumen());
        $officialValidation = CeisaPayloadSerializer::validateOfficialSchema($serialized, $this->getJenisDokumen());

        DB::transaction(function () use ($doc, $input, $payload, $compliance, $officialValidation, $changeType, $reason, $auditAction) {
            $docService = app(CeisaDocumentService::class);
            $docService->recordVersionSnapshot(
                $doc,
                $changeType,
                $reason,
                $doc->status,
                $doc->status
            );

            $attrs = $this->buildDocumentAttributes($doc->nomor_aju, $input, $payload, $compliance, $officialValidation, (string) $doc->status);
            unset($attrs['nomor_aju'], $attrs['jenis_dokumen']);
            $attrs['version_number'] = max(1, ((int) $doc->version_number) + 1);
            $doc->update($attrs);

            AuditLog::record(
                $auditAction,
                CeisaDocument::class,
                $doc->id,
                null,
                ['nomor_aju' => $doc->nomor_aju, 'version' => $attrs['version_number'], 'change_type' => $changeType],
                auth()->id()
            );
        });

        $doc->refresh();

        $linkedShipment = $doc->shipment ?? Shipment::withoutGlobalScope('client_access')->where('ceisa_document_id', $doc->id)->first();
        if ($linkedShipment) {
            try {
                app(ShipmentWorkflowService::class)->syncShipmentFromCeisaDocument($doc, $linkedShipment, true);
            } catch (\Throwable) {
            }
        }

        return [
            'doc' => $doc,
            'compliance' => $compliance,
            'official_schema_validation' => $officialValidation,
        ];
    }

    protected function handleUpsertItem(array $arguments): array
    {
        $doc = $this->resolveDocument($arguments);
        if (!$doc) {
            return ['success' => false, 'error' => 'Dokumen ' . $this->getDocumentTitle() . ' tidak ditemukan.'];
        }
        if (!$doc->canEditData()) {
            return ['success' => false, 'error' => 'Dokumen telah terbit Kode Billing / SPPB / NPE resmi dan terkunci permanen.'];
        }

        $rawItem = is_array($arguments['item'] ?? null)
            ? $arguments['item']
            : (is_array($arguments['data'] ?? null) ? $arguments['data'] : []);
        if (empty($rawItem)) {
            return ['success' => false, 'error' => 'Parameter item wajib diisi untuk action=upsert_item.'];
        }

        $seriArg = $arguments['seri_barang']
            ?? $arguments['seriBarang']
            ?? $rawItem['seri_barang']
            ?? $rawItem['seriBarang']
            ?? null;
        $seriArg = $seriArg !== null ? (int) $seriArg : null;

        $itemData = $this->normalizeItemPatch($rawItem);
        unset($itemData['seri_barang'], $itemData['seriBarang']);

        $existingInput = $this->extractBuildInputFromDocument($doc);
        $barang = is_array($existingInput['barang'] ?? null) ? array_values($existingInput['barang']) : [];
        $targetIdx = ($seriArg !== null && $seriArg >= 1 && isset($barang[$seriArg - 1])) ? ($seriArg - 1) : null;

        $mergedItem = $targetIdx !== null ? array_merge($barang[$targetIdx], $itemData) : $itemData;
        if (array_key_exists('cif', $itemData) && !array_key_exists('fob', $itemData)) {
            $mergedItem['fob'] = (float) $itemData['cif'];
        } elseif (array_key_exists('fob', $itemData) && !array_key_exists('cif', $itemData)) {
            unset($mergedItem['cif']);
        }
        $autoMatchHs = array_key_exists('auto_match_hs', $arguments) ? (bool) $arguments['auto_match_hs'] : true;
        $forceMatchHs = (bool) ($arguments['force_match_hs'] ?? false);
        $rawHs = preg_replace('/[^0-9]/', '', (string) ($mergedItem['hs_code'] ?? ($mergedItem['kode_hs'] ?? ($mergedItem['pos_tarif'] ?? ''))));
        $hsMatchMeta = null;

        if (($rawHs === '' && $autoMatchHs) || $forceMatchHs) {
            $clientId = $this->resolveClientIdForMatching($arguments, $doc);
            $clientDict = $this->loadClientHsDictionary($clientId);
            $rawUseAi = $arguments['use_ai'] ?? 'auto';
            $aiModel = !empty($arguments['ai_model']) ? (string) $arguments['ai_model'] : null;
            $match = $this->matchSingleProductHs($mergedItem, $clientDict, $rawUseAi, $aiModel);
            if (!empty($match['error'])) {
                return ['success' => false, 'error' => $match['error']];
            }
            $hsMatchMeta = $match;
            if (!empty($match['matched_hs_8digit'])) {
                $mergedItem['hs_code'] = $match['matched_hs_8digit'];
                if ($this->isExport()) {
                    $mergedItem['tarif_bk'] = $mergedItem['tarif_bk'] ?? ($match['bk'] ?? 0.0);
                } else {
                    $mergedItem['tarif_bm'] = $mergedItem['tarif_bm'] ?? ($match['bm'] ?? 0.0);
                    $mergedItem['tarif_ppn'] = $mergedItem['tarif_ppn'] ?? ($match['ppn'] ?? 11.0);
                    $mergedItem['tarif_pph'] = $mergedItem['tarif_pph'] ?? ($match['pph'] ?? 2.5);
                }
                $mergedItem['pernyataan_lartas'] = !empty($match['has_lartas']) ? 'Y' : 'T';
            }
        }

        if ($targetIdx !== null) {
            $barang[$targetIdx] = $mergedItem;
            $operation = 'UPDATED';
            $resultingSeri = $targetIdx + 1;
        } else {
            $barang[] = $mergedItem;
            $operation = 'ADDED';
            $resultingSeri = count($barang);
        }

        $existingInput['barang'] = $barang;
        $existingInput['fob'] = 0;
        $existingInput['netto'] = 0;
        $existingInput['bruto'] = 0;
        unset($existingInput['cif']);

        $saved = $this->persistUpdatedDocument(
            $doc,
            $existingInput,
            'MCP_UPSERT_ITEM',
            (string) ($arguments['reason'] ?? "Item seri {$resultingSeri} ({$operation}) melalui MCP Tool."),
            'MCP_UPSERT_ITEM_' . $this->getDeclarationTypeCode()
        );

        return [
            'success' => true,
            'operation' => $operation,
            'seri_barang' => $resultingSeri,
            'document_id' => $saved['doc']->id,
            'nomor_aju' => $saved['doc']->nomor_aju,
            'version_number' => (int) $saved['doc']->version_number,
            'total_barang' => (int) $saved['doc']->total_barang,
            'total_nilai' => (float) $saved['doc']->total_nilai,
            'total_billing' => (float) $saved['doc']->total_billing,
            'hs_match' => $hsMatchMeta,
            'item' => $saved['doc']->raw_payload['barang'][$resultingSeri - 1] ?? null,
        ];
    }

    protected function handleRemoveItem(array $arguments): array
    {
        $doc = $this->resolveDocument($arguments);
        if (!$doc) {
            return ['success' => false, 'error' => 'Dokumen ' . $this->getDocumentTitle() . ' tidak ditemukan.'];
        }
        if (!$doc->canEditData()) {
            return ['success' => false, 'error' => 'Dokumen telah terbit Kode Billing / SPPB / NPE resmi dan terkunci permanen.'];
        }

        $seri = (int) ($arguments['seri_barang'] ?? 0);
        if ($seri < 1) {
            return ['success' => false, 'error' => 'Parameter seri_barang (1-based integer) wajib diisi untuk menghapus barang.'];
        }

        $existingInput = $this->extractBuildInputFromDocument($doc);
        $barang = is_array($existingInput['barang'] ?? null) ? array_values($existingInput['barang']) : [];
        if (!isset($barang[$seri - 1])) {
            return ['success' => false, 'error' => "Item seri_barang {$seri} tidak ditemukan pada dokumen {$doc->nomor_aju}."];
        }
        if (count($barang) <= 1) {
            return ['success' => false, 'error' => 'Minimal 1 rincian barang wajib tersisa pada dokumen ' . $this->getDocumentTitle() . '.'];
        }

        $removed = $barang[$seri - 1];
        unset($barang[$seri - 1]);
        $existingInput['barang'] = array_values($barang);
        $existingInput['fob'] = 0;
        $existingInput['netto'] = 0;
        $existingInput['bruto'] = 0;

        $saved = $this->persistUpdatedDocument(
            $doc,
            $existingInput,
            'MCP_REMOVE_ITEM',
            (string) ($arguments['reason'] ?? "Hapus item seri {$seri} (" . ($removed['uraian'] ?? '') . ') melalui MCP Tool.'),
            'MCP_REMOVE_ITEM_' . $this->getDeclarationTypeCode()
        );

        return [
            'success' => true,
            'message' => "Item seri {$seri} berhasil dihapus dari " . $this->getDocumentTitle() . " ({$saved['doc']->nomor_aju}).",
            'document_id' => $saved['doc']->id,
            'nomor_aju' => $saved['doc']->nomor_aju,
            'version_number' => (int) $saved['doc']->version_number,
            'total_barang' => (int) $saved['doc']->total_barang,
            'total_nilai' => (float) $saved['doc']->total_nilai,
            'total_billing' => (float) $saved['doc']->total_billing,
        ];
    }

    protected function handleMatchHsCodes(array $arguments): array
    {
        $doc = $this->resolveDocument($arguments);
        $productsArg = is_array($arguments['products'] ?? null) ? $arguments['products'] : null;

        if (!$doc && empty($productsArg)) {
            return ['success' => false, 'error' => 'Berikan document_id / nomor_aju / shipment_id atau daftar products[] untuk mencocokkan HS Code.'];
        }

        $apply = (bool) ($arguments['apply'] ?? false);
        $onlyEmpty = (bool) ($arguments['only_empty'] ?? false);
        $saveDict = (bool) ($arguments['save_to_client_dictionary'] ?? false);
        $rawUseAi = $arguments['use_ai'] ?? 'auto';
        $aiModel = !empty($arguments['ai_model']) ? (string) $arguments['ai_model'] : null;

        if ($apply && $doc && !$doc->canEditData()) {
            return ['success' => false, 'error' => 'Dokumen telah terbit Kode Billing / SPPB / NPE resmi dan tidak dapat diubah lagi.'];
        }

        $clientId = $this->resolveClientIdForMatching($arguments, $doc);
        $clientDict = $this->loadClientHsDictionary($clientId);

        $targetSeriFilter = null;
        if (isset($arguments['seri_barang'])) {
            $rawSeri = is_array($arguments['seri_barang']) ? $arguments['seri_barang'] : [$arguments['seri_barang']];
            $targetSeriFilter = array_values(array_filter(array_map('intval', $rawSeri), fn ($s) => $s > 0));
        }

        $existingInput = $doc ? $this->extractBuildInputFromDocument($doc) : null;
        $sourceItems = $doc
            ? (is_array($existingInput['barang'] ?? null) ? array_values($existingInput['barang']) : [])
            : array_values($productsArg ?? []);

        $matches = [];
        $updatedItemsCount = 0;
        $savedDictCount = 0;
        $summaryStats = [
            'total_checked' => 0,
            'missing_filled' => 0,
            'matched_same' => 0,
            'mismatch_suggested' => 0,
            'no_match' => 0,
        ];

        foreach ($sourceItems as $idx => $entry) {
            $seri = $idx + 1;
            if ($targetSeriFilter !== null && !in_array($seri, $targetSeriFilter, true)) {
                continue;
            }

            $itemArr = is_array($entry) ? $entry : ['uraian' => (string) $entry];
            $match = $this->matchSingleProductHs($itemArr, $clientDict, $rawUseAi, $aiModel);
            if (!empty($match['error'])) {
                return ['success' => false, 'error' => $match['error']];
            }

            $currentClean = preg_replace('/[^0-9]/', '', (string) ($itemArr['hs_code'] ?? ($itemArr['kode_hs'] ?? ($itemArr['pos_tarif'] ?? ''))));
            $matchedClean = (string) ($match['matched_hs_8digit'] ?? '');

            if ($matchedClean === '') {
                $status = 'NO_MATCH';
                $summaryStats['no_match']++;
            } elseif (strlen($currentClean) < 8) {
                $status = 'MISSING_HS_FILLED';
                $summaryStats['missing_filled']++;
            } elseif (substr($currentClean, 0, 8) === substr($matchedClean, 0, 8)) {
                $status = 'MATCHED_SAME';
                $summaryStats['matched_same']++;
            } else {
                $status = 'MISMATCH_SUGGESTED';
                $summaryStats['mismatch_suggested']++;
            }
            $summaryStats['total_checked']++;

            $itemApplied = false;
            if ($apply && $doc && $matchedClean !== '' && (!$onlyEmpty || strlen($currentClean) < 8)) {
                $existingInput['barang'][$idx]['hs_code'] = $matchedClean;
                if ($this->isExport()) {
                    $existingInput['barang'][$idx]['tarif_bk'] = (float) ($match['bk'] ?? 0.0);
                } else {
                    $existingInput['barang'][$idx]['tarif_bm'] = (float) ($match['bm'] ?? 0.0);
                    $existingInput['barang'][$idx]['tarif_ppn'] = (float) ($match['ppn'] ?? 11.0);
                    $existingInput['barang'][$idx]['tarif_pph'] = (float) ($match['pph'] ?? 2.5);
                }
                $existingInput['barang'][$idx]['pernyataan_lartas'] = !empty($match['has_lartas']) ? 'Y' : 'T';
                $itemApplied = true;
                $updatedItemsCount++;

                if ($saveDict && $clientId) {
                    $savedDictCount += $this->upsertClientHsDictionaryEntry($clientId, $itemArr, $match);
                }
            }

            $matches[] = [
                'seri_barang' => $seri,
                'uraian' => (string) ($itemArr['uraian'] ?? ($itemArr['uraian_barang'] ?? '')),
                'current_hs_code' => $currentClean !== '' ? $this->formatHsDotted($currentClean) : null,
                'matched_hs_code' => $match['matched_hs_code'],
                'matched_hs_8digit' => $matchedClean !== '' ? $matchedClean : null,
                'status' => $status,
                'applied' => $itemApplied,
                'match_source' => $match['match_source'],
                'confidence_score' => $match['confidence_score'],
                'tarif_bm' => $match['bm'],
                'tarif_ppn' => $match['ppn'],
                'tarif_pph' => $match['pph'],
                'tarif_bk' => $match['bk'],
                'has_lartas' => $match['has_lartas'],
                'lartas_info' => $match['lartas'],
                'required_documents' => $match['required_documents'],
                'ai_warning' => $match['ai_warning'] ?? null,
            ];
        }

        $docMeta = null;
        if ($apply && $doc && $updatedItemsCount > 0) {
            $saved = $this->persistUpdatedDocument(
                $doc,
                $existingInput,
                'MCP_MATCH_HS',
                (string) ($arguments['reason'] ?? "Pencocokan otomatis HS Code <-> Produk ({$updatedItemsCount} item diperbarui) via MCP Tool."),
                'MCP_MATCH_HS_' . $this->getDeclarationTypeCode()
            );
            $doc = $saved['doc'];
            $docMeta = [
                'document_id' => $doc->id,
                'nomor_aju' => $doc->nomor_aju,
                'version_number' => (int) $doc->version_number,
                'total_billing' => (float) $doc->total_billing,
                'compliance' => $saved['compliance'],
                'official_schema_validation' => $saved['official_schema_validation'],
            ];
        }

        return [
            'success' => true,
            'document_id' => $doc?->id,
            'nomor_aju' => $doc?->nomor_aju,
            'document_type' => $this->getDocumentTitle(),
            'client_id' => $clientId,
            'applied' => $apply && $updatedItemsCount > 0,
            'updated_items_count' => $updatedItemsCount,
            'saved_to_client_dictionary_count' => $savedDictCount,
            'summary' => $summaryStats,
            'matches' => $matches,
            'document_update' => $docMeta,
        ];
    }

    protected function resolveClientIdForMatching(array $arguments, ?CeisaDocument $doc = null): ?string
    {
        if (!empty($arguments['client_id'])) {
            return (string) $arguments['client_id'];
        }
        if ($doc?->shipment?->client_id) {
            return (string) $doc->shipment->client_id;
        }
        $npwp = preg_replace('/[^0-9]/', '', (string) ($doc?->npwp_perusahaan_lokal ?? ''));
        if ($npwp !== '') {
            $client = Client::where('npwp', $npwp)->first();
            if ($client) {
                return (string) $client->id;
            }
        }

        return null;
    }

    /**
     * @return \Illuminate\Support\Collection<int, ClientHsCode>
     */
    protected function loadClientHsDictionary(?string $clientId)
    {
        if (!$clientId) {
            return collect();
        }
        try {
            return ClientHsCode::with('hsCode')
                ->where('client_id', $clientId)
                ->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  \Illuminate\Support\Collection<int, ClientHsCode>  $clientDict
     * @return array<string, mixed>
     */
    protected function matchSingleProductHs(array $item, $clientDict, bool|string $rawUseAi = 'auto', ?string $aiModel = null): array
    {
        $uraian = trim((string) ($item['uraian'] ?? ($item['uraian_barang'] ?? ($item['description'] ?? ''))));
        $merk = trim((string) ($item['merk'] ?? ''));
        $spesifikasi = trim((string) ($item['spesifikasi'] ?? ($item['spesifikasiLain'] ?? '')));
        $queryText = trim($uraian . ($merk !== '' && $merk !== '-' && $merk !== 'TANPA MEREK' ? " {$merk}" : '') . ($spesifikasi !== '' && $spesifikasi !== '-' ? " {$spesifikasi}" : ''));
        $direction = $this->isExport() ? 'EKSPORT_BC30' : 'IMPORT_BC20';
        $hsService = app(CeisaHsCodeService::class);

        // 1. Prioritaskan Kamus HS Code Klien jika cocok
        $descLower = mb_strtolower($uraian, 'UTF-8');
        if ($descLower !== '' && $clientDict->isNotEmpty()) {
            foreach ($clientDict as $ch) {
                $dictDesc = mb_strtolower(trim((string) ($ch->uraian_barang_client ?? '')), 'UTF-8');
                $dictClean = preg_replace('/[^0-9]/', '', (string) ($ch->hsCode?->code ?? ''));
                if ($dictDesc !== '' && strlen($dictClean) >= 8 && ($descLower === $dictDesc || str_contains($descLower, $dictDesc) || str_contains($dictDesc, $descLower))) {
                    $tariff = $hsService->getTariffAndLartas($dictClean, false);
                    return [
                        'matched_hs_code' => $this->formatHsDotted($dictClean),
                        'matched_hs_8digit' => substr($dictClean, 0, 8),
                        'match_source' => 'CLIENT_HS_DICTIONARY',
                        'confidence_score' => 1.0,
                        'bm' => (float) ($ch->tarif_bm_persen ?? $ch->hsCode?->duty_bm ?? $tariff['bm'] ?? 0.0),
                        'ppn' => (float) ($ch->tarif_ppn_persen ?? $ch->hsCode?->duty_ppn ?? $tariff['ppn'] ?? 11.0),
                        'pph' => (float) ($ch->tarif_pph_persen ?? $ch->hsCode?->duty_pph ?? $tariff['pph'] ?? 2.5),
                        'bk' => (float) ($tariff['bk'] ?? 0.0),
                        'has_lartas' => (bool) ($ch->hsCode?->has_lartas ?? $tariff['has_lartas'] ?? false),
                        'lartas' => (string) ($ch->catatan_lartas ?: ($ch->hsCode?->lartas_desc ?: ($tariff['lartas'] ?? 'Non-Lartas'))),
                        'required_documents' => $tariff['required_documents'] ?? [],
                    ];
                }
            }
        }

        // 2. Cek apakah menggunakan AI (mode 'true' atau 'auto' saat tersedia)
        $aiWarning = null;
        $modeStr = is_bool($rawUseAi) ? ($rawUseAi ? 'true' : 'false') : strtolower(trim((string) $rawUseAi));
        $forceAi = in_array($modeStr, ['1', 'true', 'yes', 'on'], true);
        $autoAi = $modeStr === 'auto';

        if (($forceAi || $autoAi) && $queryText !== '') {
            /** @var OpenAiCustomsService $aiService */
            $aiService = app(OpenAiCustomsService::class);
            if ($forceAi || $aiService->isAvailable()) {
                try {
                    $aiRes = $aiService->classifyCommodity($queryText, $aiModel, $direction);
                    $aiCode = preg_replace('/[^0-9]/', '', (string) ($aiRes['code'] ?? ''));
                    if (strlen($aiCode) >= 8) {
                        $clean8 = substr($aiCode, 0, 8);
                        $tariff = $hsService->getTariffAndLartas($clean8, false);
                        return [
                            'matched_hs_code' => $this->formatHsDotted($clean8),
                            'matched_hs_8digit' => $clean8,
                            'match_source' => 'AI_HYBRID',
                            'confidence_score' => (float) ($aiRes['confidence_score'] ?? 0.9),
                            'bm' => (float) ($aiRes['bm'] ?? $tariff['bm'] ?? 0.0),
                            'ppn' => (float) ($aiRes['ppn'] ?? $tariff['ppn'] ?? 11.0),
                            'pph' => (float) ($aiRes['pph'] ?? $tariff['pph'] ?? 2.5),
                            'bk' => (float) ($aiRes['bk'] ?? $tariff['bk'] ?? 0.0),
                            'has_lartas' => (bool) ($aiRes['has_lartas'] ?? $tariff['has_lartas'] ?? false),
                            'lartas' => (string) ($aiRes['lartas'] ?? $tariff['lartas'] ?? 'Non-Lartas'),
                            'required_documents' => $aiRes['required_documents'] ?? $tariff['required_documents'] ?? [],
                        ];
                    }
                    if ($forceAi) {
                        return ['error' => "AI tidak dapat menghasilkan pos tarif 8 digit yang valid untuk produk '{$uraian}'."];
                    }
                } catch (\Throwable $e) {
                    if ($forceAi) {
                        return ['error' => 'Gateway AI gagal mencocokkan HS Code: ' . $e->getMessage()];
                    }
                    $aiWarning = 'AI fallback ke Rule Engine: ' . $e->getMessage();
                }
            }
        }

        // 3. Rule Engine Offline BTKI 2022
        $cls = $queryText !== '' ? $hsService->classifyCommodity($queryText, $direction) : [];
        $cleanCode = preg_replace('/[^0-9]/', '', (string) ($cls['code'] ?? ''));
        $clean8 = strlen($cleanCode) >= 8 ? substr($cleanCode, 0, 8) : '';

        return [
            'matched_hs_code' => $clean8 !== '' ? $this->formatHsDotted($clean8) : null,
            'matched_hs_8digit' => $clean8,
            'match_source' => 'RULE_ENGINE_NO_AI',
            'confidence_score' => (float) ($cls['confidence_score'] ?? ($clean8 !== '' ? 0.9 : 0.0)),
            'bm' => (float) ($cls['bm'] ?? 0.0),
            'ppn' => (float) ($cls['ppn'] ?? 11.0),
            'pph' => (float) ($cls['pph'] ?? 2.5),
            'bk' => (float) ($cls['bk'] ?? 0.0),
            'has_lartas' => (bool) ($cls['has_lartas'] ?? false),
            'lartas' => (string) ($cls['lartas'] ?? 'Non-Lartas'),
            'required_documents' => $cls['required_documents'] ?? [],
            'ai_warning' => $aiWarning,
        ];
    }

    protected function formatHsDotted(string $hs): string
    {
        $clean = preg_replace('/[^0-9]/', '', $hs);
        if (strlen($clean) === 8) {
            return substr($clean, 0, 4) . '.' . substr($clean, 4, 2) . '.' . substr($clean, 6, 2);
        }

        return $hs;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $match
     */
    protected function upsertClientHsDictionaryEntry(string $clientId, array $item, array $match): int
    {
        $uraian = trim((string) ($item['uraian'] ?? ($item['uraian_barang'] ?? '')));
        $clean8 = (string) ($match['matched_hs_8digit'] ?? '');
        if ($uraian === '' || strlen($clean8) !== 8) {
            return 0;
        }
        $dotted = $this->formatHsDotted($clean8);
        $hsModel = HsCode::where('code', $dotted)->orWhere('code', $clean8)->first();
        if (!$hsModel) {
            $hsModel = HsCode::create([
                'code' => $dotted,
                'description' => $uraian,
                'duty_bm' => (float) ($match['bm'] ?? 0.0),
                'duty_ppn' => (float) ($match['ppn'] ?? 11.0),
                'duty_pph' => (float) ($match['pph'] ?? 2.5),
                'has_lartas' => (bool) ($match['has_lartas'] ?? false),
                'is_active' => true,
            ]);
        }

        ClientHsCode::updateOrCreate(
            [
                'client_id' => $clientId,
                'uraian_barang_client' => $uraian,
            ],
            [
                'hs_code_id' => $hsModel->id,
                'negara_asal_default' => strtoupper(substr((string) ($item['negara_asal'] ?? ($this->isExport() ? 'ID' : 'CN')), 0, 2)),
                'tarif_bm_persen' => (float) ($match['bm'] ?? 0.0),
                'tarif_ppn_persen' => (float) ($match['ppn'] ?? 11.0),
                'tarif_pph_persen' => (float) ($match['pph'] ?? 2.5),
                'catatan_lartas' => (string) ($match['lartas'] ?? ''),
                'approval_status' => 'PENDING',
                'created_by_user_id' => auth()->id(),
            ]
        );

        return 1;
    }

    protected function handleValidate(array $arguments): array
    {
        $doc = $this->resolveDocument($arguments);
        if (!$doc) {
            return ['success' => false, 'error' => 'Dokumen ' . $this->getDocumentTitle() . ' tidak ditemukan.'];
        }

        $payload = is_array($doc->raw_payload) ? $doc->raw_payload : [];
        $compliance = $this->runCompliance($payload);
        $serialized = CeisaPayloadSerializer::serialize($payload, $this->getJenisDokumen());
        $officialValidation = CeisaPayloadSerializer::validateOfficialSchema($serialized, $this->getJenisDokumen());

        $actor = auth()->user();
        $canPersist = $actor && ($actor->isSuperAdmin() || $actor->hasAnyPermission(['document.edit', 'document.edit_after_ceisa', 'ceisa.submit']));

        $remoteCheck = null;
        if (!empty($arguments['remote_check'])) {
            return [
                'success' => false,
                'blocked' => true,
                'manual_only' => true,
                'error' => 'Pengiriman pre-check skema ke gateway CEISA 4.0 via MCP DINONAKTIFKAN karena pengiriman data ke CEISA wajib dilakukan secara manual oleh operator melalui halaman web GENIE. Gunakan action=validate tanpa remote_check untuk validasi lokal.',
                'document_id' => $doc->id,
                'nomor_aju' => $doc->nomor_aju,
            ];
        } else {
            $isLocalValid = (bool) ($compliance['valid'] ?? false) && (bool) ($officialValidation['valid'] ?? false);
            $isSchemaValid = $isLocalValid;
            if ($canPersist) {
                $doc->update([
                    'is_schema_valid' => $isLocalValid,
                    'schema_validation_message' => $isLocalValid
                        ? 'Validasi skema & kepatuhan lokal lolos (Skor ' . ($compliance['score'] ?? 100) . '%).'
                        : ($compliance['errors'][0]['message'] ?? ($officialValidation['errors'][0]['message'] ?? 'Perlu perbaikan field wajib.')),
                ]);
            }
        }

        return [
            'success' => true,
            'document_id' => $doc->id,
            'nomor_aju' => $doc->nomor_aju,
            'is_schema_valid' => (bool) $isSchemaValid,
            'compliance' => $compliance,
            'official_schema_validation' => $officialValidation,
            'remote_check' => $remoteCheck,
            'lartas_info' => $doc->lartas_info,
        ];
    }

    protected function handleSubmit(array $arguments): array
    {
        $doc = $this->resolveDocument($arguments);
        $manualUrl = $doc
            ? ($this->isExport() ? route('bc30.show', $doc->id) : route('bc20.show', $doc->id))
            : ($this->isExport() ? route('bc30.index') : route('bc20.index'));

        try {
            AuditLog::record(
                'MCP_SUBMIT_BLOCKED_' . $this->getDeclarationTypeCode(),
                CeisaDocument::class,
                $doc?->id,
                null,
                [
                    'nomor_aju' => $doc?->nomor_aju,
                    'reason' => 'MCP CEISA submission is strictly disabled; manual web submission is required.',
                ],
                auth()->id()
            );
        } catch (\Throwable) {
        }

        return [
            'success' => false,
            'blocked' => true,
            'manual_only' => true,
            'error' => 'Pengiriman / submit data ke CEISA 4.0 via MCP DINONAKTIFKAN. MCP hanya diizinkan untuk membuat, mengedit, dan memvalidasi data PIB/PEB secara lokal. Pengiriman ke CEISA wajib dilakukan secara manual oleh operator melalui halaman web GENIE.',
            'document_id' => $doc?->id,
            'nomor_aju' => $doc?->nomor_aju,
            'status' => $doc?->status,
            'manual_url' => $manualUrl,
        ];
    }

    protected function handleSyncStatus(array $arguments): array
    {
        $doc = $this->resolveDocument($arguments);
        if (!$doc) {
            return ['success' => false, 'error' => 'Dokumen ' . $this->getDocumentTitle() . ' tidak ditemukan.'];
        }

        $service = app(CeisaDocumentService::class);
        $statusRes = $service->checkStatus($doc);
        $respRes = $service->fetchResponse($doc);
        $doc->refresh();

        return [
            'success' => (bool) (($statusRes['success'] ?? false) || ($respRes['success'] ?? false)),
            'document_id' => $doc->id,
            'nomor_aju' => $doc->nomor_aju,
            'status' => $doc->status,
            'status_description' => $doc->status_description,
            'jalur' => $doc->jalur,
            'nomor_daftar' => $doc->nomor_daftar,
            'tanggal_daftar' => $doc->tanggal_daftar?->format('Y-m-d'),
            'kode_billing' => $doc->kode_billing,
            'total_billing' => (float) $doc->total_billing,
            'status_billing' => $doc->status_billing,
            'nomor_sppb_npe' => $doc->nomor_sppb_npe,
            'tanggal_sppb_npe' => $doc->tanggal_sppb_npe?->toIso8601String(),
            'last_response' => $doc->last_response,
            'error' => (!($statusRes['success'] ?? false) && !($respRes['success'] ?? false))
                ? ($statusRes['message'] ?? $respRes['message'] ?? 'Gagal sinkronisasi status CEISA.')
                : null,
        ];
    }

    protected function handleReopenDraft(array $arguments): array
    {
        $doc = $this->resolveDocument($arguments);
        if (!$doc) {
            return ['success' => false, 'error' => 'Dokumen ' . $this->getDocumentTitle() . ' tidak ditemukan.'];
        }
        if ($doc->isBillingLocked()) {
            return ['success' => false, 'error' => 'Dokumen tidak dapat dikembalikan ke DRAFT karena Kode Billing / SPPB / NPE resmi telah diterbitkan oleh CEISA DJBC.'];
        }

        $user = auth()->user();
        if ($user && !$user->isSuperAdmin() && !$user->hasRole(['R-OWN', 'R-ADM']) && !$user->hasPermission('document.edit_after_ceisa')) {
            return ['success' => false, 'error' => 'Forbidden: Memerlukan izin document.edit_after_ceisa untuk membuka kembali dokumen ke status DRAFT.'];
        }

        $prevStatus = (string) $doc->status;
        $reason = (string) ($arguments['reason'] ?? 'Dokumen dibuka kembali ke DRAFT via MCP Tool oleh ' . ($user?->name ?? 'MCP Agent'));

        app(CeisaDocumentService::class)->recordVersionSnapshot($doc, 'REOPEN_DRAFT', $reason, $prevStatus, 'DRAFT');

        $doc->update([
            'status' => 'DRAFT',
            'status_description' => $reason . " (Status sebelumnya: {$prevStatus}).",
            'is_schema_valid' => false,
            'schema_validation_message' => 'Status dikembalikan ke DRAFT via MCP. Lakukan validasi ulang sebelum kirim CEISA.',
            'version_number' => max(1, ((int) $doc->version_number) + 1),
        ]);

        CeisaApiLog::create([
            'nomor_aju' => $doc->nomor_aju,
            'endpoint' => '/mcp/' . $this->getDeclarationTypeCode() . '/reopen-draft',
            'method' => 'POST',
            'status_code' => 200,
            'request_header' => ['user_id' => $user?->id],
            'request_body' => ['status_lama' => $prevStatus],
            'response_body' => ['message' => 'Dokumen dikembalikan ke DRAFT via MCP.'],
            'duration_ms' => 0,
            'is_success' => true,
        ]);

        return [
            'success' => true,
            'message' => 'Dokumen ' . $this->getDocumentTitle() . " ({$doc->nomor_aju}) berhasil dikembalikan ke status DRAFT.",
            'document_id' => $doc->id,
            'nomor_aju' => $doc->nomor_aju,
            'status' => 'DRAFT',
            'version_number' => (int) $doc->version_number,
        ];
    }

    protected function handleCloneDraft(array $arguments): array
    {
        $doc = $this->resolveDocument($arguments);
        if (!$doc) {
            return ['success' => false, 'error' => 'Dokumen sumber ' . $this->getDocumentTitle() . ' tidak ditemukan.'];
        }

        $oldPayload = is_array($doc->raw_payload) ? $doc->raw_payload : [];
        $newNomorAju = $this->generateNomorAju($doc->kode_kantor);

        $newPayload = $oldPayload;
        $newPayload['nomorAju'] = $newNomorAju;
        $newPayload['tanggalAju'] = date('Y-m-d');
        $newPayload['tanggalTtd'] = date('Y-m-d');
        if (isset($newPayload['header']) && is_array($newPayload['header'])) {
            $newPayload['header']['nomorAju'] = $newNomorAju;
        }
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
            'jenis_dokumen' => $this->getJenisDokumen(),
            'kode_kantor' => $doc->kode_kantor,
            'nama_kantor' => $doc->nama_kantor,
            'status' => 'DRAFT',
            'status_description' => "Draft hasil clone via MCP dari Nomor Aju {$doc->nomor_aju}.",
            'kode_valuta' => $doc->kode_valuta,
            'ndbm_kurs' => $doc->ndbm_kurs,
            'total_nilai' => $doc->total_nilai,
            'total_nilai_idr' => $doc->total_nilai_idr,
            'total_bruto' => $doc->total_bruto,
            'total_netto' => $doc->total_netto,
            'total_kemasan' => $doc->total_kemasan,
            'total_kontainer' => $doc->total_kontainer,
            'total_barang' => $doc->total_barang,
            'total_billing' => $doc->total_billing,
            'nama_perusahaan_lokal' => $doc->nama_perusahaan_lokal,
            'npwp_perusahaan_lokal' => $doc->npwp_perusahaan_lokal,
            'nama_mitra_luar_negeri' => $doc->nama_mitra_luar_negeri,
            'negara_mitra_luar_negeri' => $doc->negara_mitra_luar_negeri,
            'kode_tps' => $doc->kode_tps,
            'pic_pembuat' => $doc->pic_pembuat,
            'telepon_pembuat' => $doc->telepon_pembuat,
            'lokasi_siap_periksa' => $doc->lokasi_siap_periksa,
            'tanggal_periksa' => $doc->tanggal_periksa,
            'bank_kode' => $doc->bank_kode,
            'bank_nama' => $doc->bank_nama,
            'raw_payload' => $newPayload,
            'is_schema_valid' => false,
            'schema_validation_message' => 'Draft hasil clone MCP - perbarui B/L, Invoice & validasi sebelum submit.',
        ]);

        AuditLog::record(
            'MCP_CLONE_' . $this->getDeclarationTypeCode(),
            CeisaDocument::class,
            $cloned->id,
            ['source_nomor_aju' => $doc->nomor_aju],
            ['nomor_aju' => $cloned->nomor_aju],
            auth()->id()
        );

        return [
            'success' => true,
            'message' => 'Draft ' . $this->getDocumentTitle() . " berhasil digandakan menjadi {$newNomorAju}.",
            'source_nomor_aju' => $doc->nomor_aju,
            'document_id' => $cloned->id,
            'nomor_aju' => $cloned->nomor_aju,
            'status' => $cloned->status,
        ];
    }

    protected function handleDeleteDraft(array $arguments): array
    {
        $doc = $this->resolveDocument($arguments);
        if (!$doc) {
            return ['success' => false, 'error' => 'Dokumen ' . $this->getDocumentTitle() . ' tidak ditemukan.'];
        }
        if (!$doc->isDraftDeletable()) {
            return ['success' => false, 'error' => 'Dokumen tidak dapat dihapus karena sudah terbit Nomor Daftar / Kode Billing / SPPB / NPE resmi.'];
        }

        $docId = $doc->id;
        $nomorAju = $doc->nomor_aju;

        DB::transaction(function () use ($doc, $docId, $nomorAju) {
            Shipment::where('ceisa_document_id', $docId)->update(['ceisa_document_id' => null]);
            $doc->delete();
            AuditLog::record(
                'MCP_DELETE_' . $this->getDeclarationTypeCode(),
                CeisaDocument::class,
                $docId,
                ['nomor_aju' => $nomorAju],
                ['deleted_at' => now()->toIso8601String()],
                auth()->id()
            );
        });

        return [
            'success' => true,
            'message' => 'Draft ' . $this->getDocumentTitle() . " ({$nomorAju}) berhasil dihapus sementara (soft delete).",
            'document_id' => $docId,
            'nomor_aju' => $nomorAju,
        ];
    }

    /**
     * Ekstrak berkas base64 / raw_text menjadi kerangka input buildPayload (default Tanpa AI / 'auto').
     *
     * @return array<string, mixed>
     */
    protected function extractInputFromDocumentArguments(array $arguments, ?Shipment $shipment = null): array
    {
        $extractionService = app(DocumentExtractionService::class);
        $direction = $this->isExport() ? 'EXPORT' : 'IMPORT';
        $rawUseAi = $arguments['use_ai'] ?? 'auto';
        $aiModel = !empty($arguments['ai_model']) ? (string) $arguments['ai_model'] : null;
        $clientId = $shipment?->client_id ?? ($arguments['client_id'] ?? null);
        $forceAi = $rawUseAi === true || in_array(strtolower(trim((string) $rawUseAi)), ['1', 'true', 'yes', 'on'], true);

        if (!empty($arguments['file_base64'])) {
            $base64 = (string) $arguments['file_base64'];
            if (str_contains($base64, ',') && str_starts_with($base64, 'data:')) {
                $base64 = substr($base64, strpos($base64, ',') + 1);
            }
            $decoded = base64_decode($base64, true);
            if ($decoded === false || $decoded === '') {
                return ['success' => false, 'error' => 'Konten file_base64 tidak valid atau kosong.'];
            }
            if (strlen($decoded) > 20 * 1024 * 1024) {
                return ['success' => false, 'error' => 'Ukuran file melebihi batas maksimal 20MB.'];
            }
            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string) ($arguments['file_name'] ?? 'document.pdf')));
            $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
            $validation = DocumentUploadGuard::validateBytes($ext, $decoded);
            if (!$validation['ok']) {
                return ['success' => false, 'error' => $validation['message']];
            }

            $tmpDir = rtrim(realpath(sys_get_temp_dir()) ?: sys_get_temp_dir(), "\\/");
            $tmpPath = $tmpDir . DIRECTORY_SEPARATOR . uniqid('mcp_bc_', true) . '_' . $safeName;
            file_put_contents($tmpPath, $decoded);

            try {
                if ($ext === 'xlsx' && !DocumentUploadGuard::isValidOoxmlFile($tmpPath)) {
                    return ['success' => false, 'error' => 'Konten file bukan dokumen OOXML (.xlsx) yang valid.'];
                }
                $uploadedFile = new UploadedFile($tmpPath, $safeName, $validation['mime'], null, true);
                $extracted = $extractionService->extractFromDocumentsAuto(
                    ['bundle_files' => [$uploadedFile]],
                    $clientId ? (string) $clientId : null,
                    $aiModel,
                    $rawUseAi,
                    $direction
                );

                return [
                    'success' => true,
                    'extraction_mode' => $extracted['extraction_mode'] ?? 'RULE_ENGINE_NO_AI',
                    'build_input' => $this->mapExtractedResultToBuildInput($extracted),
                ];
            } finally {
                @unlink($tmpPath);
            }
        }

        $rawText = trim((string) ($arguments['raw_text'] ?? ''));
        if ($rawText === '') {
            return ['success' => false, 'error' => 'Teks dokumen kosong.'];
        }

        $summary = $extractionService->extractSingleDocumentSummary($rawText, null, $this->isExport(), $clientId ? (string) $clientId : null);
        $items = $summary['items'] ?? [];
        if ($forceAi) {
            $plParsed = $extractionService->parsePackingListText(
                $rawText,
                $this->isExport() ? 'EKSPORT_BC30' : 'IMPORT_BC20',
                $aiModel,
                true
            );
            if (!($plParsed['success'] ?? false)) {
                return [
                    'success' => false,
                    'error' => $plParsed['message'] ?? $plParsed['error'] ?? 'Ekstraksi AI gagal pada mode paksa AI (use_ai=true).',
                ];
            }
            if (!empty($plParsed['items'])) {
                $items = $plParsed['items'];
            }
            $summary['extraction_mode'] = $plParsed['extraction_mode'] ?? 'AI_LLM_EXTRACTED';
        } elseif (empty($items)) {
            $plParsed = $extractionService->parsePackingListText(
                $rawText,
                $this->isExport() ? 'EKSPORT_BC30' : 'IMPORT_BC20',
                $aiModel,
                $rawUseAi
            );
            if (!empty($plParsed['success']) && !empty($plParsed['items'])) {
                $items = $plParsed['items'];
                $summary['extraction_mode'] = $plParsed['extraction_mode'] ?? 'RULE_ENGINE_NO_AI';
            }
        } elseif (strtolower(trim((string) $rawUseAi)) === 'auto' && $extractionService->isAiServiceAvailable()) {
            $plParsed = $extractionService->parsePackingListText(
                $rawText,
                $this->isExport() ? 'EKSPORT_BC30' : 'IMPORT_BC20',
                $aiModel,
                'auto'
            );
            if (!empty($plParsed['success']) && !empty($plParsed['items'])) {
                $items = $plParsed['items'];
                $summary['extraction_mode'] = $plParsed['extraction_mode'] ?? 'AI_LLM_EXTRACTED';
            }
        }

        return [
            'success' => true,
            'extraction_mode' => $summary['extraction_mode'] ?? 'RULE_ENGINE_NO_AI',
            'build_input' => $this->mapExtractedResultToBuildInput([
                'bl_number' => $summary['bl_number'] ?? null,
                'invoice_number' => $summary['invoice_number'] ?? null,
                'invoice_date' => $summary['invoice_date'] ?? null,
                'port_of_loading' => $summary['pol_code'] ?? null,
                'port_of_discharge' => $summary['pod_code'] ?? null,
                'nomor_kontainer' => $summary['nomor_kontainer'] ?? null,
                'client_name' => $summary['importer_name'] ?? null,
                'client_npwp' => $summary['importer_npwp'] ?? null,
                'exporter_name' => $summary['exporter_name'] ?? null,
                'exporter_country' => $summary['exporter_country'] ?? null,
                'currency' => $summary['currency'] ?? 'USD',
                'total_fob' => $summary['total_value'] ?? 0,
                'total_cif' => $summary['total_value'] ?? 0,
                'total_bruto' => $summary['total_bruto'] ?? 0,
                'total_netto' => $summary['total_netto'] ?? 0,
                'total_kemasan' => $summary['total_kemasan'] ?? 1,
                'items' => $items,
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $extracted
     * @return array<string, mixed>
     */
    protected function mapExtractedResultToBuildInput(array $extracted): array
    {
        $mappedItems = [];
        foreach (($extracted['items'] ?? []) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $mappedItems[] = [
                'hs_code' => $it['kode_hs'] ?? ($it['hs_code'] ?? ''),
                'uraian' => $it['uraian_barang'] ?? ($it['description'] ?? 'COMMODITY'),
                'jumlah' => (float) ($it['jumlah_satuan'] ?? $it['quantity'] ?? 1),
                'satuan' => $it['satuan_barang'] ?? ($it['satuan_cipl'] ?? 'PCE'),
                'satuan_cipl' => $it['satuan_cipl'] ?? null,
                'jumlah_kemasan' => (int) ($it['jumlah_kemasan'] ?? 1),
                'jenis_kemasan' => $it['jenis_kemasan'] ?? 'PK',
                'netto' => (float) ($it['berat_netto'] ?? 0),
                'bruto' => (float) ($it['berat_bruto'] ?? 0),
                'fob' => (float) ($it['nilai_fob'] ?? 0),
                'tarif_bm' => (float) ($it['tarif_bm_persen'] ?? 0),
                'tarif_ppn' => (float) ($it['tarif_ppn_persen'] ?? 11),
                'tarif_pph' => (float) ($it['tarif_pph_persen'] ?? 2.5),
                'negara_asal' => $it['negara_asal'] ?? ($this->isExport() ? 'ID' : 'CN'),
            ];
        }

        $val = (float) ($extracted['total_cif'] ?? $extracted['total_fob'] ?? 0);
        $fob = (float) ($extracted['total_fob'] ?? $val);
        $netto = max(0.01, (float) ($extracted['total_netto'] ?? 0));
        $bruto = max($netto, (float) ($extracted['total_bruto'] ?? $netto));

        $out = [
            'kode_kantor' => $extracted['kode_kantor'] ?? config('ceisa.company.default_kode_kantor', '040300'),
            'kode_valuta' => $extracted['currency'] ?? 'USD',
            'ndbm_kurs' => (float) ($extracted['ndbm_kurs'] ?? 0),
            'fob' => $fob > 0 ? $fob : $val,
            'freight' => (float) ($extracted['freight'] ?? 0),
            'asuransi' => (float) ($extracted['insurance'] ?? 0),
            'cif' => $val > 0 ? $val : $fob,
            'bruto' => $bruto,
            'netto' => $netto,
            'jumlah_kemasan' => max(1, (int) ($extracted['total_kemasan'] ?? 1)),
            'kode_kemasan' => $extracted['jenis_kemasan'] ?? 'PK',
            'merek_kemasan' => $extracted['merk_kemasan'] ?? 'N/M',
            'invoice_no' => $extracted['invoice_number'] ?? ('INV-' . date('Ymd-His')),
            'invoice_date' => $extracted['invoice_date'] ?? date('Y-m-d'),
            'bl_no' => $extracted['bl_number'] ?? null,
            'bl_date' => $extracted['bl_date'] ?? null,
            'nama_sarana_pengangkut' => $extracted['vessel_name'] ?? 'VESSEL TBD',
            'nomor_voyage' => $extracted['voyage_number'] ?? 'V.01',
            'pelabuhan_muat' => $extracted['port_of_loading_code'] ?? ($extracted['port_of_loading'] ?? ($this->isExport() ? 'IDTPP' : 'CNSHA')),
            'pelabuhan_bongkar' => $extracted['port_of_discharge_code'] ?? ($extracted['port_of_discharge'] ?? ($this->isExport() ? 'SGSIN' : 'IDTPP')),
            'nomor_kontainer' => $extracted['nomor_kontainer'] ?? null,
            'barang' => $mappedItems,
        ];

        if ($this->isExport()) {
            $out['eksportir_nama'] = $extracted['client_name'] ?? config('ceisa.company.name');
            $out['eksportir_npwp'] = $extracted['client_npwp'] ?? config('ceisa.company.npwp');
            $out['buyer_nama'] = $extracted['exporter_name'] ?? 'OVERSEAS BUYER';
            $out['buyer_negara'] = $extracted['exporter_country'] ?? 'SG';
        } else {
            $out['importir_nama'] = $extracted['client_name'] ?? config('ceisa.company.name');
            $out['importir_npwp'] = $extracted['client_npwp'] ?? config('ceisa.company.npwp');
            $out['supplier_nama'] = $extracted['exporter_name'] ?? 'OVERSEAS SUPPLIER';
            $out['supplier_negara'] = $extracted['exporter_country'] ?? 'CN';
        }

        return $out;
    }

    /**
     * Normalisasi patch payload dari MCP client (camelCase CEISA maupun alias natural) ke key kanonik internal.
     *
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed>
     */
    protected function normalizePatchPayload(array $patch): array
    {
        if (is_array($patch['header'] ?? null)) {
            $headerBlock = $patch['header'];
            unset($patch['header']);
            $patch = array_merge($headerBlock, $patch);
        }

        $out = $patch;

        $headerAliases = [
            'kodeValuta' => 'kode_valuta',
            'valuta' => 'kode_valuta',
            'currency' => 'kode_valuta',
            'nilaiBarang' => 'cif',
            'nilaiIncoterm' => 'cif',
            'nilai_cif' => 'cif',
            'nilaiFob' => 'fob',
            'nilai_fob' => 'fob',
            'biayaTambahan' => 'biaya_tambahan',
            'biayaPengurang' => 'biaya_pengurang',
            'beratBruto' => 'bruto',
            'berat_bruto' => 'bruto',
            'beratNetto' => 'netto',
            'berat_netto' => 'netto',
            'kodeKantor' => 'kode_kantor',
            'kodeKantorEkspor' => 'kode_kantor_ekspor',
            'kodeKantorMuat' => 'kode_kantor_muat',
            'kodeKantorPeriksa' => 'kode_kantor_periksa',
            'kodeJenisEkspor' => 'kode_jenis_ekspor',
            'kodeKategoriEkspor' => 'kode_kategori_ekspor',
            'kodeCaraDagang' => 'kode_cara_dagang',
            'kodeJenisImpor' => 'kode_jenis_impor',
            'kodeJenisProsedur' => 'kode_jenis_prosedur',
            'kodeCaraBayar' => 'kode_cara_bayar',
            'kodeIncoterm' => 'kode_incoterm',
            'kodeAsuransi' => 'kode_asuransi',
            'kodeJenisNilai' => 'kode_jenis_nilai',
            'kodeTps' => 'kode_tps',
            'kodeTutupPu' => 'kode_tutup_pu',
            'kodePelMuat' => 'pelabuhan_muat',
            'kodePelEkspor' => 'pelabuhan_ekspor',
            'kodePelTransit' => 'pelabuhan_transit',
            'kodePelTujuan' => 'pelabuhan_bongkar',
            'kodePelBongkar' => 'pelabuhan_bongkar',
            'tanggalEkspor' => 'tanggal_ekspor',
            'namaPengangkut' => 'nama_sarana_pengangkut',
            'namaSaranaPengangkut' => 'nama_sarana_pengangkut',
            'nomorPengangkut' => 'nomor_voyage',
            'nomorVoyFlight' => 'nomor_voyage',
            'kodeCaraAngkut' => 'cara_angkut',
            'kodeBendera' => 'bendera_kapal',
            'nomorBc11' => 'nomor_bc11',
            'tanggalBc11' => 'tanggal_bc11',
            'posBc11' => 'pos_bc11',
            'pos' => 'pos_bc11',
            'kode_pos_bc11' => 'pos_bc11',
            'subposBc11' => 'subpos_bc11',
            'subsubposBc11' => 'subsubpos_bc11',
            'tanggalTiba' => 'tanggal_tiba',
            'namaTtd' => 'nama_ttd',
            'jabatanTtd' => 'jabatan_ttd',
            'kotaTtd' => 'kota_ttd',
            'tanggalTtd' => 'tanggal_ttd',
            'nomor_form_e' => 'form_e_no',
            'ska_no' => 'form_e_no',
            'tanggal_form_e' => 'form_e_date',
            'ska_date' => 'form_e_date',
        ];

        foreach ($headerAliases as $alias => $canonical) {
            if (array_key_exists($alias, $patch) && !array_key_exists($canonical, $out)) {
                $out[$canonical] = $patch[$alias];
            }
        }

        foreach (['ndbm_kurs', 'ndpbm', 'ndbm', 'kurs', 'nilai_kurs', 'kurs_pajak'] as $kursKey) {
            if (array_key_exists($kursKey, $patch) && $patch[$kursKey] !== null && $patch[$kursKey] !== '') {
                $kursVal = (float) $patch[$kursKey];
                $out['ndbm_kurs'] = $kursVal;
                $out['ndpbm'] = $kursVal;
                break;
            }
        }

        if (!empty($out['dokumen']) && is_array($out['dokumen'])) {
            $out['dokumen'] = array_values(array_map(function ($row, $idx) {
                if (!is_array($row)) {
                    return $row;
                }
                return [
                    'seriDokumen' => (int) ($row['seriDokumen'] ?? ($row['seri_dokumen'] ?? ($idx + 1))),
                    'kodeDokumen' => (string) ($row['kodeDokumen'] ?? ($row['kode_dokumen'] ?? '')),
                    'nomorDokumen' => (string) ($row['nomorDokumen'] ?? ($row['nomor_dokumen'] ?? '')),
                    'tanggalDokumen' => ($row['tanggalDokumen'] ?? ($row['tanggal_dokumen'] ?? null)) ?: null,
                ];
            }, $out['dokumen'], array_keys($out['dokumen'])));
        }

        if (!empty($out['barang']) && is_array($out['barang'])) {
            $out['barang'] = array_values(array_map(
                fn ($row) => is_array($row) ? $this->normalizeItemPatch($row) : $row,
                $out['barang']
            ));
        }

        return $out;
    }

    /**
     * Normalisasi field 1 item barang (camelCase / natural alias -> snake_case internal buildPayload).
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function normalizeItemPatch(array $item): array
    {
        $out = $item;

        $itemAliases = [
            'posTarif' => 'hs_code',
            'pos_tarif' => 'hs_code',
            'kode_hs' => 'hs_code',
            'kode_pos' => 'hs_code',
            'hsCode' => 'hs_code',
            'uraianBarang' => 'uraian',
            'uraian_barang' => 'uraian',
            'nama_barang' => 'uraian',
            'description' => 'uraian',
            'jumlahSatuan' => 'jumlah',
            'jumlah_satuan' => 'jumlah',
            'qty' => 'jumlah',
            'quantity' => 'jumlah',
            'kodeSatuanBarang' => 'satuan',
            'kode_satuan' => 'satuan',
            'satuan_barang' => 'satuan',
            'jumlahKemasan' => 'jumlah_kemasan',
            'kodeJenisKemasan' => 'jenis_kemasan',
            'kode_jenis_kemasan' => 'jenis_kemasan',
            'beratNetto' => 'netto',
            'berat_netto' => 'netto',
            'beratBruto' => 'bruto',
            'berat_bruto' => 'bruto',
            'nilaiFob' => 'fob',
            'nilai_fob' => 'fob',
            'nilaiBarang' => 'fob',
            'nilai_barang' => 'fob',
            'kodeNegaraAsal' => 'negara_asal',
            'kode_negara_asal' => 'negara_asal',
            'tarifBm' => 'tarif_bm',
            'tarifPpn' => 'tarif_ppn',
            'tarifPph' => 'tarif_pph',
            'tarifBk' => 'tarif_bk',
            'kodeFasilitasBm' => 'kode_fasilitas_bm',
            'kodeFasilitasPpn' => 'kode_fasilitas_ppn',
            'kodeFasilitasPph' => 'kode_fasilitas_pph',
            'pernyataanLartas' => 'pernyataan_lartas',
            'spesifikasiLain' => 'spesifikasi',
            'kodeBarang' => 'kode_barang',
            'groupBarang' => 'group',
            'kodeKondisiBarang' => 'kode_kondisi',
            'barangDokumen' => 'barang_dokumen',
        ];

        foreach ($itemAliases as $alias => $canonical) {
            if (array_key_exists($alias, $item) && !array_key_exists($canonical, $out)) {
                $out[$canonical] = $item[$alias];
            }
        }

        return $out;
    }

    /**
     * Lengkapi kurs, klasifikasi HS otomatis item tanpa kode HS, dan konsistensi bobot/nilai sebelum buildPayload().
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeBuildInput(array $data, ?CeisaDocument $existingDoc = null, ?Shipment $shipment = null): array
    {
        $valuta = strtoupper(trim((string) ($data['kode_valuta'] ?? ($data['kodeValuta'] ?? ($existingDoc?->kode_valuta ?? $shipment?->kode_valuta ?? 'USD')))));
        $data['kode_valuta'] = $valuta;

        $kurs = (float) ($data['ndpbm'] ?? ($data['ndbm_kurs'] ?? ($data['kurs'] ?? ($existingDoc?->ndbm_kurs ?? $shipment?->ndbm_kurs ?? 0))));
        if ($kurs <= 0) {
            $kursInfo = app(CeisaKursService::class)->getActiveKurs($valuta);
            $kurs = (float) ($kursInfo['nilai_kurs'] ?? ($valuta === 'IDR' ? 1.0 : 15850.0));
        }
        $data['ndbm_kurs'] = $kurs;
        $data['ndpbm'] = $kurs;
        $data['kode_kantor'] = (string) ($data['kode_kantor'] ?? ($existingDoc?->kode_kantor ?? config('ceisa.company.default_kode_kantor', '040300')));

        if (!empty($data['dokumen']) && is_array($data['dokumen'])) {
            $data['dokumen'] = array_values(array_map(function ($row, $idx) {
                if (!is_array($row)) {
                    return $row;
                }
                return [
                    'seriDokumen' => (int) ($row['seriDokumen'] ?? ($row['seri_dokumen'] ?? ($idx + 1))),
                    'kodeDokumen' => (string) ($row['kodeDokumen'] ?? ($row['kode_dokumen'] ?? '')),
                    'nomorDokumen' => (string) ($row['nomorDokumen'] ?? ($row['nomor_dokumen'] ?? '')),
                    'tanggalDokumen' => ($row['tanggalDokumen'] ?? ($row['tanggal_dokumen'] ?? null)) ?: null,
                ];
            }, $data['dokumen'], array_keys($data['dokumen'])));
        }

        if (empty($data['invoice_no'])) {
            $data['invoice_no'] = 'INV-' . date('Ymd');
        }
        if (empty($data['invoice_date'])) {
            $data['invoice_date'] = date('Y-m-d');
        }

        if ($shipment) {
            $data['bl_no'] = $data['bl_no'] ?? $shipment->nomor_bl_awb;
            $data['nama_sarana_pengangkut'] = $data['nama_sarana_pengangkut'] ?? ($shipment->nama_kapal ?: 'VESSEL TBD');
            $data['nomor_voyage'] = $data['nomor_voyage'] ?? ($shipment->voyage_no ?: 'V.01');
            $data['pelabuhan_muat'] = $data['pelabuhan_muat'] ?? $shipment->pelabuhan_muat;
            $data['pelabuhan_bongkar'] = $data['pelabuhan_bongkar'] ?? $shipment->pelabuhan_bongkar;
            $data['nomor_kontainer'] = $data['nomor_kontainer'] ?? $shipment->nomor_kontainer;
            if ($shipment->client) {
                if ($this->isExport()) {
                    $data['eksportir_nama'] = $data['eksportir_nama'] ?? $shipment->client->name;
                    $data['eksportir_npwp'] = $data['eksportir_npwp'] ?? $shipment->client->npwp;
                    $data['eksportir_alamat'] = $data['eksportir_alamat'] ?? $shipment->client->address;
                } else {
                    $data['importir_nama'] = $data['importir_nama'] ?? $shipment->client->name;
                    $data['importir_npwp'] = $data['importir_npwp'] ?? $shipment->client->npwp;
                    $data['importir_alamat'] = $data['importir_alamat'] ?? $shipment->client->address;
                }
            }
        }

        // Perkaya tiap baris barang (lookup tarif/HS otomatis jika uraian diisi tapi HS kosong)
        $hsService = app(CeisaHsCodeService::class);
        $direction = $this->isExport() ? 'EKSPORT_BC30' : 'IMPORT_BC20';
        $sumFob = 0.0;
        $sumNetto = 0.0;
        $sumBruto = 0.0;
        $normalizedBarang = [];

        foreach (($data['barang'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $uraian = trim((string) ($item['uraian'] ?? ($item['uraian_barang'] ?? '')));
            $rawHs = preg_replace('/[^0-9]/', '', (string) ($item['hs_code'] ?? ($item['kode_hs'] ?? ($item['pos_tarif'] ?? ($item['posTarif'] ?? '')))));
            if ($rawHs === '' && $uraian !== '') {
                $cls = $hsService->classifyCommodity($uraian, $direction);
                $rawHs = preg_replace('/[^0-9]/', '', (string) ($cls['code'] ?? ''));
                if ($rawHs !== '') {
                    $item['hs_code'] = $rawHs;
                    $item['tarif_bm'] = $item['tarif_bm'] ?? ($cls['bm'] ?? 0);
                    $item['tarif_ppn'] = $item['tarif_ppn'] ?? ($cls['ppn'] ?? 11);
                    $item['tarif_pph'] = $item['tarif_pph'] ?? ($cls['pph'] ?? 2.5);
                }
            } elseif (strlen($rawHs) >= 8 && !isset($item['tarif_bm'])) {
                $tariff = $hsService->getTariffAndLartas($rawHs, false);
                if (!empty($tariff['success'])) {
                    $item['tarif_bm'] = $item['tarif_bm'] ?? ($tariff['bm'] ?? 0);
                    $item['tarif_ppn'] = $item['tarif_ppn'] ?? ($tariff['ppn'] ?? 11);
                    $item['tarif_pph'] = $item['tarif_pph'] ?? ($tariff['pph'] ?? 2.5);
                }
            }

            $itemFob = (float) ($item['fob'] ?? ($item['nilai_fob'] ?? ($item['cif'] ?? 0)));
            $item['fob'] = $itemFob;
            $sumFob += $itemFob;
            $itemNetto = (float) ($item['netto'] ?? ($item['berat_netto'] ?? 0));
            $item['netto'] = $itemNetto;
            $sumNetto += $itemNetto;
            $sumBruto += (float) ($item['bruto'] ?? ($item['berat_bruto'] ?? $itemNetto));

            $normalizedBarang[] = $item;
        }
        $data['barang'] = $normalizedBarang;

        if ((float) ($data['fob'] ?? 0) <= 0 && $sumFob > 0) {
            $data['fob'] = round($sumFob, 2);
        }
        if ((float) ($data['netto'] ?? 0) <= 0 && $sumNetto > 0) {
            $data['netto'] = round($sumNetto, 4);
        }
        if ((float) ($data['bruto'] ?? 0) <= 0 && $sumBruto > 0) {
            $data['bruto'] = round($sumBruto, 4);
        }
        if ((float) ($data['bruto'] ?? 0) > 0 && (float) ($data['netto'] ?? 0) > (float) $data['bruto']) {
            $data['bruto'] = $data['netto'];
        }

        // Pastikan multi-kontainer string diparsing menjadi array kontainer jika user mengisi comma-separated string
        if (empty($data['kontainer']) && !empty($data['nomor_kontainer']) && str_contains((string) $data['nomor_kontainer'], ',')) {
            $kontRows = [];
            foreach (array_filter(array_map('trim', explode(',', (string) $data['nomor_kontainer']))) as $kIdx => $kNo) {
                $kontRows[] = [
                    'seriKontainer' => $kIdx + 1,
                    'nomorKontainer' => strtoupper(preg_replace('/\s+/', '', $kNo)),
                    'kodeUkuranKontainer' => (string) ($data['ukuran_kontainer'] ?? '40'),
                    'kodeJenisKontainer' => (string) ($data['tipe_kontainer'] ?? '8'),
                    'kodeTipeKontainer' => '1',
                ];
            }
            if (!empty($kontRows)) {
                $data['kontainer'] = $kontRows;
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractBuildInputFromDocument(CeisaDocument $doc): array
    {
        $p = is_array($doc->raw_payload) ? $doc->raw_payload : [];
        $h = is_array($p['header'] ?? null) ? $p['header'] : [];
        $pengangkut0 = $p['pengangkut'][0] ?? [];
        $kemasan0 = $p['kemasan'][0] ?? [];
        $dokCollection = collect($p['dokumen'] ?? []);
        $invDoc = $dokCollection->firstWhere('kodeDokumen', '380') ?? [];
        $blDoc = $dokCollection->first(fn ($d) => in_array((string) ($d['kodeDokumen'] ?? ''), ['705', '704', '740', '741'], true)) ?? [];
        $plDoc = $dokCollection->firstWhere('kodeDokumen', '217') ?? [];
        $entCollection = collect($p['entitas'] ?? []);
        $isExport = $this->isExport();

        $barang = array_map(function ($b) use ($isExport) {
            $tarifs = collect($b['barangTarif'] ?? []);
            $bmRow = $tarifs->firstWhere('kodeJenisPungutan', 'BM') ?? [];
            $ppnRow = $tarifs->firstWhere('kodeJenisPungutan', 'PPN') ?? [];
            $pphRow = $tarifs->firstWhere('kodeJenisPungutan', 'PPH') ?? [];
            $bkRow = $tarifs->firstWhere('kodeJenisPungutan', 'BK') ?? [];

            $itemOut = [
                'kode_barang' => $b['kodeBarang'] ?? null,
                'group' => $b['groupBarang'] ?? 1,
                'hs_code' => $b['posTarif'] ?? '',
                'uraian' => $b['uraian'] ?? '',
                'merk' => $b['merk'] ?? '-',
                'tipe' => $b['tipe'] ?? '-',
                'ukuran' => $b['ukuran'] ?? '-',
                'spesifikasi' => $b['spesifikasiLain'] ?? '-',
                'kode_kondisi' => $b['kodeKondisiBarang'] ?? '1',
                'satuan' => $b['kodeSatuanBarang'] ?? ($isExport ? 'KGM' : 'PCE'),
                'satuan_cipl' => $b['satuanCipl'] ?? null,
                'jumlah' => $b['jumlahSatuan'] ?? 1,
                'jumlah_kemasan' => $b['jumlahKemasan'] ?? 1,
                'jenis_kemasan' => $b['kodeJenisKemasan'] ?? 'PK',
                'netto' => $b['netto'] ?? 0,
                'bruto' => $b['bruto'] ?? ($b['netto'] ?? 0),
                'volume' => $b['volume'] ?? 0,
                'fob' => $b['fob'] ?? ($b['cif'] ?? 0),
                'freight' => $b['freight'] ?? 0,
                'asuransi' => $b['asuransi'] ?? 0,
                'metode_nilai' => $b['metodePenentuanNilai'] ?? 'Metode 1',
                'tarif_bm' => $bmRow['tarif'] ?? 0,
                'tarif_ppn' => $ppnRow['tarif'] ?? 11,
                'tarif_pph' => $pphRow['tarif'] ?? 2.5,
                'tarif_bk' => $bkRow['tarif'] ?? 0,
                'kode_fasilitas_bm' => $bmRow['kodeFasilitasTarif'] ?? '1',
                'kode_fasilitas_ppn' => $ppnRow['kodeFasilitasTarif'] ?? '1',
                'kode_fasilitas_pph' => $pphRow['kodeFasilitasTarif'] ?? '1',
                'kode_fasilitas_tarif' => $bkRow['kodeFasilitasTarif'] ?? ($b['kodeFasilitasTarif'] ?? '1'),
                'pernyataan_lartas' => ($b['pernyataanLartas'] ?? 'T') === 'Y' ? 'Y' : 'T',
                'negara_asal' => $b['kodeNegaraAsal'] ?? ($isExport ? 'ID' : 'CN'),
                'barang_dokumen' => $b['barangDokumen'] ?? [],
            ];

            if ($isExport) {
                $itemOut['nilai_dana_sawit'] = $b['nilaiDanaSawit'] ?? 0;
                $itemOut['harga_ekspor'] = $b['hargaEkspor'] ?? null;
                $itemOut['harga_patokan'] = $b['hargaPatokan'] ?? 0;
                $itemOut['kode_daerah_asal'] = $b['kodeDaerahAsal'] ?? '3171';
            }

            return $itemOut;
        }, is_array($p['barang'] ?? null) ? $p['barang'] : []);

        $base = [
            'kode_kantor' => $p['kodeKantor'] ?? ($h['kodeKantor'] ?? $doc->kode_kantor),
            'kode_jenis_prosedur' => $p['kodeJenisProsedur'] ?? ($h['kodeJenisProsedur'] ?? '1'),
            'kode_valuta' => $p['kodeValuta'] ?? ($h['kodeValuta'] ?? $doc->kode_valuta),
            'ndbm_kurs' => (float) ($p['ndpbm'] ?? ($h['ndbm'] ?? $doc->ndbm_kurs)),
            'fob' => (float) ($p['fob'] ?? ($h['fob'] ?? 0)),
            'freight' => (float) ($p['freight'] ?? ($h['freight'] ?? 0)),
            'asuransi' => (float) ($p['asuransi'] ?? ($h['asuransi'] ?? 0)),
            'biaya_tambahan' => (float) ($p['biayaTambahan'] ?? 0),
            'biaya_pengurang' => (float) ($p['biayaPengurang'] ?? 0),
            'bruto' => (float) ($p['bruto'] ?? ($h['bruto'] ?? $doc->total_bruto)),
            'netto' => (float) ($p['netto'] ?? ($h['netto'] ?? $doc->total_netto)),
            'volume' => (float) ($p['volume'] ?? 0),
            'pelabuhan_muat' => $p['kodePelMuat'] ?? ($h['kodePelMuat'] ?? ''),
            'pelabuhan_transit' => $p['kodePelTransit'] ?? ($h['kodePelTransit'] ?? null),
            'pelabuhan_bongkar' => $p['kodePelTujuan'] ?? ($h['kodePelTujuan'] ?? ''),
            'nama_sarana_pengangkut' => $pengangkut0['namaPengangkut'] ?? '',
            'nomor_voyage' => $pengangkut0['nomorPengangkut'] ?? '',
            'cara_angkut' => $pengangkut0['kodeCaraAngkut'] ?? ($p['kodeJenisPengangkutan'] ?? '1'),
            'bendera_kapal' => $pengangkut0['kodeBendera'] ?? '',
            'jumlah_kemasan' => (int) ($kemasan0['jumlahKemasan'] ?? ($doc->total_kemasan ?: 1)),
            'kode_kemasan' => $kemasan0['kodeJenisKemasan'] ?? 'PK',
            'merek_kemasan' => $kemasan0['merkKemasan'] ?? 'N/M',
            'kemasan' => $p['kemasan'] ?? [],
            'kontainer' => $p['kontainer'] ?? [],
            'dokumen' => $p['dokumen'] ?? [],
            'invoice_no' => $invDoc['nomorDokumen'] ?? null,
            'invoice_date' => $invDoc['tanggalDokumen'] ?? null,
            'bl_no' => $blDoc['nomorDokumen'] ?? null,
            'bl_date' => $blDoc['tanggalDokumen'] ?? null,
            'pl_no' => $plDoc['nomorDokumen'] ?? null,
            'pl_date' => $plDoc['tanggalDokumen'] ?? null,
            'kode_tps' => $p['kodeTps'] ?? $doc->kode_tps,
            'kode_asuransi' => $p['kodeAsuransi'] ?? null,
            'kode_incoterm' => $p['kodeIncoterm'] ?? null,
            'kode_jenis_nilai' => $p['kodeJenisNilai'] ?? null,
            'kode_cara_bayar' => $p['kodeCaraBayar'] ?? null,
            'nama_ttd' => $p['namaTtd'] ?? null,
            'jabatan_ttd' => $p['jabatanTtd'] ?? null,
            'kota_ttd' => $p['kotaTtd'] ?? null,
            'tanggal_ttd' => $p['tanggalTtd'] ?? null,
            'barang' => $barang,
        ];

        $ppjk = $entCollection->firstWhere('kodeEntitas', '4') ?? [];
        $pemilik = $entCollection->firstWhere('kodeEntitas', '7') ?? [];

        if ($isExport) {
            $exp = $entCollection->firstWhere('kodeEntitas', '2') ?? [];
            $consignee = $entCollection->firstWhere('kodeEntitas', '8') ?? [];
            $buyer = $entCollection->firstWhere('kodeEntitas', '6') ?? $consignee;
            $pkb = $p['kesiapanBarang'][0] ?? [];
            $bank = $p['bankDevisa'][0] ?? [];

            $base['kode_kantor_ekspor'] = $p['kodeKantorEkspor'] ?? $base['kode_kantor'];
            $base['kode_kantor_muat'] = $p['kodeKantorMuat'] ?? $base['kode_kantor'];
            $base['kode_kantor_periksa'] = $p['kodeKantorPeriksa'] ?? $base['kode_kantor'];
            $base['kode_jenis_ekspor'] = $p['kodeJenisEkspor'] ?? '1';
            $base['kode_kategori_ekspor'] = $p['kodeKategoriEkspor'] ?? '1';
            $base['kode_cara_dagang'] = $p['kodeCaraDagang'] ?? '1';
            $base['kode_lokasi'] = $p['kodeLokasi'] ?? '1';
            $base['lokasi_asal'] = $p['lokasiAsal'] ?? '1';
            $base['kode_pembayar'] = $p['kodePembayar'] ?? '1';
            $base['pelabuhan_ekspor'] = $p['kodePelEkspor'] ?? $base['pelabuhan_muat'];
            $base['tanggal_ekspor'] = $p['tanggalEkspor'] ?? null;
            $base['flag_barkir'] = $p['flagBarkir'] ?? 'T';
            $base['flag_curah'] = $p['flagCurah'] ?? '2';
            $base['flag_migas'] = $p['flagMigas'] ?? '2';
            $base['nilai_maklon'] = (float) ($p['nilaiMaklon'] ?? 0);

            $base['eksportir_nama'] = $exp['namaEntitas'] ?? $doc->nama_perusahaan_lokal;
            $base['eksportir_npwp'] = $exp['nomorIdentitas'] ?? $doc->npwp_perusahaan_lokal;
            $base['eksportir_alamat'] = $exp['alamatEntitas'] ?? '';
            $base['eksportir_nib'] = $exp['nibEntitas'] ?? '';
            $base['eksportir_status'] = $exp['kodeStatus'] ?? 'LAINNYA';
            $base['eksportir_jenis_identitas'] = $exp['kodeJenisIdentitas'] ?? null;
            $base['pemilik_nama'] = $pemilik['namaEntitas'] ?? $base['eksportir_nama'];
            $base['pemilik_npwp'] = $pemilik['nomorIdentitas'] ?? $base['eksportir_npwp'];
            $base['pemilik_alamat'] = $pemilik['alamatEntitas'] ?? $base['eksportir_alamat'];
            $base['pemilik_jenis_identitas'] = $pemilik['kodeJenisIdentitas'] ?? null;
            $base['buyer_nama'] = $buyer['namaEntitas'] ?? $doc->nama_mitra_luar_negeri;
            $base['buyer_negara'] = $buyer['kodeNegara'] ?? $doc->negara_mitra_luar_negeri;
            $base['buyer_alamat'] = $buyer['alamatEntitas'] ?? '';
            $base['consignee_nama'] = $consignee['namaEntitas'] ?? $base['buyer_nama'];
            $base['consignee_negara'] = $consignee['kodeNegara'] ?? $base['buyer_negara'];
            $base['consignee_alamat'] = $consignee['alamatEntitas'] ?? $base['buyer_alamat'];
            if (!empty($ppjk)) {
                $base['ppjk_nama'] = $ppjk['namaEntitas'] ?? null;
                $base['ppjk_npwp'] = $ppjk['nomorIdentitas'] ?? null;
                $base['ppjk_alamat'] = $ppjk['alamatEntitas'] ?? null;
            }
            $base['bank_kode'] = $bank['kodeBank'] ?? $doc->bank_kode;
            $base['bank_nama'] = $bank['namaBank'] ?? $doc->bank_nama;
            $base['pic_pembuat'] = $pkb['namaPic'] ?? $doc->pic_pembuat;
            $base['telepon_pembuat'] = $pkb['nomorTelpPic'] ?? $doc->telepon_pembuat;
            $base['lokasi_siap_periksa'] = $pkb['lokasiSiapPeriksa'] ?? $doc->lokasi_siap_periksa;
            $base['alamat_kesiapan'] = $pkb['alamat'] ?? '';
            $base['tanggal_periksa'] = $pkb['tanggalPkb'] ?? ($doc->tanggal_periksa?->format('Y-m-d'));
            $base['waktu_pkb'] = $pkb['waktuSiapPeriksa'] ?? null;
            $base['kode_jenis_barang'] = $pkb['kodeJenisBarang'] ?? '1';
            $base['kode_jenis_gudang'] = $pkb['kodeJenisGudang'] ?? '2';
        } else {
            $imp = $entCollection->firstWhere('kodeEntitas', '1') ?? [];
            $sup = $entCollection->firstWhere('kodeEntitas', '9') ?? [];
            $seller = $entCollection->firstWhere('kodeEntitas', '10') ?? [];
            $pemusatan = $entCollection->firstWhere('kodeEntitas', '11') ?? [];

            $base['kode_jenis_impor'] = $p['kodeJenisImpor'] ?? '1';
            $base['vd'] = (float) ($p['vd'] ?? 0);
            $base['noa_document_id'] = $p['noaDocumentId'] ?? null;
            $base['freight_document_id'] = $p['freightDocumentId'] ?? null;
            $base['kode_tutup_pu'] = $p['kodeTutupPu'] ?? '11';

            $base['importir_nama'] = $imp['namaEntitas'] ?? $doc->nama_perusahaan_lokal;
            $base['importir_npwp'] = $imp['nomorIdentitas'] ?? $doc->npwp_perusahaan_lokal;
            $base['importir_alamat'] = $imp['alamatEntitas'] ?? '';
            $base['importir_nib'] = $imp['nibEntitas'] ?? '';
            $base['importir_api'] = $imp['kodeJenisApi'] ?? '01';
            $base['importir_status'] = $imp['kodeStatus'] ?? 'LAINNYA';
            $base['importir_jenis_identitas'] = $imp['kodeJenisIdentitas'] ?? null;
            $base['pemilik_nama'] = $pemilik['namaEntitas'] ?? $base['importir_nama'];
            $base['pemilik_npwp'] = $pemilik['nomorIdentitas'] ?? $base['importir_npwp'];
            $base['pemilik_alamat'] = $pemilik['alamatEntitas'] ?? $base['importir_alamat'];
            $base['pemilik_jenis_identitas'] = $pemilik['kodeJenisIdentitas'] ?? null;
            $base['kode_afiliasi'] = $pemilik['kodeAfiliasi'] ?? 'TAH';
            $base['supplier_nama'] = $sup['namaEntitas'] ?? $doc->nama_mitra_luar_negeri;
            $base['supplier_negara'] = $sup['kodeNegara'] ?? $doc->negara_mitra_luar_negeri;
            $base['supplier_alamat'] = $sup['alamatEntitas'] ?? '';
            $base['seller_nama'] = $seller['namaEntitas'] ?? $base['supplier_nama'];
            $base['seller_negara'] = $seller['kodeNegara'] ?? $base['supplier_negara'];
            $base['seller_alamat'] = $seller['alamatEntitas'] ?? $base['supplier_alamat'];
            $base['pemusatan_nama'] = $pemusatan['namaEntitas'] ?? $base['importir_nama'];
            $base['pemusatan_npwp'] = $pemusatan['nomorIdentitas'] ?? $base['importir_npwp'];
            $base['pemusatan_alamat'] = $pemusatan['alamatEntitas'] ?? $base['importir_alamat'];
            if (!empty($ppjk)) {
                $base['ppjk_nama'] = $ppjk['namaEntitas'] ?? null;
                $base['ppjk_npwp'] = $ppjk['nomorIdentitas'] ?? null;
                $base['ppjk_alamat'] = $ppjk['alamatEntitas'] ?? null;
                $base['ppjk_jenis_identitas'] = $ppjk['kodeJenisIdentitas'] ?? null;
            }
            $base['nomor_bc11'] = $p['nomorBc11'] ?? $doc->nomor_bc11;
            $base['tanggal_bc11'] = $p['tanggalBc11'] ?? ($doc->tanggal_bc11?->format('Y-m-d'));
            $base['pos_bc11'] = $p['posBc11'] ?? $doc->pos_bc11;
            $base['subpos_bc11'] = $p['subposBc11'] ?? $doc->subpos_bc11;
            $base['subsubpos_bc11'] = $p['subsubposBc11'] ?? null;
            $base['tanggal_tiba'] = $p['tanggalTiba'] ?? ($doc->tanggal_tiba?->format('Y-m-d'));
        }

        return $base;
    }

    protected function generateNomorAju(?string $kodeKantor): string
    {
        return $this->isExport()
            ? DocumentBC30Service::generateNomorAju($kodeKantor)
            : DocumentBC20Service::generateNomorAju($kodeKantor);
    }

    protected function buildPayload(array $input): array
    {
        return $this->isExport()
            ? DocumentBC30Service::buildPayload($input)
            : DocumentBC20Service::buildPayload($input);
    }

    protected function runCompliance(array $payload): array
    {
        return $this->isExport()
            ? DocumentBC30Service::validateCompliance($payload)
            : DocumentBC20Service::validateCompliance($payload);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildDocumentAttributes(
        string $nomorAju,
        array $input,
        array $payload,
        array $compliance,
        array $officialValidation,
        string $status
    ): array {
        $kodeKantor = (string) ($payload['kodeKantor'] ?? ($payload['header']['kodeKantor'] ?? $input['kode_kantor']));
        $kantorName = (CeisaReference::options('kantor_pabean')[$kodeKantor] ?? null)
            ?? config('ceisa.kantor_pabean.' . $kodeKantor, 'Kantor Bea Cukai');
        $totalKemasan = (int) collect($payload['kemasan'] ?? [])->sum('jumlahKemasan') ?: 1;
        $totalKontainer = count($payload['kontainer'] ?? []);
        $isValid = (bool) ($compliance['valid'] ?? false) && (bool) ($officialValidation['valid'] ?? false);

        if ($this->isExport()) {
            $totalNilai = (float) ($payload['header']['fob'] ?? $payload['fob'] ?? 0);
            $totalNilaiIdr = (float) ($payload['header']['fobRupiah'] ?? round($totalNilai * (float) ($input['ndbm_kurs'] ?? 15850)));
            $totalBilling = (float) ($payload['header']['totalPungutanIdr'] ?? 0);
            $mitraNama = (string) ($input['buyer_nama'] ?? '');
            $mitraNegara = strtoupper(substr((string) ($input['buyer_negara'] ?? ''), 0, 2));
            $lokalNama = (string) ($input['eksportir_nama'] ?? config('ceisa.company.name'));
            $lokalNpwp = (string) ($input['eksportir_npwp'] ?? config('ceisa.company.npwp'));
        } else {
            $totalNilai = (float) ($payload['header']['cif'] ?? $payload['cif'] ?? 0);
            $totalNilaiIdr = (float) ($payload['header']['cifRupiah'] ?? round($totalNilai * (float) ($input['ndbm_kurs'] ?? 15850)));
            $totalBilling = (float) ($payload['header']['totalPungutan'] ?? 0);
            $mitraNama = (string) ($input['supplier_nama'] ?? '');
            $mitraNegara = strtoupper(substr((string) ($input['supplier_negara'] ?? ''), 0, 2));
            $lokalNama = (string) ($payload['entitas'][0]['namaEntitas'] ?? ($input['importir_nama'] ?? config('ceisa.company.name')));
            $lokalNpwp = (string) ($payload['entitas'][0]['nomorIdentitas'] ?? ($input['importir_npwp'] ?? config('ceisa.company.npwp')));
        }

        return [
            'nomor_aju' => $nomorAju,
            'jenis_dokumen' => $this->getJenisDokumen(),
            'kode_kantor' => $kodeKantor,
            'nama_kantor' => $kantorName,
            'status' => $status,
            'status_description' => 'Dikelola via MCP Tool (' . $this->getDocumentTitle() . ').',
            'kode_valuta' => strtoupper((string) ($payload['kodeValuta'] ?? $input['kode_valuta'] ?? 'USD')),
            'ndbm_kurs' => (float) ($payload['ndpbm'] ?? $input['ndbm_kurs'] ?? 15850),
            'total_nilai' => $totalNilai,
            'total_nilai_idr' => $totalNilaiIdr,
            'total_bruto' => (float) ($payload['bruto'] ?? $input['bruto'] ?? 0),
            'total_netto' => (float) ($payload['netto'] ?? $input['netto'] ?? 0),
            'total_kemasan' => $totalKemasan,
            'total_kontainer' => $totalKontainer,
            'total_barang' => count($payload['barang'] ?? []),
            'total_billing' => $totalBilling,
            'nama_perusahaan_lokal' => $lokalNama,
            'npwp_perusahaan_lokal' => $lokalNpwp,
            'nama_mitra_luar_negeri' => $mitraNama,
            'negara_mitra_luar_negeri' => $mitraNegara,
            'nomor_bc11' => $this->isExport() ? null : (($input['nomor_bc11'] ?? '') !== '' ? $input['nomor_bc11'] : null),
            'tanggal_bc11' => $this->isExport() ? null : (($input['tanggal_bc11'] ?? '') !== '' ? $input['tanggal_bc11'] : null),
            'pos_bc11' => $this->isExport() ? null : (($input['pos_bc11'] ?? '') !== '' ? $input['pos_bc11'] : null),
            'subpos_bc11' => $this->isExport() ? null : (($input['subpos_bc11'] ?? '') !== '' ? $input['subpos_bc11'] : null),
            'kode_tps' => ($input['kode_tps'] ?? '') !== '' ? $input['kode_tps'] : null,
            'tanggal_tiba' => $this->isExport() ? null : (($input['tanggal_tiba'] ?? '') !== '' ? $input['tanggal_tiba'] : null),
            'pic_pembuat' => $this->isExport() ? ($payload['kesiapanBarang'][0]['namaPic'] ?? ($input['pic_pembuat'] ?? null)) : null,
            'telepon_pembuat' => $this->isExport() ? ($payload['kesiapanBarang'][0]['nomorTelpPic'] ?? ($input['telepon_pembuat'] ?? null)) : null,
            'lokasi_siap_periksa' => $this->isExport() ? ($payload['kesiapanBarang'][0]['lokasiSiapPeriksa'] ?? ($input['lokasi_siap_periksa'] ?? null)) : null,
            'tanggal_periksa' => $this->isExport() ? (($payload['kesiapanBarang'][0]['tanggalPkb'] ?? ($input['tanggal_periksa'] ?? '')) !== '' ? ($payload['kesiapanBarang'][0]['tanggalPkb'] ?? $input['tanggal_periksa']) : null) : null,
            'bank_kode' => $this->isExport() ? ($payload['bankDevisa'][0]['kodeBank'] ?? null) : null,
            'bank_nama' => $this->isExport() ? ($payload['bankDevisa'][0]['namaBank'] ?? null) : null,
            'is_schema_valid' => $isValid,
            'schema_validation_message' => $isValid
                ? 'Validasi kepatuhan & skema lolos (Skor ' . ($compliance['score'] ?? 100) . '%).'
                : ($compliance['errors'][0]['message'] ?? ($officialValidation['errors'][0]['message'] ?? 'Perlu perbaikan field.')),
            'raw_payload' => $payload,
        ];
    }
}
