<?php

namespace App\Services\Ceisa;

use App\Models\AuditLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentEvent;
use App\Models\ShipmentStepLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CeisaDocumentSyncService
{
    protected CeisaDocumentService $documentService;
    protected CeisaClientService $clientService;

    public function __construct(
        CeisaDocumentService $documentService,
        CeisaClientService $clientService
    ) {
        $this->documentService = $documentService;
        $this->clientService = $clientService;
    }

    /**
     * Tarik dan sinkronkan data pabean dari CEISA ke sistem Genie berdasarkan Nomor Aju.
     * Jika shipment belum ada, opsi autoCreateShipment akan membuat shipment baru di Genie.
     */
    public function syncByNomorAju(string $nomorAju, bool $autoCreateShipment = true): array
    {
        $nomorAju = trim($nomorAju);
        
        // 1. Panggil endpoint status & respon resmi CEISA 4.0
        $baseEndpoint = config('ceisa.endpoints.status_dokumen', '/status');
        $endpoint = rtrim($baseEndpoint, '/') . '/' . $nomorAju;
        $response = $this->clientService->send('GET', $endpoint, [], $nomorAju);

        if (!($response['success'] ?? false)) {
            return [
                'success' => false,
                'message' => 'Gagal menarik data dari CEISA: ' . ($response['message'] ?? 'Respon tidak valid.'),
                'nomor_aju' => $nomorAju,
            ];
        }

        $rawBody = $response['data'] ?? [];

        if (strtolower((string) ($rawBody['status'] ?? '')) === 'failed') {
            return [
                'success' => false,
                'message' => 'CEISA (' . $nomorAju . '): ' . ($rawBody['message'] ?? 'Data Tidak Ditemukan'),
                'nomor_aju' => $nomorAju,
            ];
        }

        $ceisaData = (isset($rawBody['data']) && is_array($rawBody['data'])) ? $rawBody['data'] : $rawBody;

        return DB::transaction(function () use ($nomorAju, $ceisaData, $autoCreateShipment) {
            // 2. Cari atau buat record CeisaDocument
            $cleanAju = str_replace('-', '', $nomorAju);
            $doc = CeisaDocument::where('nomor_aju', $nomorAju)
                ->orWhereRaw("REPLACE(nomor_aju, '-', '') = ?", [$cleanAju])
                ->first();

            // Identifikasi jenis dokumen (20 untuk PIB, 30 untuk PEB)
            $jenisDokumen = '20';
            if (strlen($cleanAju) >= 6 && substr($cleanAju, 4, 2) === '30') {
                $jenisDokumen = '30';
            } elseif (!empty($ceisaData['jenisDokumen'])) {
                $jenisDokumen = (string) $ceisaData['jenisDokumen'];
            }

            // 2.5 Ekstrak & normalisasi seluruh riwayat dataStatus & dataRespon CEISA 4.0
            $parsed = $this->enrichBillingFromCeisaApi($nomorAju, self::parseCeisaStatusResponse($ceisaData, $jenisDokumen));
            $status = $parsed['status'];
            $keterangan = $parsed['status_description'];
            $nomorDaftar = $parsed['nomor_daftar'];
            $tanggalDaftar = $parsed['tanggal_daftar'];
            $jalur = $parsed['jalur'];
            $nomorRespon = $parsed['nomor_sppb_npe'];
            $tanggalRespon = $parsed['tanggal_sppb_npe'];
            $kodeBilling = $parsed['kode_billing'];
            $totalBilling = $parsed['total_billing'];
            $tglBillingExpired = $parsed['tgl_jatuh_tempo_billing'];
            $statusBilling = $parsed['status_billing'];

            $kodeKantorSync = $this->extractKodeKantorFromCeisaData($ceisaData, [], $doc?->kode_kantor);
            $namaKantorSync = \App\Models\CeisaReference::resolveKantorName($kodeKantorSync);
            \App\Models\CeisaReference::ensureExists('kantor_pabean', $kodeKantorSync, $namaKantorSync);

            $documentAttributes = [
                'nomor_aju' => $nomorAju,
                'jenis_dokumen' => $jenisDokumen,
                'kode_kantor' => $kodeKantorSync,
                'nama_kantor' => $namaKantorSync,
                'status' => $status,
                'status_description' => $keterangan,
                'nomor_daftar' => $nomorDaftar,
                'tanggal_daftar' => $tanggalDaftar,
                'jalur' => $jalur ? strtoupper($jalur) : null,
                'nomor_sppb_npe' => $nomorRespon,
                'tanggal_sppb_npe' => $tanggalRespon,
                'kode_billing' => $kodeBilling,
                'total_billing' => $totalBilling > 0 ? $totalBilling : null,
                'tgl_jatuh_tempo_billing' => $tglBillingExpired,
                'status_billing' => $statusBilling,
                'last_response' => $ceisaData,
            ];

            if ($doc) {
                $doc->update($documentAttributes);
            } else {
                $documentAttributes['nama_perusahaan_lokal'] = $ceisaData['namaImportir'] ?? ($ceisaData['namaEksportir'] ?? config('ceisa.company.name'));
                $documentAttributes['npwp_perusahaan_lokal'] = $ceisaData['npwpImportir'] ?? ($ceisaData['npwpEksportir'] ?? config('ceisa.company.npwp'));
                $documentAttributes['raw_payload'] = ['_source' => 'CEISA_PULL'];
                $doc = CeisaDocument::create($documentAttributes);
            }

            // 3. Hubungkan ke Proyek Pengapalan (Shipment)
            $shipment = $doc->shipment ?? Shipment::where('ceisa_document_id', $doc->id)->first();

            $isExportDoc = ($jenisDokumen === '30') || (bool) $shipment?->is_export;
            $targetTahap = self::resolveShipmentStage($status, $jalur, $kodeBilling, $shipment?->status_tahap, $isExportDoc);

            if (!$shipment && $autoCreateShipment) {
                // Cari atau buat klien acuan
                $clientName = $ceisaData['namaImportir'] ?? $ceisaData['namaEksportir'] ?? 'Klien CEISA Impor';
                $clientCode = 'CLI-' . strtoupper(substr(md5($clientName), 0, 8));
                $client = Client::firstOrCreate(
                    ['name' => $clientName],
                    [
                        'code' => $clientCode,
                        'npwp' => $ceisaData['npwpImportir'] ?? $ceisaData['npwpEksportir'] ?? '0000000000000000',
                        'email' => 'client_' . strtolower(substr(md5($clientName), 0, 6)) . '@genie.test',
                        'address' => $ceisaData['alamatImportir'] ?? 'Indonesia',
                    ]
                );

                $prefix = ($jenisDokumen === '20') ? 'ATS-IMP-' : 'ATS-EXP-';
                $projectNo = $prefix . date('Ym') . '-' . str_pad(Shipment::count() + 1, 4, '0', STR_PAD_LEFT);

                $shipment = Shipment::create([
                    'project_no' => $projectNo,
                    'client_id' => $client->id,
                    'jenis_layanan' => ($jenisDokumen === '20') ? 'IMPORT_BC20' : 'EKSPORT_BC30',
                    'nomor_bl_awb' => $ceisaData['nomorBl'] ?? ('BL-' . strtoupper(substr(md5($nomorAju), 0, 8))),
                    'tgl_bl_awb' => $ceisaData['tanggalBl'] ?? now(),
                    'pelabuhan_muat' => $ceisaData['pelabuhanMuat'] ?? 'PORT_ORIGIN',
                    'pelabuhan_bongkar' => $ceisaData['pelabuhanBongkar'] ?? 'IDTPP',
                    'eta_date' => now()->addDays(2),
                    'total_kontainer' => (int) ($ceisaData['jumlahKontainer'] ?? 1),
                    'nomor_kontainer' => $ceisaData['nomorKontainer'] ?? null,
                    'total_kemasan' => (int) ($ceisaData['jumlahKemasan'] ?? 100),
                    'jenis_kemasan' => $ceisaData['jenisKemasan'] ?? 'PKG',
                    'total_bruto' => (float) ($ceisaData['bruto'] ?? 0),
                    'total_netto' => (float) ($ceisaData['netto'] ?? 0),
                    'kode_valuta' => $ceisaData['kodeValuta'] ?? 'USD',
                    'total_nilai_valuta' => (float) ($ceisaData['cif'] ?? $ceisaData['fob'] ?? 0),
                    'ndbm_kurs' => (float) ($ceisaData['ndbm'] ?? 16000),
                    'total_nilai_idr' => (float) ($ceisaData['cifRupiah'] ?? 0),
                    'status_tahap' => $targetTahap,
                    'customs_channel' => $jalur ? strtoupper($jalur) : null,
                    'ceisa_document_id' => $doc->id,
                    'catatan' => "Tarik otomatis dari CEISA 4.0 (Aju: {$nomorAju})",
                    'created_by_user_id' => auth()->id(),
                ]);
            }

            if ($shipment) {
                $this->syncShipmentFromCeisaData(
                    $doc,
                    $shipment,
                    $ceisaData,
                    $parsed,
                    auth()->id() ? (string) auth()->id() : null
                );
            }

            return [
                'success' => true,
                'message' => "Data CEISA untuk Aju {$nomorAju} berhasil disinkronkan ke sistem Genie.",
                'document' => $doc->fresh(),
                'shipment' => $shipment ? $shipment->fresh() : null,
                'status' => $status,
                'jalur' => $jalur,
                'nomor_sppb_npe' => $nomorRespon,
                'kode_billing' => $kodeBilling,
                'flags' => $parsed['detected_flags'] ?? [],
                'spjm_received' => (bool) ($parsed['spjm_received'] ?? false),
                'sppb_received' => (bool) ($parsed['sppb_received'] ?? false),
                'npd_received' => (bool) ($parsed['npd_received'] ?? false),
                'dnp_received' => (bool) ($parsed['dnp_received'] ?? false),
                'nhi_received' => (bool) ($parsed['nhi_received'] ?? false),
            ];
        });
    }

    /**
     * Tarik data CEISA secara paralel langsung ke dokumen BC 2.0 / BC 3.0 yang sedang dibuka (Edit / Detail),
     * memperbarui Nomor Aju, data PIB/PEB (raw_payload & ringkasan dokumen), status jalur/respon
     * (SPJM/SPJK/SPPB/NPE/NPD/DNP/NHI), shipment internal, KPI Drafter, riwayat versi, & audit log.
     */
    public function pullIntoDocument(CeisaDocument $document, ?string $targetNomorAju = null, ?string $actorId = null): array
    {
        $effectiveAju = trim((string) ($targetNomorAju ?: $document->nomor_aju));
        $cleanAju = preg_replace('/[^0-9A-Za-z]/', '', $effectiveAju);

        if ($cleanAju === '' || strlen($cleanAju) < 10) {
            return [
                'success' => false,
                'message' => 'Nomor Aju CEISA minimal 10 karakter wajib diisi untuk melakukan penarikan data.',
            ];
        }

        $docKind = (string) ($document->jenis_dokumen ?: '20');
        if ($docKind === '20' && str_starts_with($cleanAju, '000030')) {
            return [
                'success' => false,
                'message' => "Nomor Aju {$effectiveAju} teridentifikasi sebagai PEB (BC 3.0), bukan dokumen impor BC 2.0.",
            ];
        }
        if ($docKind === '30' && str_starts_with($cleanAju, '000020')) {
            return [
                'success' => false,
                'message' => "Nomor Aju {$effectiveAju} teridentifikasi sebagai PIB (BC 2.0), bukan dokumen ekspor BC 3.0.",
            ];
        }

        $conflict = CeisaDocument::where('id', '!=', $document->id)
            ->where(function ($q) use ($effectiveAju, $cleanAju) {
                $q->where('nomor_aju', $effectiveAju)
                    ->orWhereRaw("REPLACE(nomor_aju, '-', '') = ?", [$cleanAju]);
            })
            ->first();

        if ($conflict) {
            return [
                'success' => false,
                'message' => "Nomor Aju {$effectiveAju} sudah terdaftar pada dokumen lain ({$conflict->nomor_aju}). Gunakan dokumen tersebut atau masukkan Nomor Aju unik.",
            ];
        }

        $baseEndpoint = config('ceisa.endpoints.status_dokumen', '/status');
        $endpoint = rtrim($baseEndpoint, '/') . '/' . $effectiveAju;
        $response = $this->clientService->send('GET', $endpoint, [], $effectiveAju);

        if (!($response['success'] ?? false)) {
            return [
                'success' => false,
                'message' => 'Gagal menarik data dari CEISA: ' . ($response['message'] ?? 'Respon gateway tidak valid.'),
                'nomor_aju' => $effectiveAju,
            ];
        }

        $rawBody = $response['data'] ?? [];
        if (strtolower((string) ($rawBody['status'] ?? '')) === 'failed') {
            return [
                'success' => false,
                'message' => 'CEISA (' . $effectiveAju . '): ' . ($rawBody['message'] ?? 'Data tidak ditemukan.'),
                'nomor_aju' => $effectiveAju,
            ];
        }

        $ceisaData = (isset($rawBody['data']) && is_array($rawBody['data'])) ? $rawBody['data'] : $rawBody;
        $parsed = $this->enrichBillingFromCeisaApi($effectiveAju, self::parseCeisaStatusResponse($ceisaData, $docKind));

        return DB::transaction(function () use ($document, $effectiveAju, $docKind, $ceisaData, $parsed, $actorId) {
            $statusBefore = (string) $document->status;
            $existingRaw = is_array($document->raw_payload) ? $document->raw_payload : [];
            $mergedPayload = $this->mergeCeisaPayload($existingRaw, $ceisaData, $parsed, $effectiveAju);

            $kodeKantor = $this->extractKodeKantorFromCeisaData($ceisaData, $mergedPayload, $document->kode_kantor);
            $namaKantor = \App\Models\CeisaReference::resolveKantorName($kodeKantor);
            \App\Models\CeisaReference::ensureExists('kantor_pabean', $kodeKantor, $namaKantor);
            $mergedPayload['kodeKantor'] = $kodeKantor;
            $mergedPayload['header']['kodeKantor'] = $kodeKantor;

            [$localName, $localNpwp, $foreignName, $foreignCountry] = $this->extractEntitySummary($ceisaData, $mergedPayload, $docKind);

            $kodeValuta = (string) ($ceisaData['kodeValuta'] ?? ($mergedPayload['kodeValuta'] ?? ($document->kode_valuta ?: 'USD')));
            $ndbmKurs = $this->pickPositiveFloat($ceisaData['ndbm'] ?? ($mergedPayload['ndbm'] ?? null), $document->ndbm_kurs);
            $ndbmKurs = ($ndbmKurs !== null && $ndbmKurs > 0) ? (float) $ndbmKurs : 15850.0;
            $totalNilai = (float) ($this->pickPositiveFloat($ceisaData['cif'] ?? $ceisaData['fob'] ?? ($mergedPayload['cif'] ?? $mergedPayload['fob'] ?? null), $document->total_nilai) ?? 0.0);
            $totalNilaiIdr = $this->pickPositiveFloat($ceisaData['cifRupiah'] ?? $ceisaData['fobRupiah'] ?? null, $document->total_nilai_idr);
            if ($totalNilaiIdr === null) {
                $totalNilaiIdr = round($totalNilai * $ndbmKurs, 2);
            }

            $totalBruto = (float) ($this->pickPositiveFloat($ceisaData['bruto'] ?? ($mergedPayload['bruto'] ?? null), $document->total_bruto) ?? 0.0);
            $totalNetto = (float) ($this->pickPositiveFloat($ceisaData['netto'] ?? ($mergedPayload['netto'] ?? null), $document->total_netto) ?? 0.0);
            $sumKemasan = (int) collect($mergedPayload['kemasan'] ?? [])->sum(fn ($k) => (int) ($k['jumlahKemasan'] ?? 0));
            $totalKemasan = isset($ceisaData['jumlahKemasan']) && (int) $ceisaData['jumlahKemasan'] > 0
                ? (int) $ceisaData['jumlahKemasan']
                : ($sumKemasan > 0 ? $sumKemasan : (!empty($mergedPayload['kemasan']) ? count($mergedPayload['kemasan']) : (int) ($document->total_kemasan ?? 0)));
            $totalKontainer = isset($ceisaData['jumlahKontainer']) && (int) $ceisaData['jumlahKontainer'] > 0
                ? (int) $ceisaData['jumlahKontainer']
                : (!empty($mergedPayload['kontainer']) ? count($mergedPayload['kontainer']) : (int) ($document->total_kontainer ?? 0));
            $totalBarang = !empty($mergedPayload['barang']) ? count($mergedPayload['barang']) : (int) ($document->total_barang ?? 0);

            $docUpdates = [
                'nomor_aju' => $effectiveAju,
                'kode_kantor' => $kodeKantor ?: '040300',
                'nama_kantor' => $namaKantor,
                'status' => $parsed['status'] ?: 'DRAFT',
                'status_description' => $parsed['status_description'],
                'status_billing' => $parsed['status_billing'] ?: 'UNPAID',
                'kode_valuta' => $kodeValuta ?: 'USD',
                'ndbm_kurs' => $ndbmKurs,
                'total_nilai' => $totalNilai,
                'total_nilai_idr' => (float) $totalNilaiIdr,
                'total_bruto' => $totalBruto,
                'total_netto' => $totalNetto,
                'total_kemasan' => max(0, $totalKemasan),
                'total_kontainer' => max(0, $totalKontainer),
                'total_barang' => max(0, $totalBarang),
                'nama_perusahaan_lokal' => $localName ?: $document->nama_perusahaan_lokal,
                'npwp_perusahaan_lokal' => $localNpwp ?: $document->npwp_perusahaan_lokal,
                'nama_mitra_luar_negeri' => $foreignName ?: $document->nama_mitra_luar_negeri,
                'negara_mitra_luar_negeri' => $foreignCountry ?: $document->negara_mitra_luar_negeri,
                'nomor_bc11' => $ceisaData['nomorBc11'] ?? ($mergedPayload['nomorBc11'] ?? $document->nomor_bc11),
                'tanggal_bc11' => self::normalizeCeisaDate($ceisaData['tanggalBc11'] ?? ($mergedPayload['tanggalBc11'] ?? null)) ?? $document->tanggal_bc11,
                'pos_bc11' => $ceisaData['posBc11'] ?? ($mergedPayload['posBc11'] ?? $document->pos_bc11),
                'subpos_bc11' => $ceisaData['subposBc11'] ?? ($mergedPayload['subposBc11'] ?? $document->subpos_bc11),
                'kode_tps' => $ceisaData['kodeTps'] ?? ($mergedPayload['kodeTps'] ?? $document->kode_tps),
                'tanggal_tiba' => self::normalizeCeisaDate($ceisaData['tanggalTiba'] ?? ($mergedPayload['tanggalTiba'] ?? null)) ?? $document->tanggal_tiba,
                'raw_payload' => $mergedPayload,
                'last_response' => $ceisaData,
            ];

            if (!empty($parsed['nomor_daftar'])) {
                $docUpdates['nomor_daftar'] = $parsed['nomor_daftar'];
            }
            if (!empty($parsed['tanggal_daftar'])) {
                $docUpdates['tanggal_daftar'] = $parsed['tanggal_daftar'];
            }
            if (!empty($parsed['jalur'])) {
                $docUpdates['jalur'] = strtoupper($parsed['jalur']);
            } elseif (strtoupper((string) ($parsed['status'] ?? '')) === 'REJECT') {
                $docUpdates['jalur'] = null;
            }
            if (!empty($parsed['nomor_sppb_npe'])) {
                $docUpdates['nomor_sppb_npe'] = $parsed['nomor_sppb_npe'];
            }
            if (!empty($parsed['tanggal_sppb_npe'])) {
                $docUpdates['tanggal_sppb_npe'] = $parsed['tanggal_sppb_npe'];
            }
            if (!empty($parsed['kode_billing'])) {
                $docUpdates['kode_billing'] = $parsed['kode_billing'];
            }
            if (!empty($parsed['total_billing'])) {
                $docUpdates['total_billing'] = $parsed['total_billing'];
            }
            if (!empty($parsed['tgl_jatuh_tempo_billing'])) {
                $docUpdates['tgl_jatuh_tempo_billing'] = $parsed['tgl_jatuh_tempo_billing'];
            }
            if (empty($document->submitted_at) && (!empty($parsed['nomor_daftar']) || !empty($parsed['kode_billing']) || strtoupper((string) $parsed['status']) !== 'DRAFT')) {
                $docUpdates['submitted_at'] = now();
            }

            $document->update($docUpdates);
            $freshDoc = $document->fresh();

            $this->documentService->recordVersionSnapshot(
                $freshDoc,
                'CEISA_PULL',
                "Tarik data paralel CEISA (Aju: {$effectiveAju})",
                $statusBefore,
                (string) $freshDoc->status
            );

            $shipment = Shipment::withoutGlobalScopes()
                ->where('ceisa_document_id', $freshDoc->id)
                ->first();

            if ($shipment) {
                $shipment = $this->syncShipmentFromCeisaData($freshDoc, $shipment, $ceisaData, $parsed, $actorId);

                $flagText = !empty($parsed['detected_flags'])
                    ? implode(', ', $parsed['detected_flags'])
                    : (string) $freshDoc->status;

                ShipmentEvent::create([
                    'shipment_id' => $shipment->id,
                    'process_code' => 'CEISA_PARALLEL_PULL',
                    'from_status' => $shipment->status_tahap,
                    'to_status' => $shipment->status_tahap ?? 'CEISA_SUBMITTED',
                    'actor_id' => $actorId,
                    'note' => trim(sprintf(
                        'Tarik data paralel dari CEISA (Aju: %s, Status: %s, Jalur: %s, No Daftar: %s, Billing: %s, Respon: %s).',
                        $freshDoc->nomor_aju,
                        $freshDoc->status,
                        $freshDoc->jalur ?: '-',
                        $freshDoc->nomor_daftar ?: '-',
                        $freshDoc->kode_billing ?: '-',
                        $flagText
                    )),
                    'created_at' => now(),
                ]);
            }

            AuditLog::record('CEISA_PULL_SYNC', 'CeisaDocument', $freshDoc->id, null, [
                'nomor_aju' => $freshDoc->nomor_aju,
                'status' => $freshDoc->status,
                'jalur' => $freshDoc->jalur,
                'nomor_daftar' => $freshDoc->nomor_daftar,
                'kode_billing' => $freshDoc->kode_billing,
                'flags' => $parsed['detected_flags'] ?? [],
                'shipment_id' => $shipment?->id,
            ]);

            $flagSummary = !empty($parsed['detected_flags']) ? ' (' . implode(', ', $parsed['detected_flags']) . ')' : '';

            return [
                'success' => true,
                'message' => "Data CEISA (Aju {$freshDoc->nomor_aju}) berhasil ditarik realtime - Status: {$freshDoc->status}"
                    . ($freshDoc->jalur ? " • Jalur {$freshDoc->jalur}" : '')
                    . $flagSummary . '.',
                'document' => $freshDoc,
                'shipment' => $shipment?->fresh(),
                'nomor_aju' => $freshDoc->nomor_aju,
                'status' => $freshDoc->status,
                'jalur' => $freshDoc->jalur,
                'nomor_daftar' => $freshDoc->nomor_daftar,
                'kode_billing' => $freshDoc->kode_billing,
                'nomor_sppb_npe' => $freshDoc->nomor_sppb_npe,
                'flags' => $parsed['detected_flags'] ?? [],
                'spjm_received' => (bool) ($parsed['spjm_received'] ?? false),
                'sppb_received' => (bool) ($parsed['sppb_received'] ?? false),
                'npd_received' => (bool) ($parsed['npd_received'] ?? false),
                'dnp_received' => (bool) ($parsed['dnp_received'] ?? false),
                'nhi_received' => (bool) ($parsed['nhi_received'] ?? false),
            ];
        });
    }

    /**
     * Tarik data langsung dari CEISA 4.0 berdasarkan Nomor Aju (tanpa harus membuat draft terlebih dahulu),
     * lalu buat baru atau perbarui dokumen BC 2.0 / BC 3.0 beserta Shipment dan ShipmentItem terkait di GENIE.
     */
    public function pullOrCreateByNomorAju(
        string $nomorAju,
        string $expectedJenisDokumen = '20',
        ?string $clientId = null,
        ?string $actorId = null
    ): array {
        $effectiveAju = trim($nomorAju);
        $cleanAju = preg_replace('/[^0-9A-Za-z]/', '', $effectiveAju);

        if ($cleanAju === '' || strlen($cleanAju) < 10) {
            return [
                'success' => false,
                'message' => 'Nomor Aju CEISA minimal 10 karakter wajib diisi.',
                'nomor_aju' => $effectiveAju,
            ];
        }

        $docKind = $expectedJenisDokumen === '30' ? '30' : '20';
        $prefixDoc = strlen($cleanAju) >= 6 ? substr($cleanAju, 4, 2) : '';

        if ($docKind === '20' && ($prefixDoc === '30' || str_starts_with($cleanAju, '000030'))) {
            return [
                'success' => false,
                'message' => "Nomor Aju {$effectiveAju} teridentifikasi sebagai PEB (BC 3.0). Tarik dokumen ekspor melalui menu BC 3.0.",
                'nomor_aju' => $effectiveAju,
            ];
        }
        if ($docKind === '30' && ($prefixDoc === '20' || str_starts_with($cleanAju, '000020'))) {
            return [
                'success' => false,
                'message' => "Nomor Aju {$effectiveAju} teridentifikasi sebagai PIB (BC 2.0). Tarik dokumen impor melalui menu BC 2.0.",
                'nomor_aju' => $effectiveAju,
            ];
        }

        $baseEndpoint = config('ceisa.endpoints.status_dokumen', '/status');
        $endpoint = rtrim($baseEndpoint, '/') . '/' . $effectiveAju;
        $response = $this->clientService->send('GET', $endpoint, [], $effectiveAju);

        if (!($response['success'] ?? false)) {
            return [
                'success' => false,
                'message' => 'Gagal menarik data dari CEISA: ' . ($response['message'] ?? 'Respon gateway tidak valid.'),
                'nomor_aju' => $effectiveAju,
            ];
        }

        $rawBody = $response['data'] ?? [];
        if (strtolower((string) ($rawBody['status'] ?? '')) === 'failed') {
            return [
                'success' => false,
                'message' => 'CEISA (' . $effectiveAju . '): ' . ($rawBody['message'] ?? 'Data tidak ditemukan di CEISA.'),
                'nomor_aju' => $effectiveAju,
            ];
        }

        $ceisaData = (isset($rawBody['data']) && is_array($rawBody['data'])) ? $rawBody['data'] : $rawBody;

        $responseDocKind = trim((string) (
            $ceisaData['jenisDokumen']
            ?? ($ceisaData['kodeDokumen'] ?? ($ceisaData['dataStatus'][0]['kodeDokumen'] ?? ''))
        ));
        if (in_array($responseDocKind, ['20', '30'], true) && $responseDocKind !== $docKind) {
            $label = $responseDocKind === '30' ? 'BC 3.0 (PEB)' : 'BC 2.0 (PIB)';
            return [
                'success' => false,
                'message' => "CEISA mengembalikan dokumen berjenis {$label} untuk Nomor Aju {$effectiveAju}, tidak sesuai dengan modul tujuan.",
                'nomor_aju' => $effectiveAju,
            ];
        }

        $existing = CeisaDocument::where('nomor_aju', $effectiveAju)
            ->orWhereRaw("REPLACE(nomor_aju, '-', '') = ?", [$cleanAju])
            ->first();

        if ($existing && (string) $existing->jenis_dokumen !== $docKind) {
            $existingLabel = (string) $existing->jenis_dokumen === '30' ? 'BC 3.0 (PEB)' : 'BC 2.0 (PIB)';
            return [
                'success' => false,
                'message' => "Nomor Aju {$effectiveAju} sudah terdaftar di GENIE sebagai {$existingLabel} (#{$existing->id}).",
                'nomor_aju' => $effectiveAju,
            ];
        }

        $parsed = $this->enrichBillingFromCeisaApi($effectiveAju, self::parseCeisaStatusResponse($ceisaData, $docKind));

        return DB::transaction(function () use ($existing, $effectiveAju, $docKind, $ceisaData, $parsed, $clientId, $actorId) {
            $wasCreated = !$existing;
            $statusBefore = $existing ? (string) $existing->status : 'NONE';
            $existingRaw = $existing && is_array($existing->raw_payload) ? $existing->raw_payload : [];
            $mergedPayload = $this->mergeCeisaPayload($existingRaw, $ceisaData, $parsed, $effectiveAju);
            $mergedPayload['_source'] = $existingRaw['_source'] ?? 'CEISA_PULL';
            $mergedPayload['kodeDokumen'] = $mergedPayload['kodeDokumen'] ?? $docKind;
            $mergedPayload['header']['kodeDokumen'] = $mergedPayload['header']['kodeDokumen'] ?? $docKind;

            $kodeKantor = $this->extractKodeKantorFromCeisaData($ceisaData, $mergedPayload, $existing?->kode_kantor);
            $namaKantor = \App\Models\CeisaReference::resolveKantorName($kodeKantor);
            \App\Models\CeisaReference::ensureExists('kantor_pabean', $kodeKantor, $namaKantor);

            [$localName, $localNpwp, $foreignName, $foreignCountry] = $this->extractEntitySummary($ceisaData, $mergedPayload, $docKind);

            $kodeValuta = (string) ($ceisaData['kodeValuta'] ?? ($mergedPayload['kodeValuta'] ?? ($existing?->kode_valuta ?: 'USD')));
            $ndbmKurs = $this->pickPositiveFloat($ceisaData['ndbm'] ?? ($mergedPayload['ndbm'] ?? null), $existing?->ndbm_kurs);
            if ($ndbmKurs === null || $ndbmKurs <= 0) {
                $ndbmKurs = (float) (\App\Models\CeisaExchangeRate::where('kode_valuta', strtoupper($kodeValuta ?: 'USD'))->latest('tanggal_mulai')->value('nilai_kurs') ?? 15850.0);
            }
            $ndbmKurs = $ndbmKurs > 0 ? (float) $ndbmKurs : 15850.0;

            $mergedPayload['kodeKantor'] = $kodeKantor;
            $mergedPayload['header']['kodeKantor'] = $kodeKantor;
            $mergedPayload['kodeValuta'] = $mergedPayload['kodeValuta'] ?? ($kodeValuta ?: 'USD');
            $mergedPayload['header']['kodeValuta'] = $mergedPayload['header']['kodeValuta'] ?? ($kodeValuta ?: 'USD');
            $mergedPayload['ndpbm'] = $mergedPayload['ndpbm'] ?? $ndbmKurs;
            $mergedPayload['ndbm'] = $mergedPayload['ndbm'] ?? $ndbmKurs;
            $mergedPayload['header']['ndbm'] = $mergedPayload['header']['ndbm'] ?? $ndbmKurs;

            $totalNilai = (float) ($this->pickPositiveFloat(
                $ceisaData['cif'] ?? $ceisaData['fob'] ?? ($mergedPayload['cif'] ?? $mergedPayload['fob'] ?? null),
                $existing?->total_nilai
            ) ?? 0.0);
            $totalNilaiIdr = $this->pickPositiveFloat(
                $ceisaData['cifRupiah'] ?? $ceisaData['fobRupiah'] ?? null,
                $existing?->total_nilai_idr
            );
            if ($totalNilaiIdr === null) {
                $totalNilaiIdr = round($totalNilai * $ndbmKurs, 2);
            }

            $totalBruto = (float) ($this->pickPositiveFloat($ceisaData['bruto'] ?? ($mergedPayload['bruto'] ?? null), $existing?->total_bruto) ?? 0.0);
            $totalNetto = (float) ($this->pickPositiveFloat($ceisaData['netto'] ?? ($mergedPayload['netto'] ?? null), $existing?->total_netto) ?? 0.0);
            $totalKemasan = isset($ceisaData['jumlahKemasan']) && (int) $ceisaData['jumlahKemasan'] > 0
                ? (int) $ceisaData['jumlahKemasan']
                : (!empty($mergedPayload['kemasan']) ? count($mergedPayload['kemasan']) : (int) ($existing?->total_kemasan ?? 0));
            $totalKontainer = isset($ceisaData['jumlahKontainer']) && (int) $ceisaData['jumlahKontainer'] > 0
                ? (int) $ceisaData['jumlahKontainer']
                : (!empty($mergedPayload['kontainer']) ? count($mergedPayload['kontainer']) : (int) ($existing?->total_kontainer ?? 0));
            $totalBarang = !empty($mergedPayload['barang']) ? count($mergedPayload['barang']) : (int) ($existing?->total_barang ?? 0);

            $docAttributes = [
                'nomor_aju' => $effectiveAju,
                'jenis_dokumen' => $docKind,
                'kode_kantor' => $kodeKantor ?: '040300',
                'nama_kantor' => $namaKantor,
                'status' => $parsed['status'] ?: 'DRAFT',
                'status_description' => $parsed['status_description'],
                'status_billing' => $parsed['status_billing'] ?: 'UNPAID',
                'kode_valuta' => $kodeValuta ?: 'USD',
                'ndbm_kurs' => $ndbmKurs,
                'total_nilai' => $totalNilai,
                'total_nilai_idr' => (float) $totalNilaiIdr,
                'total_bruto' => $totalBruto,
                'total_netto' => $totalNetto,
                'total_kemasan' => max(0, $totalKemasan),
                'total_kontainer' => max(0, $totalKontainer),
                'total_barang' => max(0, $totalBarang),
                'nama_perusahaan_lokal' => $localName ?: ($existing?->nama_perusahaan_lokal ?: config('ceisa.company.name')),
                'npwp_perusahaan_lokal' => $localNpwp ?: ($existing?->npwp_perusahaan_lokal ?: config('ceisa.company.npwp')),
                'nama_mitra_luar_negeri' => $foreignName ?: $existing?->nama_mitra_luar_negeri,
                'negara_mitra_luar_negeri' => $foreignCountry ?: $existing?->negara_mitra_luar_negeri,
                'nomor_bc11' => $ceisaData['nomorBc11'] ?? ($mergedPayload['nomorBc11'] ?? $existing?->nomor_bc11),
                'tanggal_bc11' => self::normalizeCeisaDate($ceisaData['tanggalBc11'] ?? ($mergedPayload['tanggalBc11'] ?? null)) ?? $existing?->tanggal_bc11,
                'pos_bc11' => $ceisaData['posBc11'] ?? ($mergedPayload['posBc11'] ?? $existing?->pos_bc11),
                'subpos_bc11' => $ceisaData['subposBc11'] ?? ($mergedPayload['subposBc11'] ?? $existing?->subpos_bc11),
                'kode_tps' => $ceisaData['kodeTps'] ?? ($mergedPayload['kodeTps'] ?? $existing?->kode_tps),
                'tanggal_tiba' => self::normalizeCeisaDate($ceisaData['tanggalTiba'] ?? ($mergedPayload['tanggalTiba'] ?? null)) ?? $existing?->tanggal_tiba,
                'raw_payload' => $mergedPayload,
                'last_response' => $ceisaData,
            ];

            foreach ([
                'nomor_daftar' => 'nomor_daftar',
                'tanggal_daftar' => 'tanggal_daftar',
                'nomor_sppb_npe' => 'nomor_sppb_npe',
                'tanggal_sppb_npe' => 'tanggal_sppb_npe',
                'kode_billing' => 'kode_billing',
                'total_billing' => 'total_billing',
                'tgl_jatuh_tempo_billing' => 'tgl_jatuh_tempo_billing',
            ] as $pKey => $dKey) {
                if (!empty($parsed[$pKey])) {
                    $docAttributes[$dKey] = $parsed[$pKey];
                }
            }
            if (!empty($parsed['jalur'])) {
                $docAttributes['jalur'] = strtoupper((string) $parsed['jalur']);
            } elseif (strtoupper((string) ($parsed['status'] ?? '')) === 'REJECT') {
                $docAttributes['jalur'] = null;
            }
            if ((!$existing || empty($existing->submitted_at))
                && (!empty($parsed['nomor_daftar']) || !empty($parsed['kode_billing']) || strtoupper((string) $parsed['status']) !== 'DRAFT')) {
                $docAttributes['submitted_at'] = now();
            }

            if ($existing) {
                $existing->update($docAttributes);
                $freshDoc = $existing->fresh();
            } else {
                $docAttributes['created_by'] = $actorId;
                $freshDoc = CeisaDocument::create($docAttributes)->fresh();
            }

            $this->documentService->recordVersionSnapshot(
                $freshDoc,
                $wasCreated ? 'CEISA_PULL_CREATE' : 'CEISA_PULL',
                $wasCreated ? "Buat dokumen otomatis dari tarikan CEISA (Aju: {$effectiveAju})" : "Perbarui dokumen dari tarikan CEISA (Aju: {$effectiveAju})",
                $statusBefore,
                (string) $freshDoc->status
            );

            $shipment = $freshDoc->shipment
                ?? Shipment::withoutGlobalScopes()->where('ceisa_document_id', $freshDoc->id)->first();
            $shipmentCreated = false;

            if (!$shipment) {
                $client = $this->resolveOrCreateClientForPull($clientId, $localName, $localNpwp, $ceisaData);
                $isExportDoc = $docKind === '30';
                $targetTahap = self::resolveShipmentStage(
                    $parsed['status'],
                    $parsed['jalur'],
                    $parsed['kode_billing'],
                    null,
                    $isExportDoc
                );

                $firstCarrier = is_array($mergedPayload['pengangkut'][0] ?? null) ? $mergedPayload['pengangkut'][0] : [];
                $firstContainer = is_array($mergedPayload['kontainer'][0] ?? null) ? $mergedPayload['kontainer'][0] : [];

                $shipment = Shipment::create([
                    'project_no' => Shipment::generateProjectNo(),
                    'client_id' => $client->id,
                    'jenis_layanan' => $isExportDoc ? 'EKSPORT_BC30' : 'IMPORT_BC20',
                    'nomor_bl_awb' => $ceisaData['nomorBl'] ?? $ceisaData['blNumber'] ?? ('BL-' . strtoupper(substr(md5($effectiveAju), 0, 8))),
                    'tgl_bl_awb' => self::normalizeCeisaDate($ceisaData['tanggalBl'] ?? null) ?? now()->toDateString(),
                    'nama_kapal' => $ceisaData['namaKapal'] ?? ($firstCarrier['namaPengangkut'] ?? null),
                    'voyage_no' => $ceisaData['voyage'] ?? ($firstCarrier['nomorPengangkut'] ?? null),
                    'pelabuhan_muat' => $ceisaData['pelabuhanMuat'] ?? ($mergedPayload['pelabuhanMuat'] ?? ($isExportDoc ? 'IDTPP' : 'PORT_ORIGIN')),
                    'pelabuhan_bongkar' => $ceisaData['pelabuhanBongkar'] ?? ($mergedPayload['pelabuhanBongkar'] ?? ($isExportDoc ? 'PORT_DEST' : 'IDTPP')),
                    'tps_location' => $ceisaData['kodeTps'] ?? ($mergedPayload['kodeTps'] ?? null),
                    'eta_date' => self::normalizeCeisaDate($ceisaData['tanggalTiba'] ?? null) ?? now()->addDays(2),
                    'total_kontainer' => max(1, (int) $totalKontainer),
                    'nomor_kontainer' => $ceisaData['nomorKontainer'] ?? ($firstContainer['nomorKontainer'] ?? null),
                    'total_kemasan' => max(1, (int) $totalKemasan),
                    'jenis_kemasan' => $ceisaData['jenisKemasan'] ?? ($mergedPayload['kemasan'][0]['kodeJenisKemasan'] ?? 'PKG'),
                    'total_bruto' => (float) ($totalBruto ?? 0),
                    'total_netto' => (float) ($totalNetto ?? 0),
                    'kode_valuta' => (string) $kodeValuta,
                    'total_nilai_valuta' => (float) ($totalNilai ?? 0),
                    'ndbm_kurs' => (float) $ndbmKurs,
                    'total_nilai_idr' => (float) ($totalNilaiIdr ?? 0),
                    'status_tahap' => $targetTahap,
                    'customs_channel' => $parsed['jalur'] ? strtoupper((string) $parsed['jalur']) : null,
                    'ceisa_document_id' => $freshDoc->id,
                    'catatan' => "Dibuat otomatis dari tarikan CEISA 4.0 (Aju: {$effectiveAju})",
                    'created_by_user_id' => $actorId ?: auth()->id(),
                ]);
                $shipmentCreated = true;
            }

            $shipment = $this->syncShipmentFromCeisaData($freshDoc, $shipment, $ceisaData, $parsed, $actorId);

            if (!empty($mergedPayload['barang']) && is_array($mergedPayload['barang'])) {
                ShipmentItemSyncService::syncFromPayload(
                    $shipment,
                    $mergedPayload,
                    $docKind === '30' ? 'BC30' : 'BC20'
                );
            }

            ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'process_code' => $wasCreated ? 'CEISA_PULL_CREATE' : 'CEISA_PARALLEL_PULL',
                'from_status' => $shipmentCreated ? null : $shipment->status_tahap,
                'to_status' => $shipment->status_tahap ?? 'CEISA_SUBMITTED',
                'actor_id' => $actorId,
                'note' => trim(sprintf(
                    '%s dari CEISA berdasarkan Nomor Aju %s (Status: %s, Jalur: %s, No Daftar: %s).',
                    $wasCreated ? 'Dokumen & shipment dibuat langsung' : 'Dokumen disinkronkan',
                    $freshDoc->nomor_aju,
                    $freshDoc->status,
                    $freshDoc->jalur ?: '-',
                    $freshDoc->nomor_daftar ?: '-'
                )),
                'created_at' => now(),
            ]);

            AuditLog::record($wasCreated ? 'CEISA_PULL_CREATE' : 'CEISA_PULL_SYNC', 'CeisaDocument', $freshDoc->id, null, [
                'nomor_aju' => $freshDoc->nomor_aju,
                'jenis_dokumen' => $freshDoc->jenis_dokumen,
                'status' => $freshDoc->status,
                'jalur' => $freshDoc->jalur,
                'nomor_daftar' => $freshDoc->nomor_daftar,
                'shipment_id' => $shipment->id,
                'created' => $wasCreated,
            ]);

            $flagSummary = !empty($parsed['detected_flags']) ? ' (' . implode(', ', $parsed['detected_flags']) . ')' : '';
            $docLabel = $docKind === '30' ? 'BC 3.0 (PEB)' : 'BC 2.0 (PIB)';
            $verb = $wasCreated ? 'berhasil ditarik & dibuat ke sistem GENIE' : 'berhasil ditarik & diperbarui di sistem GENIE';

            return [
                'success' => true,
                'created' => $wasCreated,
                'shipment_created' => $shipmentCreated,
                'message' => "Dokumen {$docLabel} Aju {$freshDoc->nomor_aju} {$verb} (Proyek: {$shipment->project_no}, Status: {$freshDoc->status}{$flagSummary}).",
                'document' => $freshDoc,
                'shipment' => $shipment->fresh(),
                'nomor_aju' => $freshDoc->nomor_aju,
                'status' => $freshDoc->status,
                'jalur' => $freshDoc->jalur,
                'nomor_daftar' => $freshDoc->nomor_daftar,
                'kode_billing' => $freshDoc->kode_billing,
                'nomor_sppb_npe' => $freshDoc->nomor_sppb_npe,
                'flags' => $parsed['detected_flags'] ?? [],
            ];
        });
    }

    protected function resolveOrCreateClientForPull(?string $clientId, ?string $localName, ?string $localNpwp, array $ceisaData): Client
    {
        if (!empty($clientId)) {
            $chosen = Client::find($clientId);
            if ($chosen) {
                return $chosen;
            }
        }

        $cleanNpwp = preg_replace('/[^0-9]/', '', (string) $localNpwp);
        if (strlen($cleanNpwp) >= 10) {
            $byNpwp = Client::where('npwp', $cleanNpwp)
                ->orWhere('npwp', (string) $localNpwp)
                ->first();
            if ($byNpwp) {
                return $byNpwp;
            }
        }

        $resolvedName = trim((string) ($localName ?: ($ceisaData['namaImportir'] ?? $ceisaData['namaEksportir'] ?? '')));
        if ($resolvedName !== '') {
            $byName = Client::where('name', $resolvedName)->first();
            if ($byName) {
                return $byName;
            }
        } else {
            $resolvedName = 'Klien CEISA ' . date('YmdHis');
        }

        $seed = $resolvedName . '|' . $cleanNpwp;
        $code = 'CLI-' . strtoupper(substr(md5($seed), 0, 8));
        if (Client::where('code', $code)->exists()) {
            $code = 'CLI-' . strtoupper(substr(md5($seed . '|' . microtime(true)), 0, 8));
        }

        return Client::create([
            'code' => $code,
            'name' => $resolvedName,
            'npwp' => $cleanNpwp !== '' ? $cleanNpwp : '0000000000000000',
            'address' => $ceisaData['alamatImportir'] ?? ($ceisaData['alamatEksportir'] ?? 'Indonesia'),
            'is_active' => true,
        ]);
    }

    /**
     * Sinkronisasi state internal Shipment dan KPI Drafter berdasarkan data & respon CEISA terbaru.
     */
    public function syncShipmentFromCeisaData(
        CeisaDocument $doc,
        Shipment $shipment,
        array $ceisaData,
        array $parsed,
        ?string $actorId = null
    ): Shipment {
        $isExport = (string) $doc->jenis_dokumen === '30' || (bool) $shipment->is_export;
        $status = (string) ($parsed['status'] ?? $doc->status);
        $jalur = $parsed['jalur'] ?? $doc->jalur;
        $kodeBilling = $parsed['kode_billing'] ?? $doc->kode_billing;

        $targetTahap = self::resolveShipmentStage($status, $jalur, $kodeBilling, $shipment->status_tahap, $isExport);
        $updates = [
            'ceisa_document_id' => $doc->id,
            'status_tahap' => $targetTahap,
        ];

        if (!empty($jalur)) {
            $updates['customs_channel'] = strtoupper((string) $jalur);
        } elseif (strtoupper($status) === 'REJECT') {
            $updates['customs_channel'] = null;
            $updates['spjm_received'] = false;
            $updates['spjm_ticket'] = null;
            $updates['nhi_received'] = false;
        }
        if (!empty($parsed['spjm_received'])) {
            $updates['spjm_received'] = true;
            if (!empty($parsed['spjm_ticket'])) {
                $updates['spjm_ticket'] = $parsed['spjm_ticket'];
            }
            if (!empty($parsed['spjm_received_at']) && empty($shipment->spjm_received_at)) {
                $updates['spjm_received_at'] = $parsed['spjm_received_at'];
            } elseif (empty($shipment->spjm_received_at)) {
                $updates['spjm_received_at'] = now();
            }
        }
        if (!empty($parsed['sppb_received'])) {
            $updates['sppb_received'] = true;
        }
        if (!empty($parsed['npd_received'])) {
            $updates['npd_received'] = true;
        }
        if (!empty($parsed['dnp_received'])) {
            $updates['dnp_received'] = true;
        }
        if (!empty($parsed['nhi_received'])) {
            $updates['nhi_received'] = true;
        }

        if (!empty($parsed['nomor_daftar']) || !empty($kodeBilling) || !empty($jalur) || !empty($parsed['sppb_received']) || !empty($parsed['spjm_received'])) {
            $updates['ceisa_submitted_stage'] = 'FINAL_SUBMITTED';
        }

        $firstCarrier = is_array($ceisaData['pengangkut'][0] ?? null) ? $ceisaData['pengangkut'][0] : [];
        $firstContainer = is_array($ceisaData['kontainer'][0] ?? null) ? $ceisaData['kontainer'][0] : [];

        $blNo = $ceisaData['nomorBl'] ?? $ceisaData['blNumber'] ?? null;
        if (!empty($blNo)) {
            $updates['nomor_bl_awb'] = (string) $blNo;
        }
        $blDate = self::normalizeCeisaDate($ceisaData['tanggalBl'] ?? null);
        if (!empty($blDate)) {
            $updates['tgl_bl_awb'] = $blDate;
        }
        $vesselName = $ceisaData['namaKapal'] ?? ($firstCarrier['namaPengangkut'] ?? null);
        if (!empty($vesselName)) {
            $updates['nama_kapal'] = (string) $vesselName;
        }
        $voyageNo = $ceisaData['voyage'] ?? ($firstCarrier['nomorPengangkut'] ?? null);
        if (!empty($voyageNo)) {
            $updates['voyage_no'] = (string) $voyageNo;
        }
        $containerNo = $ceisaData['nomorKontainer'] ?? ($firstContainer['nomorKontainer'] ?? null);
        if (!empty($containerNo)) {
            $updates['nomor_kontainer'] = (string) $containerNo;
        }
        if (!empty($ceisaData['pelabuhanMuat'])) {
            $updates['pelabuhan_muat'] = (string) $ceisaData['pelabuhanMuat'];
        }
        if (!empty($ceisaData['pelabuhanBongkar'])) {
            $updates['pelabuhan_bongkar'] = (string) $ceisaData['pelabuhanBongkar'];
        }
        if (!empty($ceisaData['kodeTps'])) {
            $updates['tps_location'] = (string) $ceisaData['kodeTps'];
        }
        if (!empty($ceisaData['bruto']) && (float) $ceisaData['bruto'] > 0) {
            $updates['total_bruto'] = (float) $ceisaData['bruto'];
        }
        if (!empty($ceisaData['netto']) && (float) $ceisaData['netto'] > 0) {
            $updates['total_netto'] = (float) $ceisaData['netto'];
        }
        if (!empty($ceisaData['jumlahKemasan']) && (int) $ceisaData['jumlahKemasan'] > 0) {
            $updates['total_kemasan'] = (int) $ceisaData['jumlahKemasan'];
        }
        if (!empty($ceisaData['jenisKemasan'])) {
            $updates['jenis_kemasan'] = (string) $ceisaData['jenisKemasan'];
        }
        if (!empty($ceisaData['kodeValuta'])) {
            $updates['kode_valuta'] = (string) $ceisaData['kodeValuta'];
        }
        if (!empty($ceisaData['cif']) || !empty($ceisaData['fob'])) {
            $updates['total_nilai_valuta'] = (float) ($ceisaData['cif'] ?? $ceisaData['fob']);
        }
        if (!empty($ceisaData['ndbm']) && (float) $ceisaData['ndbm'] > 0) {
            $updates['ndbm_kurs'] = (float) $ceisaData['ndbm'];
        }
        if (!empty($ceisaData['cifRupiah']) && (float) $ceisaData['cifRupiah'] > 0) {
            $updates['total_nilai_idr'] = (float) $ceisaData['cifRupiah'];
        }

        $shipment = app(\App\Services\Shipment\ShipmentWorkflowService::class)
            ->syncShipmentFromCeisaDocument($doc->fresh(), $shipment, false);

        $shipment->update($updates);
        $shipment = $shipment->fresh();

        try {
            $kpi = app(\App\Services\Shipment\WorkflowStepKpiService::class);
            $kpi->ensureInitialized($shipment);

            $isSubmittedOrRegistered = !empty($parsed['nomor_daftar'])
                || !empty($kodeBilling)
                || !empty($jalur)
                || !empty($parsed['sppb_received'])
                || !empty($parsed['spjm_received'])
                || !in_array(strtoupper($status), ['DRAFT', ''], true);

            if ($isSubmittedOrRegistered) {
                $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_05_SUBMIT_CEISA', $actorId, "Submit CEISA tersinkron (Aju: {$doc->nomor_aju}).", false);
                $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_06_RECHECK_CEISA', $actorId, "Data CEISA terverifikasi via tarikan realtime ({$doc->nomor_aju}).", false);
                $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_07_SUBMIT_PIB_FINAL', $actorId, "Status akhir CEISA tersinkron ({$status}).", false);
            }

            if (strtoupper((string) ($parsed['status_billing'] ?? '')) === 'PAID' || !empty($parsed['sppb_received']) || !empty($parsed['spjm_received'])) {
                $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_08_BILLING_BPN', $actorId, "Status pembayaran billing/respon CEISA tersinkron.", false);
            }

            $hasChannelOrFlag = !empty($jalur)
                || !empty($parsed['sppb_received'])
                || !empty($parsed['spjm_received'])
                || !empty($parsed['spjk_received'])
                || !empty($parsed['npd_received'])
                || !empty($parsed['dnp_received'])
                || !empty($parsed['nhi_received'])
                || in_array(strtoupper($status), ['SPPB', 'NPE', 'SPJM', 'MERAH', 'HIJAU', 'KUNING', 'GATE_OUT', 'SELESAI'], true);

            if ($hasChannelOrFlag) {
                $channelText = strtoupper((string) ($jalur ?: $status));
                $flagsLabel = !empty($parsed['detected_flags']) ? ' [' . implode(', ', $parsed['detected_flags']) . ']' : '';
                $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_09_CHANNEL_RESPONSE', $actorId, "Respon penjaluran CEISA tersinkron: {$channelText}{$flagsLabel}.", false);
            }

            if (!empty($parsed['sppb_received'])) {
                $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_10_DONE', $actorId, "SPPB/NPE ({$doc->nomor_sppb_npe}) diterima dari CEISA.", false);
            }
        } catch (\Throwable) {
        }

        return $shipment;
    }

    /**
     * Gabungkan payload CEISA ke raw_payload dokumen lokal tanpa menghapus field yang belum tersedia di respon CEISA.
     */
    protected function mergeCeisaPayload(array $existing, array $ceisaData, array $parsed, string $effectiveAju): array
    {
        $merged = $existing;
        $merged['nomorAju'] = $effectiveAju;

        if (!isset($merged['header']) || !is_array($merged['header'])) {
            $merged['header'] = [];
        }
        $merged['header']['nomorAju'] = $effectiveAju;

        $scalarKeys = [
            'nomorBc11', 'tanggalBc11', 'posBc11', 'subposBc11',
            'kodeTutupPu', 'kodeTps', 'tanggalTiba', 'kodeValuta', 'ndbm', 'ndpbm',
            'cif', 'fob', 'cifRupiah', 'fobRupiah', 'bruto', 'netto',
            'hargaPenyerahan', 'nilaiBarang', 'nilaiIncoterm', 'biayaTambahan', 'biayaPengurang', 'freight', 'asuransi',
            'pelabuhanMuat', 'pelabuhanBongkar', 'pelabuhanTransit', 'pelabuhanTujuan',
            'kodePelMuat', 'kodePelTujuan', 'kodePelEkspor', 'kodeNegaraTujuan',
            'kodeIncoterm', 'kodeJenisNilai', 'kodeCaraBayar', 'kodeJenisImpor', 'kodeJenisProsedur', 'kodeJenisEkspor',
        ];
        $positiveNumericKeys = ['ndbm', 'ndpbm', 'cif', 'fob', 'cifRupiah', 'fobRupiah', 'bruto', 'netto', 'hargaPenyerahan', 'nilaiBarang', 'nilaiIncoterm'];
        foreach ($scalarKeys as $k) {
            if (!array_key_exists($k, $ceisaData) || $ceisaData[$k] === null || $ceisaData[$k] === '') {
                continue;
            }
            if (in_array($k, $positiveNumericKeys, true) && (float) $ceisaData[$k] <= 0 && (float) ($merged[$k] ?? 0) > 0) {
                continue;
            }
            $merged[$k] = $ceisaData[$k];
            $merged['header'][$k] = $ceisaData[$k];
        }
        $incomingKantor = $this->extractKodeKantorFromCeisaData($ceisaData, [], null, false);
        if ($incomingKantor !== '') {
            $merged['kodeKantor'] = $incomingKantor;
        }

        if (!empty($parsed['nomor_daftar'])) {
            $merged['nomorDaftar'] = $parsed['nomor_daftar'];
            $merged['header']['nomorDaftar'] = $parsed['nomor_daftar'];
        }
        if (!empty($parsed['tanggal_daftar'])) {
            $merged['tanggalDaftar'] = $parsed['tanggal_daftar'];
            $merged['header']['tanggalDaftar'] = $parsed['tanggal_daftar'];
        }
        if (!empty($merged['kodeKantor'])) {
            $merged['header']['kodeKantor'] = $merged['kodeKantor'];
        }

        $sectionHasContent = static function (string $section, array $rows): bool {
            if (empty($rows)) {
                return false;
            }
            if ($section === 'entitas') {
                return collect($rows)->contains(fn ($r) => trim((string) ($r['namaEntitas'] ?? '')) !== '');
            }
            if ($section === 'pengangkut') {
                return collect($rows)->contains(fn ($r) => trim((string) ($r['namaPengangkut'] ?? ($r['namaSaranaPengangkut'] ?? ''))) !== '');
            }
            if ($section === 'barang') {
                return collect($rows)->contains(fn ($r) => trim((string) ($r['uraian'] ?? '')) !== '' || trim((string) ($r['posTarif'] ?? '')) !== '');
            }

            return true;
        };

        $arraySections = ['entitas', 'pengangkut', 'kemasan', 'kontainer', 'dokumen', 'barang', 'pungutan', 'bankDevisa', 'kesiapanBarang'];
        foreach ($arraySections as $section) {
            if (!empty($ceisaData[$section]) && is_array($ceisaData[$section])) {
                if (empty($merged[$section]) || $sectionHasContent($section, $ceisaData[$section])) {
                    $merged[$section] = $ceisaData[$section];
                }
            }
        }

        return $merged;
    }

    /**
     * Ekstrak & normalisasi kode Kantor Pabean 6 digit dari response CEISA (root, header, dataStatus, dataRespon)
     * maupun payload tersimpan agar kode 5 digit atau 000000 tidak merusak mapping Kantor Pabean.
     */
    protected function extractKodeKantorFromCeisaData(
        array $ceisaData,
        array $mergedPayload = [],
        ?string $fallback = null,
        bool $allowDefaultFallback = true
    ): string {
        $candidates = [
            $ceisaData['kodeKantor'] ?? null,
            $ceisaData['kode_kantor'] ?? null,
            $ceisaData['header']['kodeKantor'] ?? ($ceisaData['header']['kode_kantor'] ?? null),
        ];

        foreach (['dataStatus', 'dataRespon'] as $listKey) {
            if (!empty($ceisaData[$listKey]) && is_array($ceisaData[$listKey])) {
                foreach ($ceisaData[$listKey] as $row) {
                    if (is_array($row) && !empty($row['kodeKantor'])) {
                        $candidates[] = $row['kodeKantor'];
                    }
                }
            }
        }

        $candidates[] = $mergedPayload['kodeKantor'] ?? null;
        $candidates[] = $mergedPayload['header']['kodeKantor'] ?? null;
        $candidates[] = $fallback;
        if ($allowDefaultFallback) {
            $candidates[] = config('ceisa.company.default_kode_kantor', '040300');
        }

        foreach ($candidates as $cand) {
            $norm = \App\Models\CeisaReference::normalizeKodeKantor($cand);
            if ($norm !== null) {
                return $norm;
            }
        }

        return $allowDefaultFallback ? '040300' : '';
    }

    /**
     * Ekstrak ringkasan entitas lokal & mitra luar negeri dari respon CEISA / merged payload.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string, 3: ?string}
     */
    protected function extractEntitySummary(array $ceisaData, array $mergedPayload, string $docKind): array
    {
        $localName = $ceisaData['namaImportir'] ?? $ceisaData['namaEksportir'] ?? null;
        $localNpwp = $ceisaData['npwpImportir'] ?? $ceisaData['npwpEksportir'] ?? null;
        $foreignName = $ceisaData['namaPemasok'] ?? $ceisaData['namaPembeli'] ?? $ceisaData['namaMitra'] ?? null;
        $foreignCountry = $ceisaData['negaraPemasok'] ?? $ceisaData['negaraPembeli'] ?? $ceisaData['negaraTujuan'] ?? null;

        $entitas = is_array($mergedPayload['entitas'] ?? null) ? $mergedPayload['entitas'] : [];
        foreach ($entitas as $ent) {
            if (!is_array($ent)) {
                continue;
            }
            $kodeEnt = (string) ($ent['kodeEntitas'] ?? '');
            if ((($docKind === '20' && in_array($kodeEnt, ['1', '7'], true)) || ($docKind === '30' && in_array($kodeEnt, ['2', '7'], true)))) {
                $localName = $localName ?: ($ent['namaEntitas'] ?? null);
                $localNpwp = $localNpwp ?: ($ent['nomorIdentitas'] ?? null);
            }
            if (in_array($kodeEnt, ['5', '6', '8', '9', '10'], true)) {
                $foreignName = $foreignName ?: ($ent['namaEntitas'] ?? null);
                $foreignCountry = $foreignCountry ?: ($ent['kodeNegara'] ?? null);
            }
        }

        return [$localName, $localNpwp, $foreignName, $foreignCountry];
    }

    protected function pickPositiveFloat(mixed $incoming, mixed $fallback): ?float
    {
        if ($incoming !== null && $incoming !== '' && (float) $incoming > 0) {
            return (float) $incoming;
        }

        return $fallback !== null ? (float) $fallback : null;
    }

    /**
     * Tarik massal sinkronisasi seluruh dokumen CEISA aktif yang belum SPPB / NPE
     */
    public function syncAllActiveDocuments(bool $includeCompleted = false): array
    {
        $query = CeisaDocument::query()->latest();
        if (!$includeCompleted) {
            $query->whereNotIn('status', ['SPPB', 'NPE', 'REJECT']);
        }

        $activeDocs = $query->limit(50)->get();

        $syncedCount = 0;
        $failedCount = 0;

        foreach ($activeDocs as $doc) {
            try {
                $res = $this->syncByNomorAju($doc->nomor_aju, true);
                if ($res['success'] ?? false) {
                    $syncedCount++;
                } else {
                    $failedCount++;
                }
            } catch (\Throwable $e) {
                $failedCount++;
                Log::warning("Gagal auto-sync CEISA aju {$doc->nomor_aju}: " . $e->getMessage());
            }
        }

        return [
            'total_active' => $activeDocs->count(),
            'synced' => $syncedCount,
            'failed' => $failedCount,
        ];
    }

    /**
     * Tarik SEMUA data referensi & dokumen dari CEISA 4.0 ke Genie sekaligus:
     * 1. Dokumen Pabean (BC 2.0 / BC 3.0) & Shipment terkait
     * 2. Kurs Pajak / NDPBM Valuta Asing Utama
     * 3. Master Pos Tarif HS Code & Regulasi Lartas BTKI
     */
    public function syncAllFromCeisa(bool $includeKurs = true, bool $includeHsCodes = true): array
    {
        $documents = $this->syncAllActiveDocuments(true);

        $kursSummary = [
            'synced' => 0,
            'sources' => [],
        ];
        if ($includeKurs) {
            $rates = app(CeisaKursService::class)->syncMajorRates(true);
            $kursSummary['synced'] = count($rates);
            $kursSummary['rates'] = $rates;
            $kursSummary['sources'] = array_values(array_unique(array_map(fn ($r) => $r['source'] ?? 'UNKNOWN', $rates)));
        }

        $hsSummary = ['success' => true, 'total_in_db' => 0, 'regulations_synced' => 0];
        if ($includeHsCodes) {
            $hsSummary = app(CeisaBtkiTariffSyncService::class)->syncFromBtkiRegistry(true);
        }

        return [
            'success' => true,
            'mode' => config('ceisa.api.mock_mode') ? 'SANDBOX / MOCK' : 'LIVE PRODUCTION',
            'documents' => $documents,
            'kurs' => $kursSummary,
            'hs_codes' => $hsSummary,
        ];
    }

    /**
     * Petakan status/respon/jalur CEISA ke tahapan workflow Shipment di Genie
     * (CEISA_SUBMITTED -> BILLING_ISSUED -> TRAFFIC_HOLD / TRAFFIC_SPPB -> TRAFFIC_GATE_OUT).
     */
    public static function resolveShipmentStage(
        ?string $status,
        ?string $jalur = null,
        ?string $kodeBilling = null,
        ?string $currentStage = null,
        bool $isExport = false
    ): string {
        $upperStatus = strtoupper(trim((string) $status));
        $upperJalur = strtoupper(trim((string) $jalur));

        // Pertahankan tahapan pasca-kepabeanan jika sudah selesai di TPS/gudang/keuangan
        if (in_array($currentStage, ['TRAFFIC_GATE_OUT', 'GATE_OUT', 'DELIVERED', 'DELIVERED_POD', 'INVOICED_P19', 'COMPLETED'], true)) {
            return $currentStage;
        }

        if (in_array($upperStatus, ['GATE_OUT', 'GATE OUT', 'SPPB_GATE_OUT', 'SELESAI'], true)) {
            return 'TRAFFIC_GATE_OUT';
        }

        if (in_array($upperStatus, ['SPPB', 'NPE'], true)) {
            return $isExport ? 'NPE_ISSUED' : 'TRAFFIC_SPPB';
        }

        if ($upperJalur === 'MERAH' || $upperJalur === 'HOLD' || str_contains($upperStatus, 'SPJM') || str_contains($upperStatus, 'PERIKSA') || str_contains($upperStatus, 'NHI') || str_contains($upperStatus, 'HOLD')) {
            return 'TRAFFIC_HOLD';
        }

        if (str_contains($upperStatus, 'REJECT')) {
            if (in_array($currentStage, ['DO_PROCESSING', 'DO_RELEASED'], true)) {
                return $currentStage;
            }

            return !empty($kodeBilling) ? 'BILLING_ISSUED' : 'CEISA_SUBMITTED';
        }

        if (in_array($currentStage, ['DO_PROCESSING', 'DO_RELEASED'], true)) {
            return $currentStage;
        }

        if ($upperStatus === 'BILLING' || !empty($kodeBilling)) {
            return 'BILLING_ISSUED';
        }

        return 'CEISA_SUBMITTED';
    }

    /**
     * Normalisasi dan parsing response CEISA 4.0 (/status/{nomorAju}),
     * termasuk array dataStatus (kodeProses) dan dataRespon (2003 SPPB, 2020 BILLING, SPJM, NPD, SPTNP)
     * yang sering dikembalikan dalam urutan tidak kronologis.
     */
    public static function parseCeisaStatusResponse(array $ceisaData, string $jenisDokumen = '20'): array
    {
        $nomorDaftar = $ceisaData['nomorDaftar'] ?? null;
        $tanggalDaftar = self::normalizeCeisaDate($ceisaData['tanggalDaftar'] ?? null);
        $jalur = $ceisaData['jalur'] ?? null;

        // 1. Urutkan dataStatus secara kronologis berdasarkan waktuStatus
        $dataStatus = is_array($ceisaData['dataStatus'] ?? null) ? $ceisaData['dataStatus'] : [];
        usort($dataStatus, function ($a, $b) {
            return strcmp((string) ($a['waktuStatus'] ?? ''), (string) ($b['waktuStatus'] ?? ''));
        });

        $hasPaymentVerification = false;
        $hasBillingStatus = false;
        $hasConfirmedPayment = false;
        $hasGateOut = false;
        $hasSelesai = false;
        $hasSpjmStatus = false;
        $hasSptnpStatus = false;
        $hasRejectStatus = false;
        $latestStatusItem = null;

        foreach ($dataStatus as $item) {
            if (!empty($item['nomorDaftar'])) {
                $nomorDaftar = $item['nomorDaftar'];
            }
            if (!empty($item['tanggalDaftar'])) {
                $tanggalDaftar = self::normalizeCeisaDate($item['tanggalDaftar']) ?? $tanggalDaftar;
            }

            $kodeProses = trim((string) ($item['kodeProses'] ?? $item['kodeStatus'] ?? ''));
            $ketUpper = strtoupper((string) ($item['keterangan'] ?? ''));

            if (
                in_array($kodeProses, ['200', '201', '205', '210', '220', '230', '240'], true)
                || str_contains($ketUpper, 'BILLING')
                || str_contains($ketUpper, 'BILING')
                || str_contains($ketUpper, 'SSPCP')
                || str_contains($ketUpper, 'PENAGIHAN')
                || str_contains($ketUpper, 'WAITING PAYMENT')
                || str_contains($ketUpper, 'MENUNGGU PEMBAYARAN')
                || str_contains($ketUpper, 'PAYMENT VERIFICATION')
            ) {
                $hasBillingStatus = true;
            }
            if (
                str_contains($ketUpper, 'LUNAS')
                || str_contains($ketUpper, 'TELAH DIBAYAR')
                || str_contains($ketUpper, 'SUDAH DIBAYAR')
                || str_contains($ketUpper, 'PEMBAYARAN TERVERIFIKASI')
                || str_contains($ketUpper, 'BILLING TERVERIFIKASI')
                || str_contains($ketUpper, 'PEMBAYARAN DITERIMA')
                || str_contains($ketUpper, 'PEMBAYARAN BERHASIL')
                || str_contains($ketUpper, 'PAYMENT CONFIRMED')
                || str_contains($ketUpper, 'PAYMENT SUCCESS')
                || str_contains($ketUpper, 'VALIDASI PEMBAYARAN SELESAI')
                || str_contains($ketUpper, 'BPN')
                || str_contains($ketUpper, 'NTPN')
            ) {
                $hasPaymentVerification = true;
                $hasConfirmedPayment = true;
            }
            if ($kodeProses === '501' || str_contains($ketUpper, 'GATE OUT')) {
                $hasGateOut = true;
            }
            if ($kodeProses === '800' || str_contains($ketUpper, 'SELESAI')) {
                $hasSelesai = true;
            }
            if (str_contains($ketUpper, 'SPJM') || str_contains($ketUpper, 'PEMERIKSAAN FISIK')) {
                $hasSpjmStatus = true;
            }
            if ($kodeProses === '440' || str_contains($ketUpper, 'SPTNP')) {
                $hasSptnpStatus = true;
            }
            if ($kodeProses === '120' || str_contains($ketUpper, 'REJECT') || str_contains($ketUpper, 'PENOLAKAN') || str_contains($ketUpper, 'DITOLAK')) {
                $hasRejectStatus = true;
            } elseif (
                in_array($kodeProses, ['200', '201', '205', '210', '220', '230', '240', '400', '501', '800'], true)
                || str_contains($ketUpper, 'SPPB')
                || str_contains($ketUpper, 'NPE')
                || str_contains($ketUpper, 'SPJM')
            ) {
                $hasRejectStatus = false;
            }

            $latestStatusItem = $item;
        }

        // 2. Urutkan & pindai seluruh dataRespon (tidak hanya elemen terakhir!)
        $dataRespon = is_array($ceisaData['dataRespon'] ?? null) ? $ceisaData['dataRespon'] : [];
        usort($dataRespon, function ($a, $b) {
            $tA = (string) ($a['waktuRespon'] ?? $a['tanggalRespon'] ?? '');
            $tB = (string) ($b['waktuRespon'] ?? $b['tanggalRespon'] ?? '');
            return strcmp($tA, $tB);
        });

        $hasSppbNpe = false;
        $sppbNpeType = ($jenisDokumen === '30') ? 'NPE' : 'SPPB';
        $nomorSppbNpe = null;
        $tanggalSppbNpe = null;
        $hasSpjm = false;
        $spjmTicket = null;
        $spjmReceivedAt = null;
        $hasSpjk = false;
        $hasNpd = false;
        $npdNumber = null;
        $hasDnp = false;
        $dnpNumber = null;
        $hasNhi = false;
        $nhiNumber = null;
        $hasSptnp = false;
        $hasReject = false;
        $latestRejectSummary = null;
        $hasBillingRespon = false;
        $billingObjRoot = is_array($ceisaData['billing'] ?? null)
            ? $ceisaData['billing']
            : (is_array($ceisaData['dataBilling'] ?? null)
                ? $ceisaData['dataBilling']
                : (is_array($ceisaData['responBilling'] ?? null) ? $ceisaData['responBilling'] : []));
        $rootBillingExtract = self::extractBillingFromResponseItem(array_merge($ceisaData, $billingObjRoot), '', null);
        $kodeBilling = $rootBillingExtract['kode_billing'];
        $kodeBillingSptnp = null;
        $totalBilling = (float) ($rootBillingExtract['total_billing'] ?? 0);
        $tglBillingExpired = $rootBillingExtract['tgl_jatuh_tempo_billing'] ?? ($ceisaData['tglJatuhTempoBilling'] ?? null);
        $billingPdfPath = null;

        foreach ($dataRespon as $respon) {
            if (!is_array($respon)) {
                continue;
            }
            $kode = strtoupper(trim((string) ($respon['kodeRespon'] ?? '')));
            $ket = strtoupper(trim((string) ($respon['keterangan'] ?? '')));
            $noResp = !empty($respon['nomorRespon']) ? trim((string) $respon['nomorRespon']) : null;
            $respDate = self::normalizeCeisaDate($respon['tanggalRespon'] ?? $respon['waktuRespon'] ?? null);
            $pesanRaw = $respon['pesan'] ?? '';
            $pesanText = is_array($pesanRaw)
                ? implode("\n", array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $pesanRaw))
                : (string) $pesanRaw;

            $isExplicitBillingKode = in_array($kode, ['BILLING', 'E-BILLING', 'EBILLING', 'SSPCP', 'BPN', '200', '201', '205', '210', '2000', '2020', '2021', '2022', '2028'], true);
            $isExplicitBillingKet = str_contains($ket, 'BILLING')
                || str_contains($ket, 'BILING')
                || str_contains($ket, 'SSPCP')
                || str_contains($ket, 'TAGIHAN')
                || str_contains($ket, 'SIMPONI')
                || str_contains($ket, 'MPN');
            $isBillingItem = $isExplicitBillingKode || $isExplicitBillingKet;

            $pesanUpper = strtoupper($pesanText);
            $isRejectRespon = str_contains($ket, 'REJECT')
                || str_contains($ket, 'PENOLAKAN')
                || str_contains($ket, 'TOLAK')
                || ($kode === '2001' && (
                    str_contains($pesanUpper, 'REJECT')
                    || str_contains($pesanUpper, 'PENOLAKAN')
                    || str_contains($pesanUpper, 'TIDAK VALID')
                ));

            if ($isRejectRespon) {
                $hasReject = true;
                $cleanRejectPesan = trim((string) preg_replace('/\s+/', ' ', $pesanText));
                if ($cleanRejectPesan !== '') {
                    $latestRejectSummary = \Illuminate\Support\Str::limit($cleanRejectPesan, 140);
                }
            } elseif ($kode === 'SPPB' || $kode === 'NPE' || $kode === '2003' || str_contains($ket, 'SPPB') || str_contains($ket, 'NPE')) {
                $hasSppbNpe = true;
                $hasReject = false;
                $sppbNpeType = ($kode === 'NPE' || str_contains($ket, 'NPE')) ? 'NPE' : 'SPPB';
                if ($noResp) {
                    $nomorSppbNpe = $noResp;
                }
                $tanggalSppbNpe = $respDate ?? $tanggalSppbNpe;
            } elseif ($kode === 'SPJM' || str_contains($ket, 'SPJM') || str_contains($ket, 'PEMERIKSAAN FISIK') || ($kode === '2001' && !$hasRejectStatus)) {
                $hasSpjm = true;
                $hasReject = false;
                $spjmTicket = $noResp ?: $spjmTicket;
                $spjmReceivedAt = $respDate ?? $spjmReceivedAt;
            } elseif ($kode === 'SPJK' || $kode === '2002' || str_contains($ket, 'SPJK') || str_contains($ket, 'JALUR KUNING')) {
                $hasSpjk = true;
                $hasReject = false;
            } elseif ($kode === 'NPD' || $kode === '2010' || $kode === '2011' || str_contains($ket, 'NPD') || str_contains($ket, 'NOTA PERMINTAAN DOKUMEN')) {
                $hasNpd = true;
                $npdNumber = $noResp ?: $npdNumber;
            } elseif ($kode === 'DNP' || $kode === 'INP' || $kode === '2012' || str_contains($ket, 'DNP') || str_contains($ket, 'DEKLARASI NILAI PABEAN') || str_contains($ket, 'INFORMASI NILAI PABEAN')) {
                $hasDnp = true;
                $dnpNumber = $noResp ?: $dnpNumber;
            } elseif ($kode === 'NHI' || $kode === '2015' || str_contains($ket, 'NHI') || str_contains($ket, 'NOTA HASIL INTELIJEN')) {
                $hasNhi = true;
                $nhiNumber = $noResp ?: $nhiNumber;
            } elseif ($isBillingItem) {
                $isSptnpBilling = str_contains($ket, 'SPTNP') || $kode === '2028';
                $hasBillingRespon = $hasBillingRespon || !$isSptnpBilling;
                if (!$isSptnpBilling) {
                    $hasReject = false;
                }
                $extracted = self::extractBillingFromResponseItem($respon, $pesanText . "\n" . $ket, $noResp);

                if ($isSptnpBilling) {
                    $kodeBillingSptnp = $extracted['kode_billing'] ?? $kodeBillingSptnp;
                } else {
                    $kodeBilling = $extracted['kode_billing'] ?? $kodeBilling;
                    if (($extracted['total_billing'] ?? 0) > 0) {
                        $totalBilling = $extracted['total_billing'];
                    }
                    if (!empty($extracted['tgl_jatuh_tempo_billing'])) {
                        $tglBillingExpired = $extracted['tgl_jatuh_tempo_billing'];
                    }
                    if (!empty($respon['pdf']) && is_string($respon['pdf'])) {
                        $billingPdfPath = trim($respon['pdf']);
                    }
                }
            } elseif ($kode === '2026' || str_contains($ket, 'SPTNP')) {
                $hasSptnp = true;
            }

            // Fallback umum: billing code tersembunyi di key JSON item respon atau teks pesan (termasuk respon dengan kode umum)
            if (!$kodeBilling || $totalBilling <= 0) {
                $fallbackExtract = self::extractBillingFromResponseItem(
                    $respon,
                    $pesanText . "\n" . $ket,
                    (!$isExplicitBillingKode && $noResp && preg_match('/^82\d{13}$/', $noResp)) ? $noResp : null
                );
                if (!$kodeBilling && !empty($fallbackExtract['kode_billing'])) {
                    $hasBillingRespon = true;
                    $kodeBilling = $fallbackExtract['kode_billing'];
                }
                if ($totalBilling <= 0 && ($fallbackExtract['total_billing'] ?? 0) > 0) {
                    $totalBilling = $fallbackExtract['total_billing'];
                }
                if (empty($tglBillingExpired) && !empty($fallbackExtract['tgl_jatuh_tempo_billing'])) {
                    $tglBillingExpired = $fallbackExtract['tgl_jatuh_tempo_billing'];
                }
                if (!empty($respon['pdf']) && is_string($respon['pdf']) && !$billingPdfPath && ($isBillingItem || $kodeBilling)) {
                    $billingPdfPath = trim($respon['pdf']);
                }
            }
        }

        // Fallback struktur billing/sppb/npe & flag langsung jika dikirim oleh respon/simulator CEISA
        if (!empty($ceisaData['spjmReceived']) || !empty($ceisaData['spjm_received'])) {
            $hasSpjm = true;
            $spjmTicket = $ceisaData['spjmTicket'] ?? $spjmTicket;
        }
        if (!empty($ceisaData['spjkReceived']) || !empty($ceisaData['spjk_received'])) {
            $hasSpjk = true;
        }
        if (!empty($ceisaData['npdReceived']) || !empty($ceisaData['npd_received'])) {
            $hasNpd = true;
        }
        if (!empty($ceisaData['dnpReceived']) || !empty($ceisaData['dnp_received'])) {
            $hasDnp = true;
        }
        if (!empty($ceisaData['nhiReceived']) || !empty($ceisaData['nhi_received'])) {
            $hasNhi = true;
        }

        if (!empty($ceisaData['billing']) && is_array($ceisaData['billing'])) {
            $kodeBilling = $ceisaData['billing']['kodeBilling'] ?? $kodeBilling;
            if ((float) ($ceisaData['billing']['totalNominal'] ?? 0) > 0) {
                $totalBilling = (float) $ceisaData['billing']['totalNominal'];
            }
            $tglBillingExpired = $ceisaData['billing']['tglKadaluarsa'] ?? $tglBillingExpired;
        }
        if (!empty($ceisaData['sppb']) && is_array($ceisaData['sppb'])) {
            $hasSppbNpe = true;
            $sppbNpeType = 'SPPB';
            $nomorSppbNpe = $ceisaData['sppb']['nomorSppb'] ?? $nomorSppbNpe;
            $tanggalSppbNpe = self::normalizeCeisaDate($ceisaData['sppb']['tanggalSppb'] ?? null) ?? $tanggalSppbNpe;
        }
        if (!empty($ceisaData['npe']) && is_array($ceisaData['npe'])) {
            $hasSppbNpe = true;
            $sppbNpeType = 'NPE';
            $nomorSppbNpe = $ceisaData['npe']['nomorNpe'] ?? $nomorSppbNpe;
            $tanggalSppbNpe = self::normalizeCeisaDate($ceisaData['npe']['tanggalNpe'] ?? null) ?? $tanggalSppbNpe;
        }

        // 3. Tentukan status billing (pembayaran PIB/PEB utama)
        $explicitPayStatus = $ceisaData['billing']['statusBayar'] ?? null;
        if ($explicitPayStatus) {
            $statusBilling = strtoupper((string) $explicitPayStatus);
        } elseif ($hasConfirmedPayment || $hasSppbNpe || $hasGateOut || $hasSelesai || $hasSpjm || $hasSpjk) {
            $statusBilling = 'PAID';
        } else {
            $statusBilling = 'UNPAID';
        }

        // 4. Tentukan status dokumen pabean (hindari menyimpan wrapper API "Success" atau menandai menunggu bayar sebagai PAID)
        $rawApiStatus = trim((string) ($ceisaData['status'] ?? ''));
        $isWrapperSuccess = in_array(strtolower($rawApiStatus), ['success', 'true', 'ok', ''], true);

        if ($hasGateOut || $hasSelesai) {
            $status = 'GATE_OUT';
        } elseif ($hasSppbNpe) {
            $status = $sppbNpeType;
        } elseif ($hasSpjm || $hasSpjmStatus) {
            $status = 'SPJM';
        } elseif ($hasNhi) {
            $status = 'HOLD';
        } elseif ($hasSpjk) {
            $status = 'JALUR_KUNING';
        } elseif ($hasReject || $hasRejectStatus) {
            $status = 'REJECT';
        } elseif (($hasBillingRespon || !empty($kodeBilling) || $hasBillingStatus) && $statusBilling !== 'PAID') {
            $status = 'BILLING';
        } elseif ($latestStatusItem) {
            $kodeProses = strtoupper(trim((string) ($latestStatusItem['kodeStatus'] ?? $latestStatusItem['kodeProses'] ?? '')));
            $status = match ($kodeProses) {
                '001' => 'DRAFT',
                '104', '105', '106', '110' => 'SUBMITTED',
                '200', '201', '205', '210', '220', '230', '240' => ($statusBilling === 'PAID' ? 'PAID' : 'BILLING'),
                '400' => 'PERIKSA',
                '440' => 'SPTNP',
                default => ($kodeProses !== '' ? $kodeProses : ($isWrapperSuccess ? 'SUBMITTED' : $rawApiStatus)),
            };
        } else {
            $status = $isWrapperSuccess ? 'SUBMITTED' : $rawApiStatus;
        }

        // 5. Ringkasan deskripsi yang informatif
        $descParts = [];
        if ($hasGateOut || $hasSelesai) {
            $descParts[] = $hasSelesai ? 'Selesai Proses / Gate Out TPS' : 'Gate Out TPS';
        }
        if ($hasSppbNpe) {
            $descParts[] = $nomorSppbNpe ? "{$sppbNpeType} ({$nomorSppbNpe})" : $sppbNpeType;
        }
        if ($hasSpjm || $hasSpjmStatus) {
            $descParts[] = $spjmTicket ? "SPJM ({$spjmTicket})" : 'SPJM';
        }
        if ($hasSpjk) {
            $descParts[] = 'SPJK';
        }
        if ($hasNpd) {
            $descParts[] = 'NPD';
        }
        if ($hasDnp) {
            $descParts[] = 'DNP';
        }
        if ($hasNhi) {
            $descParts[] = 'NHI';
        }
        if ($hasSptnp || $hasSptnpStatus) {
            $descParts[] = 'SPTNP';
        }
        if ($hasBillingRespon || $hasBillingStatus || $kodeBilling) {
            $descParts[] = $kodeBilling ? "Billing MPN G3 ({$kodeBilling})" : 'Menunggu Pembayaran Billing';
        }
        if ($hasReject || $hasRejectStatus) {
            $descParts[] = $latestRejectSummary ? "REJECT CEISA ({$latestRejectSummary})" : 'REJECT CEISA';
        }
        $statusDescription = !empty($descParts)
            ? implode(' • ', $descParts)
            : ($latestStatusItem['keterangan'] ?? $ceisaData['keterangan'] ?? 'Disinkronkan dari CEISA 4.0');

        // 6. Inferensi jalur jika tidak dikirim langsung oleh CEISA
        if (!$jalur) {
            if ($hasSpjm || $hasSpjmStatus) {
                $jalur = 'MERAH';
            } elseif ($hasNhi && !$hasSppbNpe) {
                $jalur = 'HOLD';
            } elseif ($hasSpjk) {
                $jalur = 'KUNING';
            } elseif ($hasSppbNpe) {
                $jalur = 'HIJAU';
            }
        }
        if ($status === 'REJECT') {
            $jalur = null;
        }

        $detectedFlags = array_values(array_unique(array_filter([
            ($hasBillingRespon || $kodeBilling || $kodeBillingSptnp) ? 'BILLING' : null,
            ($hasSpjm || $hasSpjmStatus) ? 'SPJM' : null,
            $hasSpjk ? 'SPJK' : null,
            $hasNpd ? 'NPD' : null,
            $hasDnp ? 'DNP' : null,
            $hasNhi ? 'NHI' : null,
            $hasSppbNpe ? $sppbNpeType : null,
            ($hasSptnp || $hasSptnpStatus) ? 'SPTNP' : null,
        ])));

        return [
            'status' => $status,
            'status_description' => $statusDescription,
            'nomor_daftar' => $nomorDaftar,
            'tanggal_daftar' => $tanggalDaftar,
            'jalur' => $jalur,
            'nomor_sppb_npe' => $nomorSppbNpe,
            'tanggal_sppb_npe' => $tanggalSppbNpe,
            'kode_billing' => $kodeBilling ?? $kodeBillingSptnp,
            'total_billing' => $totalBilling,
            'tgl_jatuh_tempo_billing' => $tglBillingExpired,
            'status_billing' => $statusBilling,
            'has_billing_response' => $hasBillingRespon || $hasBillingStatus || $hasConfirmedPayment || !empty($kodeBilling) || !empty($kodeBillingSptnp),
            'billing_pdf_path' => $billingPdfPath,
            'sppb_received' => $hasSppbNpe,
            'spjm_received' => $hasSpjm || $hasSpjmStatus,
            'spjm_ticket' => $spjmTicket,
            'spjm_received_at' => $spjmReceivedAt,
            'spjk_received' => $hasSpjk,
            'npd_received' => $hasNpd,
            'npd_number' => $npdNumber,
            'dnp_received' => $hasDnp,
            'dnp_number' => $dnpNumber,
            'nhi_received' => $hasNhi,
            'nhi_number' => $nhiNumber,
            'has_sptnp' => $hasSptnp || $hasSptnpStatus,
            'detected_flags' => $detectedFlags,
        ];
    }

    /**
     * Ekstrak kode billing, nominal, & jatuh tempo dari item dataRespon dan teks `pesan`.
     *
     * @return array{kode_billing: ?string, total_billing: float, tgl_jatuh_tempo_billing: ?string}
     */
    protected static function extractBillingFromResponseItem(array $respon, string $pesanText, ?string $noResp): array
    {
        $nested = array_merge(
            is_array($respon['billing'] ?? null) ? $respon['billing'] : [],
            is_array($respon['dataBilling'] ?? null) ? $respon['dataBilling'] : [],
            is_array($respon['responBilling'] ?? null) ? $respon['responBilling'] : [],
            is_array($respon['data'] ?? null) ? $respon['data'] : []
        );
        $source = array_merge($respon, $nested);

        $kode = null;
        foreach ([
            $source['kodeBilling'] ?? null,
            $source['nomorBilling'] ?? null,
            $source['noBilling'] ?? null,
            $source['idBilling'] ?? null,
            $source['kdBilling'] ?? null,
            $source['kodeBayar'] ?? null,
            $source['kodeBillingSimponi'] ?? null,
            $source['billingCode'] ?? null,
            $source['kode_billing'] ?? null,
            $source['nomor_billing'] ?? null,
            $noResp,
        ] as $cand) {
            if ($cand !== null) {
                $cleanCand = preg_replace('/\s+/', '', trim((string) $cand));
                if ($cleanCand !== '' && $cleanCand !== '-') {
                    $kode = $cleanCand;
                    break;
                }
            }
        }

        $total = 0.0;
        foreach ([
            'nilaiTagihan',
            'totalTagihan',
            'totalNominal',
            'totalBayar',
            'totalBilling',
            'totalPungutan',
            'jumlahTagihan',
            'nominal',
            'total_billing',
        ] as $numKey) {
            if (isset($source[$numKey]) && (float) $source[$numKey] > 0) {
                $total = (float) $source[$numKey];
                break;
            }
        }

        $expired = $source['tglKadaluarsa']
            ?? $source['tanggalJatuhTempo']
            ?? $source['tglJatuhTempo']
            ?? $source['tglJatuhTempoBilling']
            ?? $source['expiredDate']
            ?? $source['tglAkhirBilling']
            ?? null;

        if ($pesanText !== '') {
            if ($kode === null) {
                if (preg_match('/(?:kode|nomor|no\.?|id)\s*(?:billing|biling|pembayaran|simponi)(?:\s*\([^)]+\))?\s*[:=\-]?\s*(\d[\d\s]{10,22}\d)/i', $pesanText, $m)) {
                    $digitsOnly = preg_replace('/\s+/', '', $m[1]);
                    if (strlen((string) $digitsOnly) >= 12 && strlen((string) $digitsOnly) <= 20) {
                        $kode = $digitsOnly;
                    }
                } elseif (preg_match('/\b(82\d{13})\b/', $pesanText, $m)) {
                    $kode = $m[1];
                }
            }

            if ($total <= 0 && preg_match('/(?:total|jumlah|nominal|nilai)\s*(?:bayar|tagihan|billing|pungutan|setoran)?\s*[:=\-]?\s*(?:rp\.?\s*|idr\s*)?([\d.,]+)/i', $pesanText, $m)) {
                $parsedNum = self::parseIndonesianCurrency($m[1]);
                if ($parsedNum > 0) {
                    $total = $parsedNum;
                }
            }

            if (!$expired && preg_match('/(?:jatuh\s*tempo|kadaluarsa|berlaku\s*(?:s\.?d\.?|hingga)|expired)\s*[:=\-]?\s*(\d{2}[-\/]\d{2}[-\/]\d{4}|\d{4}[-\/]\d{2}[-\/]\d{2})/i', $pesanText, $m)) {
                $expired = self::normalizeCeisaDate(str_replace('/', '-', $m[1]));
            }
        }

        return [
            'kode_billing' => $kode,
            'total_billing' => $total,
            'tgl_jatuh_tempo_billing' => $expired,
        ];
    }

    /**
     * Jika status CEISA menandakan Billing telah terbit namun `kode_billing` belum ada di JSON `/status/{nomorAju}`,
     * coba tarik & parsing PDF respon (`/download-respon?path=...`) atau endpoint `/respon/billing/{nomorAju}`.
     */
    public function enrichBillingFromCeisaApi(string $nomorAju, array $parsed): array
    {
        if (!empty($parsed['kode_billing'])) {
            return $parsed;
        }

        $statusUpper = strtoupper((string) ($parsed['status'] ?? ''));
        $shouldTryBillingLookup = !empty($parsed['has_billing_response'])
            || !empty($parsed['billing_pdf_path'])
            || !empty($parsed['nomor_daftar'])
            || !in_array($statusUpper, ['DRAFT', 'REJECT', ''], true);

        if (!$shouldTryBillingLookup) {
            return $parsed;
        }

        if ((bool) config('ceisa.api.mock_mode', false)) {
            return $parsed;
        }

        // 1. Coba unduh & ekstrak teks PDF respon 2020 (Billing SSPCP) jika path tersedia
        if (!empty($parsed['billing_pdf_path'])) {
            try {
                $dlEndpoint = config('ceisa.endpoints.download_respon', '/download-respon');
                $pdfRes = $this->clientService->downloadBinary($dlEndpoint, ['path' => $parsed['billing_pdf_path']], $nomorAju);
                if (!empty($pdfRes['success']) && !empty($pdfRes['content'])) {
                    $parser = new \Smalot\PdfParser\Parser();
                    $text = $parser->parseContent($pdfRes['content'])->getText();
                    $extracted = self::extractBillingFromResponseItem([], $text, null);
                    if (!empty($extracted['kode_billing'])) {
                        $parsed['kode_billing'] = $extracted['kode_billing'];
                    }
                    if (($extracted['total_billing'] ?? 0) > 0 && (float) ($parsed['total_billing'] ?? 0) <= 0) {
                        $parsed['total_billing'] = $extracted['total_billing'];
                    }
                    if (!empty($extracted['tgl_jatuh_tempo_billing']) && empty($parsed['tgl_jatuh_tempo_billing'])) {
                        $parsed['tgl_jatuh_tempo_billing'] = $extracted['tgl_jatuh_tempo_billing'];
                    }
                }
            } catch (\Throwable $e) {
                Log::info("Best-effort parsing PDF billing CEISA dilewati ({$nomorAju}): " . $e->getMessage());
            }
        }

        // 2. Fallback: panggil endpoint khusus respon billing bila kode_billing masih kosong
        if (empty($parsed['kode_billing'])) {
            try {
                $billingBase = rtrim((string) config('ceisa.endpoints.respon_billing', '/respon/billing'), '/');
                $billingRes = $this->clientService->send('GET', $billingBase . '/' . $nomorAju, [], $nomorAju);
                if (!empty($billingRes['success']) && is_array($billingRes['data'] ?? null)) {
                    $bData = is_array($billingRes['data']['data'] ?? null)
                        ? $billingRes['data']['data']
                        : (is_array($billingRes['data']['item'] ?? null) ? $billingRes['data']['item'] : $billingRes['data']);
                    if (isset($bData[0]) && is_array($bData[0])) {
                        $bData = $bData[0];
                    }
                    $extracted = self::extractBillingFromResponseItem(
                        $bData,
                        json_encode($bData) ?: '',
                        !empty($bData['nomorRespon']) ? (string) $bData['nomorRespon'] : null
                    );
                    if (!empty($extracted['kode_billing'])) {
                        $parsed['kode_billing'] = $extracted['kode_billing'];
                    }
                    if (($extracted['total_billing'] ?? 0) > 0 && (float) ($parsed['total_billing'] ?? 0) <= 0) {
                        $parsed['total_billing'] = $extracted['total_billing'];
                    }
                    if (!empty($extracted['tgl_jatuh_tempo_billing']) && empty($parsed['tgl_jatuh_tempo_billing'])) {
                        $parsed['tgl_jatuh_tempo_billing'] = $extracted['tgl_jatuh_tempo_billing'];
                    }
                }
            } catch (\Throwable $e) {
                Log::info("Best-effort query respon billing CEISA dilewati ({$nomorAju}): " . $e->getMessage());
            }
        }

        if (!empty($parsed['kode_billing'])) {
            $parsed['has_billing_response'] = true;
            if (str_starts_with((string) ($parsed['status_description'] ?? ''), 'Menunggu Pembayaran Billing')) {
                $parsed['status_description'] = str_replace(
                    'Menunggu Pembayaran Billing',
                    "Billing MPN G3 ({$parsed['kode_billing']})",
                    (string) $parsed['status_description']
                );
            } elseif (!str_contains((string) ($parsed['status_description'] ?? ''), (string) $parsed['kode_billing'])) {
                $parsed['status_description'] = trim((string) ($parsed['status_description'] ?? '')) !== ''
                    ? "{$parsed['status_description']} • Billing MPN G3 ({$parsed['kode_billing']})"
                    : "Billing MPN G3 ({$parsed['kode_billing']})";
            }
            if (strtoupper((string) ($parsed['status'] ?? '')) === 'SUBMITTED' && strtoupper((string) ($parsed['status_billing'] ?? 'UNPAID')) !== 'PAID') {
                $parsed['status'] = 'BILLING';
            }
        }

        return $parsed;
    }

    protected static function parseIndonesianCurrency(string $raw): float
    {
        $clean = trim($raw);
        if ($clean === '') {
            return 0.0;
        }
        // Contoh: "18.500.000,00" atau "18.500.000" vs "18500000.00"
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $clean)) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $clean)) {
            $clean = str_replace(',', '', $clean);
        } else {
            $clean = str_replace(',', '.', preg_replace('/[^\d,\.]/', '', $clean) ?: '0');
        }

        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    protected static function normalizeCeisaDate(?string $value): ?string
    {
        if (!$value) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        try {
            // Format CEISA Indonesia sering "01-10-2026" (d-m-Y) atau "2026-10-01 13:56:00"
            if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $trimmed)) {
                return \Carbon\Carbon::createFromFormat('d-m-Y', $trimmed)->format('Y-m-d');
            }
            return \Carbon\Carbon::parse($trimmed)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
