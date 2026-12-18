<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CeisaDocument;
use App\Models\Shipment;
use App\Services\Ceisa\DocumentBC20Service;

trait HandlesBc20WizardTrait
{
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
                'kode_jenis_prosedur' => $extracted['kode_jenis_prosedur'] ?? '1',
                'kode_jenis_impor' => $extracted['kode_jenis_impor'] ?? '1',
                'kode_cara_bayar' => $extracted['kode_cara_bayar'] ?? '1',
                'kode_tutup_pu' => $extracted['kode_tutup_pu'] ?? '11',
                'kode_jenis_nilai' => $extracted['kode_jenis_nilai'] ?? 'NTR',
                'flag_vd' => $extracted['flag_vd'] ?? 'T',
                'tariff_scheme' => $extracted['tariff_scheme'] ?? 'MFN_UMUM',
                'recommended_fasilitas_bm' => $extracted['recommended_fasilitas_bm'] ?? '1',
                'detected_schema_label' => $extracted['detected_schema_label'] ?? '',
                'detected_schema_badges' => $extracted['detected_schema_badges'] ?? [],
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
                'importir_nib' => $extracted['detected_nib'] ?? null,
                'importir_api' => $extracted['detected_api_type'] ?? null,
            ],
            'pengangkut' => [
                'nama_sarana_pengangkut' => $extracted['vessel_name'] ?? null,
                'nomor_voyage' => $extracted['voyage_number'] ?? null,
                'bendera_kapal' => $extracted['bendera_kapal'] ?? ($extracted['vessel_flag'] ?? null),
                'cara_angkut' => $extracted['cara_pengangkutan'] ?? '1',
                'pelabuhan_muat' => $extracted['port_of_loading_code'] ?? $extracted['port_of_loading'] ?? null,
                'pelabuhan_bongkar' => $extracted['port_of_discharge_code'] ?? $extracted['port_of_discharge'] ?? null,
                'tanggal_tiba' => $extracted['eta'] ?? null,
                'nomor_bc11' => $extracted['nomor_bc11'] ?? null,
                'tanggal_bc11' => $extracted['tanggal_bc11'] ?? null,
                'pos_bc11' => $extracted['pos_bc11'] ?? null,
                'subpos_bc11' => $extracted['subpos_bc11'] ?? null,
                'kode_tps' => $extracted['kode_tps'] ?? null,
            ],
            'transaksi' => [
                'kode_valuta' => $extracted['currency'] ?? 'USD',
                'ndbm_kurs' => (float) ($extracted['ndbm_kurs'] ?? 0),
                'kode_incoterm' => $extracted['incoterm'] ?? null,
                'kode_asuransi' => $extracted['kode_asuransi'] ?? null,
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
                'master_bl' => $extracted['master_bl_number'] ?? null,
                'tgl_master_bl' => $extracted['master_bl_date'] ?? null,
                'invoice' => $extracted['invoice_number'] ?? null,
                'tgl_invoice' => $extracted['invoice_date'] ?? null,
                'packing_list' => $extracted['packing_list_number'] ?? null,
                'tgl_packing_list' => $extracted['packing_list_date'] ?? ($extracted['invoice_date'] ?? null),
                'coo' => $extracted['coo_number'] ?? null,
                'tgl_coo' => $extracted['coo_date'] ?? null,
                'coo_form_type' => $extracted['coo_form_type'] ?? null,
                'coo_ceisa_code' => $extracted['coo_ceisa_code'] ?? null,
                'coo_kode_fasilitas' => $extracted['coo_kode_fasilitas'] ?? null,
                'sc_po' => $extracted['sc_po_number'] ?? null,
            ],
            'dokumen_tambahan' => $extracted['detected_supporting_docs'] ?? [],
            'item_spec_notes' => $extracted['item_spec_notes'] ?? '',
            'detected_lartas_codes' => $extracted['detected_lartas_codes'] ?? [],
            'detected_facility_codes' => $extracted['detected_facility_codes'] ?? [],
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
            '704' => ['BL_AWB', 'BL'],
            '706' => ['BL_AWB', 'BL'],
            '740' => ['BL_AWB', 'BL'],
            '741' => ['BL_AWB', 'BL'],
            '217' => ['PACKING_LIST', 'PL'],
            '860' => ['COO_FORME', 'COO'],
            '861' => ['COO_FORME', 'COO'],
            '863' => ['COO_FORME', 'COO'],
            '864' => ['COO_FORME', 'COO'],
            '865' => ['COO_FORME', 'COO'],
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
                'namaDokumen' => trim((string) ($d['namaDokumen'] ?? '')),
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
            'COO_FORME' => '860',
            'COO' => '861',
            'INSURANCE' => '430',
            'INS' => '430',
            'PERIJINAN_LARTAS' => '959',
            'LARTAS' => '959',
        ];
        foreach ($uploadedDocs as $u) {
            if ($u->is_current && !in_array($u->id, $linkedIds, true)) {
                $autoDet = app(\App\Services\Ceisa\CustomsDocumentClassifierService::class)
                    ->classify((string) $u->nama_file, (string) ($u->catatan ?? ''), false);
                $autoKode = (string) ($autoDet['kode_dokumen'] ?? '999');
                $fallbackKode = ($autoKode !== '999')
                    ? $autoKode
                    : ($slotToKodeMap[$u->jenis_dokumen] ?? '999');
                $dokumenList[] = [
                    'seriDokumen' => count($dokumenList) + 1,
                    'kodeDokumen' => $fallbackKode,
                    'namaDokumen' => '',
                    'nomorDokumen' => $autoDet['nomor_dokumen'] ?: pathinfo((string) $u->nama_file, PATHINFO_FILENAME),
                    'tanggalDokumen' => optional($u->created_at)->format('Y-m-d') ?? date('Y-m-d'),
                    'shipmentDocumentId' => $u->id,
                    'ecooStatus' => in_array($fallbackKode, \App\Services\Ceisa\CustomsDocumentClassifierService::SKA_CODES, true) ? 'Valid / Linked' : '-',
                    'kodeFasilitas' => (string) ($autoDet['extracted_fields']['kode_fasilitas'] ?? ''),
                    'linkedSeri' => '',
                ];
                $linkedIds[] = $u->id;
            }
        }

        return [$previewFiles, $dokumenList];
    }

    /**
     * Label human-readable untuk cakupan sinkronisasi per tab wizard BC 2.0.
     */
    protected function syncScopeLabel(string $scope): string
    {
        return match (strtolower(trim($scope))) {
            'header' => 'Tab Header & Skema',
            'entitas' => 'Tab Entitas',
            'dokumen' => 'Tab Dokumen',
            'pengangkut' => 'Tab Pengangkut & Manifes',
            'kemasan' => 'Tab Kemasan & Peti Kemas',
            'transaksi' => 'Tab Transaksi & Nilai',
            'barang' => 'Tab Barang & HS Code',
            default => 'Seluruh Tab PIB',
        };
    }

    /**
     * Saring payload sync_data sesuai tab yang dipilih agar editan manual di tab lain tidak tersentuh.
     *
     * @param  array<string, mixed>  $syncData
     * @return array<string, mixed>
     */
    protected function filterSyncPayloadByScope(array $syncData, string $scope): array
    {
        $scope = strtolower(trim($scope)) ?: 'all';
        if ($scope === 'all') {
            return $syncData;
        }

        $allowedKeys = match ($scope) {
            'header' => ['header', 'ref_updates'],
            'entitas' => ['entitas', 'ref_updates'],
            'dokumen' => ['dokumen_nomor', 'dokumen_tambahan', 'detected_lartas_codes', 'detected_facility_codes', 'item_spec_notes', 'ref_updates'],
            'pengangkut' => ['pengangkut', 'ref_updates'],
            'kemasan' => ['kemasan', 'kontainer', 'ref_updates'],
            'transaksi' => ['transaksi', 'ref_updates'],
            'barang' => ['items', 'item_spec_notes', 'detected_lartas_codes', 'detected_facility_codes', 'ref_updates'],
            default => array_keys($syncData),
        };

        $filtered = [];
        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $syncData)) {
                $filtered[$key] = $syncData[$key];
            }
        }
        $filtered['sync_scope'] = $scope;

        return $filtered;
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
        bool $forceReplaceBarang = false,
        string $syncScope = 'all'
    ): void {
        if (!$bc20->canEditData()) {
            return;
        }

        $syncScope = strtolower(trim($syncScope)) ?: 'all';
        $shouldSync = static fn (string $tab): bool => $syncScope === 'all' || $syncScope === $tab;

        $payload = is_array($bc20->raw_payload) ? $bc20->raw_payload : [];
        \App\Models\CeisaReference::syncFromData(array_merge($syncData, [
            'port_of_loading_label' => $extracted['port_of_loading_label'] ?? ($extracted['port_of_loading'] ?? null),
            'port_of_discharge_label' => $extracted['port_of_discharge_label'] ?? ($extracted['port_of_discharge'] ?? null),
        ]));

        // 0. Header Kantor & Pelabuhan
        $hSync = $syncData['header'] ?? [];
        $pSync = $syncData['pengangkut'] ?? [];
        $mSync = $syncData['kemasan'] ?? [];
        $eSync = $syncData['entitas'] ?? [];

        if ($shouldSync('header')) {
            if (!empty($hSync['kode_kantor']) && empty($bc20->kode_kantor)) {
                $payload['kodeKantor'] = (string) $hSync['kode_kantor'];
                $bc20->kode_kantor = (string) $hSync['kode_kantor'];
            }
            if (!empty($hSync['kode_jenis_prosedur'])) {
                $payload['kodeJenisProsedur'] = (string) $hSync['kode_jenis_prosedur'];
            }
            if (!empty($hSync['kode_jenis_impor'])) {
                $payload['kodeJenisImpor'] = (string) $hSync['kode_jenis_impor'];
            }
            if (!empty($hSync['kode_cara_bayar'])) {
                $payload['kodeCaraBayar'] = (string) $hSync['kode_cara_bayar'];
            }
            if (!empty($hSync['kode_tutup_pu'])) {
                $payload['kodeTutupPu'] = (string) $hSync['kode_tutup_pu'];
            }
            if (!empty($hSync['kode_jenis_nilai'])) {
                $payload['kodeJenisNilai'] = (string) $hSync['kode_jenis_nilai'];
            }
            if (!empty($hSync['flag_vd'])) {
                $payload['flagVd'] = (string) $hSync['flag_vd'];
            }
            if (!empty($hSync['detected_schema_label'])) {
                $payload['detectedSchemaLabel'] = (string) $hSync['detected_schema_label'];
            }
            if (!empty($hSync['detected_schema_badges']) && is_array($hSync['detected_schema_badges'])) {
                $payload['detectedSchemaBadges'] = array_values($hSync['detected_schema_badges']);
            }
        }
        if ($shouldSync('header') || $shouldSync('pengangkut')) {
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
        }

        // 1. Pengangkut
        if ($shouldSync('pengangkut')) {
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
            if (!empty($pSync['nomor_bc11'])) {
                $payload['nomorBc11'] = (string) $pSync['nomor_bc11'];
                $bc20->nomor_bc11 = (string) $pSync['nomor_bc11'];
            }
            if (!empty($pSync['tanggal_bc11'])) {
                $payload['tanggalBc11'] = (string) $pSync['tanggal_bc11'];
                $bc20->tanggal_bc11 = (string) $pSync['tanggal_bc11'];
            }
            if (!empty($pSync['pos_bc11'])) {
                $payload['posBc11'] = (string) $pSync['pos_bc11'];
                $bc20->pos_bc11 = (string) $pSync['pos_bc11'];
            }
            if (!empty($pSync['subpos_bc11'])) {
                $payload['subposBc11'] = (string) $pSync['subpos_bc11'];
                $bc20->subpos_bc11 = (string) $pSync['subpos_bc11'];
            }
            if (!empty($pSync['kode_tps'])) {
                $tpsClean = strtoupper(trim((string) $pSync['kode_tps']));
                $payload['kodeTps'] = $tpsClean;
                $bc20->kode_tps = $tpsClean;
                if (empty($shipment->tps_location)) {
                    $shipment->tps_location = $tpsClean;
                }
            }
            $payload['pengangkut'] = [$angkut];
        }

        // 2. Kontainer & Kemasan
        if ($shouldSync('kemasan')) {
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
        }

        // 3. Transaksi & Bobot
        if ($shouldSync('transaksi')) {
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
            if (!empty($tSync['kode_asuransi'])) {
                $payload['kodeAsuransi'] = strtoupper((string) $tSync['kode_asuransi']);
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
        }

        // 4. Entitas Mitra Luar Negeri
        if ($shouldSync('entitas')) {
            $entitas = is_array($payload['entitas'] ?? null) ? $payload['entitas'] : [];
            if (!empty($eSync['importir_nib'])) {
                foreach ($entitas as $ei => $row) {
                    if ((string) ($row['kodeEntitas'] ?? '') === '1' && empty($row['nibEntitas'])) {
                        $entitas[$ei]['nibEntitas'] = (string) $eSync['importir_nib'];
                    }
                }
                $payload['entitas'] = array_values($entitas);
            }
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
        }

        // 5. Dokumen (380, 705, 860/861)
        $dokumenList = $overrideDokumen !== null
            ? array_values($overrideDokumen)
            : (is_array($payload['dokumen'] ?? null) ? array_values($payload['dokumen']) : []);

        if ($shouldSync('dokumen')) {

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
        $resolvedCooDefault = trim((string) ($dNomor['coo_ceisa_code'] ?? ''));
        if (!in_array($resolvedCooDefault, \App\Services\Ceisa\CustomsDocumentClassifierService::SKA_CODES, true)) {
            $resolvedCooDefault = app(\App\Services\Ceisa\CustomsDocumentClassifierService::class)
                ->resolveCooCodeFromMetadata($dNomor['coo_form_type'] ?? null, $dNomor['coo'] ?? null);
        }
        $resolvedCooFasilitas = trim((string) ($dNomor['coo_kode_fasilitas'] ?? ''));
        $syncDocTargets = [
            ['codes' => ['380'], 'default' => '380', 'num' => $dNomor['invoice'] ?? null, 'date' => $dNomor['tgl_invoice'] ?? null, 'ecoo' => '-', 'fasilitas' => ''],
            ['codes' => ['217'], 'default' => '217', 'num' => $dNomor['packing_list'] ?? null, 'date' => $dNomor['tgl_packing_list'] ?? ($dNomor['tgl_invoice'] ?? null), 'ecoo' => '-', 'fasilitas' => ''],
            ['codes' => ['705', '704', '706', '740', '741'], 'default' => '705', 'num' => $dNomor['bl'] ?? null, 'date' => $dNomor['tgl_bl'] ?? null, 'ecoo' => '-', 'fasilitas' => ''],
            ['codes' => \App\Services\Ceisa\CustomsDocumentClassifierService::SKA_CODES, 'default' => $resolvedCooDefault, 'num' => $dNomor['coo'] ?? null, 'date' => $dNomor['tgl_coo'] ?? null, 'ecoo' => 'Valid / Linked', 'fasilitas' => $resolvedCooFasilitas],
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
                if (in_array($target['default'], \App\Services\Ceisa\CustomsDocumentClassifierService::SKA_CODES, true)) {
                    $dokumenList[$foundIdx]['ecooStatus'] = 'Valid / Linked';
                    if (!empty($target['fasilitas']) && empty($dokumenList[$foundIdx]['kodeFasilitas'])) {
                        $dokumenList[$foundIdx]['kodeFasilitas'] = $target['fasilitas'];
                    }
                }
            } else {
                $dokumenList[] = [
                    'seriDokumen' => count($dokumenList) + 1,
                    'kodeDokumen' => $target['default'],
                    'nomorDokumen' => $num,
                    'tanggalDokumen' => ($targetDate !== '' ? $targetDate : date('Y-m-d')),
                    'ecooStatus' => $target['ecoo'],
                    'kodeFasilitas' => $target['fasilitas'],
                    'linkedSeri' => '',
                ];
            }
        }
        // Sinkronkan dokumen tambahan hasil auto-deteksi 72 jenis dokumen CEISA 4.0
        $extraDocs = is_array($syncData['dokumen_tambahan'] ?? null) ? $syncData['dokumen_tambahan'] : [];
        foreach ($extraDocs as $ed) {
            $edKode = trim((string) ($ed['kode_dokumen'] ?? ''));
            $edNomor = trim((string) ($ed['nomor_dokumen'] ?? ''));
            $edTgl = trim((string) ($ed['tanggal_dokumen'] ?? ''));
            if ($edKode === '' || $edNomor === '') {
                continue;
            }
            $alreadyExists = false;
            foreach ($dokumenList as $di => $dRow) {
                if ((string) ($dRow['kodeDokumen'] ?? '') === $edKode) {
                    $rowNo = trim((string) ($dRow['nomorDokumen'] ?? ''));
                    if ($rowNo === '' || $rowNo === '-' || strcasecmp($rowNo, $edNomor) === 0 || in_array($edKode, ['380', '217', '704', '705', '740', '741'], true)) {
                        $alreadyExists = true;
                        break;
                    }
                }
            }
            if (!$alreadyExists) {
                $dokumenList[] = [
                    'seriDokumen' => count($dokumenList) + 1,
                    'kodeDokumen' => $edKode,
                    'namaDokumen' => (string) ($ed['nama_dokumen'] ?? ''),
                    'nomorDokumen' => $edNomor,
                    'tanggalDokumen' => ($edTgl !== '' ? $edTgl : date('Y-m-d')),
                    'ecooStatus' => in_array($edKode, \App\Services\Ceisa\CustomsDocumentClassifierService::SKA_CODES, true) ? 'Valid / Linked' : '-',
                    'linkedSeri' => '',
                ];
            }
        }
        foreach ($dokumenList as $di => &$dRow) {
            $dRow['seriDokumen'] = $di + 1;
        }
        unset($dRow);
        $payload['dokumen'] = $dokumenList;
        }

        // 6. Barang (isi jika kosong/belum terklasifikasi, atau timpa ulang saat user menjalankan Re-Sync Ekstraksi)
        $syncItems = $syncData['items'] ?? [];
        $existingBarang = is_array($payload['barang'] ?? null) ? $payload['barang'] : [];
        if ($shouldSync('barang') && !empty($syncItems) && ($forceReplaceBarang || $this->shouldReplaceBarangPayload($existingBarang))) {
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

        // 7. Penempatan Terintegrasi Dokumen ke Rincian Barang (barangDokumen, Lartas, Fasilitas SKEP, & Spek COA/MSDS/Teknik)
        if (($shouldSync('barang') || $shouldSync('dokumen')) && !empty($payload['barang']) && is_array($payload['barang'])) {
            $autoLinkDocs = [];
            $hasLartasDoc = false;
            $detectedFacilityDoc = null;
            foreach ($dokumenList as $dRow) {
                $kDok = trim((string) ($dRow['kodeDokumen'] ?? ''));
                $sDok = (int) ($dRow['seriDokumen'] ?? 0);
                if ($sDok <= 0) {
                    continue;
                }
                $placement = \App\Services\Ceisa\CustomsDocumentClassifierService::placementFor($kDok);
                if (!empty($placement['auto_link_barang'])) {
                    $autoLinkDocs[] = $sDok;
                }
                if (!empty($placement['is_lartas'])) {
                    $hasLartasDoc = true;
                }
                if ($detectedFacilityDoc === null && !empty($placement['is_facility'])) {
                    $detectedFacilityDoc = $kDok;
                }
            }

            $specSummary = trim((string) ($syncData['item_spec_notes'] ?? ''));
            foreach ($payload['barang'] as &$bItem) {
                $existingLinks = array_values((array) ($bItem['barangDokumen'] ?? []));
                $linkedSeriSet = [];
                foreach ($existingLinks as $lk) {
                    $val = is_array($lk) ? (int) ($lk['seriDokumen'] ?? 0) : (int) $lk;
                    if ($val > 0) {
                        $linkedSeriSet[$val] = true;
                    }
                }
                foreach ($autoLinkDocs as $addSeri) {
                    if (!isset($linkedSeriSet[$addSeri])) {
                        $existingLinks[] = ['seriDokumen' => $addSeri];
                        $linkedSeriSet[$addSeri] = true;
                    }
                }
                $bItem['barangDokumen'] = $existingLinks;

                if ($hasLartasDoc) {
                    $bItem['pernyataanLartas'] = 'Y';
                }
                if ($specSummary !== '' && (empty($bItem['spesifikasiLain']) || trim((string) $bItem['spesifikasiLain']) === '-')) {
                    $bItem['spesifikasiLain'] = mb_substr($specSummary, 0, 120);
                }
                if ($detectedFacilityDoc !== null && !empty($bItem['barangTarif']) && is_array($bItem['barangTarif'])) {
                    foreach ($bItem['barangTarif'] as &$bt) {
                        $pung = strtoupper((string) ($bt['kodeJenisPungutan'] ?? ''));
                        $fas = (string) ($bt['kodeFasilitasTarif'] ?? '1');
                        if ($fas === '1') {
                            if ($pung === 'BM' && in_array($detectedFacilityDoc, ['911', '912', '913'], true)) {
                                $bt['kodeFasilitasTarif'] = '6';
                            } elseif ($pung === 'BM' && $detectedFacilityDoc === '914') {
                                $bt['kodeFasilitasTarif'] = '5';
                            } elseif (in_array($pung, ['PPN', 'PPH'], true) && $detectedFacilityDoc === '915') {
                                $bt['kodeFasilitasTarif'] = '6';
                            } elseif (in_array($pung, ['PPN', 'PPH'], true) && $detectedFacilityDoc === '914') {
                                $bt['kodeFasilitasTarif'] = '5';
                            }
                        }
                    }
                    unset($bt);
                }
                if (empty($bItem['keteranganFasilitas']) || trim((string) $bItem['keteranganFasilitas']) === '-') {
                    $resolvedCol33 = DocumentBC20Service::resolveDefaultColumn33($bItem, $dokumenList);
                    if ($resolvedCol33 !== '-' && $resolvedCol33 !== '') {
                        $bItem['keteranganFasilitas'] = $resolvedCol33;
                    }
                }
            }
            unset($bItem);
        }

        $bc20->raw_payload = $payload;
        $bc20->save();
        $shipment->save();

        $this->workflowService->syncShipmentFromCeisaDocument($bc20->fresh(), $shipment->fresh(), false);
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
            'kode_dokumen' => \App\Models\CeisaReference::dokumenOptions(),
            'kode_dokumen_groups' => \App\Models\CeisaReference::groupedDokumenCatalog(),
            'kode_dokumen_placement' => \App\Services\Ceisa\CustomsDocumentClassifierService::placementMap(),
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
                'NTR' => 'NTR - Transaksi Jual Beli Normal',
                'KMD' => 'KMD - Pembayaran Kemudian (Open Account)',
                'BTR' => 'BTR - Barter / Imbal Dagang',
                'KNS' => 'KNS - Konsinyasi',
                'MKL' => 'MKL - Maklon / Subkontrak / FOC',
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

        $formattedBarang = array_values(array_map(function ($b, $idx) use ($defaultPpnRate, $fallbackNegaraAsal, $dokumenList) {
            $tarifs = collect($b['barangTarif'] ?? [])->keyBy('kodeJenisPungutan');
            $bm = $tarifs->get('BM', []);
            $ppn = $tarifs->get('PPN', []);
            $pph = $tarifs->get('PPH', []);
            $ket33 = trim((string) ($b['keteranganFasilitas'] ?? ($b['keterangan_fasilitas'] ?? '')));
            if ($ket33 === '') {
                $ket33Input = array_merge($b, [
                    'kodeNegaraAsal' => (string) ($b['kodeNegaraAsal'] ?? $fallbackNegaraAsal),
                ]);
                $ket33 = \App\Services\Ceisa\DocumentBC20Service::resolveDefaultColumn33($ket33Input, $dokumenList);
            }
            return [
                'seri' => (int) ($b['seriBarang'] ?? ($idx + 1)),
                'group' => (int) ($b['groupBarang'] ?? ($b['group'] ?? 1)),
                'hs_code' => (string) ($b['posTarif'] ?? ($b['hs_code'] ?? ($b['kodeHs'] ?? ''))),
                'pernyataan_lartas' => (($b['pernyataanLartas'] ?? 'T') === 'Y' ? 'LARTAS' : 'NON'),
                'keterangan_fasilitas' => $ket33,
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
                'kode_tutup_pu' => (string) ($payload['kodeTutupPu'] ?? '11'),
                'kode_jenis_nilai' => (string) ($payload['kodeJenisNilai'] ?? 'NTR'),
                'flag_vd' => (string) ($payload['flagVd'] ?? 'T'),
                'detected_schema_label' => (string) ($payload['detectedSchemaLabel'] ?? ''),
                'detected_schema_badges' => is_array($payload['detectedSchemaBadges'] ?? null) ? $payload['detectedSchemaBadges'] : [],
            ],
            'entitas' => (function () use ($eImp, $ePemilik, $ePemusatan, $ePengirim, $ePenjual, $ePpjk, $bc20, $shipment) {
                $firstNonEmpty = static function (mixed ...$vals): string {
                    foreach ($vals as $v) {
                        if ($v !== null && trim((string) $v) !== '') {
                            return trim((string) $v);
                        }
                    }

                    return '';
                };
                $impNpwp = $firstNonEmpty($eImp['nomorIdentitas'] ?? null, $bc20->npwp_perusahaan_lokal ?? null, $shipment?->client?->npwp ?? null, config('ceisa.company.npwp'));
                $impNama = $firstNonEmpty($eImp['namaEntitas'] ?? null, $bc20->nama_perusahaan_lokal ?? null, $shipment?->client?->name ?? null, config('ceisa.company.name'));
                $impAlamat = $firstNonEmpty($eImp['alamatEntitas'] ?? null, $shipment?->client?->address ?? null, config('ceisa.company.address'));
                $impNib = $firstNonEmpty($eImp['nibEntitas'] ?? null, $shipment?->client?->nib ?? null, config('ceisa.company.nib'));
                $supNama = $firstNonEmpty($ePengirim['namaEntitas'] ?? null, $bc20->nama_mitra_luar_negeri ?? null);
                $supNegara = $firstNonEmpty($ePengirim['kodeNegara'] ?? null, $bc20->negara_mitra_luar_negeri ?? null, 'CN');
                $supAlamat = $firstNonEmpty($ePengirim['alamatEntitas'] ?? null);

                return [
                    'importir_jenis_identitas' => \App\Services\Ceisa\CeisaPayloadSerializer::resolveIdentityType(
                        $impNpwp,
                        $eImp['kodeJenisIdentitas'] ?? null
                    ),
                    'importir_npwp' => $impNpwp,
                    'importir_nama' => $impNama,
                    'importir_status' => $firstNonEmpty($eImp['kodeStatus'] ?? null, 'LAINNYA'),
                    'importir_api' => $firstNonEmpty($eImp['kodeJenisApi'] ?? null, '01'),
                    'importir_nib' => $impNib,
                    'importir_alamat' => $impAlamat,

                    'pemilik_jenis_identitas' => \App\Services\Ceisa\CeisaPayloadSerializer::resolveIdentityType(
                        $firstNonEmpty($ePemilik['nomorIdentitas'] ?? null, $impNpwp),
                        $ePemilik['kodeJenisIdentitas'] ?? null
                    ),
                    'pemilik_npwp' => $firstNonEmpty($ePemilik['nomorIdentitas'] ?? null, $impNpwp),
                    'pemilik_nama' => $firstNonEmpty($ePemilik['namaEntitas'] ?? null, $impNama),
                    'pemilik_alamat' => $firstNonEmpty($ePemilik['alamatEntitas'] ?? null, $impAlamat),
                    'kode_afiliasi' => $firstNonEmpty($ePemilik['kodeAfiliasi'] ?? null, 'TAH'),

                    'pemusatan_jenis_identitas' => \App\Services\Ceisa\CeisaPayloadSerializer::resolveIdentityType(
                        $firstNonEmpty($ePemusatan['nomorIdentitas'] ?? null, $impNpwp),
                        $ePemusatan['kodeJenisIdentitas'] ?? null
                    ),
                    'pemusatan_npwp' => $firstNonEmpty($ePemusatan['nomorIdentitas'] ?? null, $impNpwp),
                    'pemusatan_nama' => $firstNonEmpty($ePemusatan['namaEntitas'] ?? null, $impNama),
                    'pemusatan_alamat' => $firstNonEmpty($ePemusatan['alamatEntitas'] ?? null, $impAlamat),

                    'supplier_nama' => $supNama,
                    'supplier_negara' => $supNegara,
                    'supplier_alamat' => $supAlamat,

                    'seller_nama' => $firstNonEmpty($ePenjual['namaEntitas'] ?? null, $supNama),
                    'seller_negara' => $firstNonEmpty($ePenjual['kodeNegara'] ?? null, $supNegara),
                    'seller_alamat' => $firstNonEmpty($ePenjual['alamatEntitas'] ?? null, $supAlamat),

                    'ppjk_jenis_identitas' => \App\Services\Ceisa\CeisaPayloadSerializer::resolveIdentityType(
                        $firstNonEmpty($ePpjk['nomorIdentitas'] ?? null, config('ceisa.company.npwp')),
                        $ePpjk['kodeJenisIdentitas'] ?? null
                    ),
                    'ppjk_npwp' => $firstNonEmpty($ePpjk['nomorIdentitas'] ?? null, config('ceisa.company.npwp')),
                    'ppjk_nama' => $firstNonEmpty($ePpjk['namaEntitas'] ?? null, config('ceisa.company.name')),
                    'ppjk_alamat' => $firstNonEmpty($ePpjk['alamatEntitas'] ?? null, config('ceisa.company.address')),
                ];
            })(),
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

            'importir_jenis_identitas' => trim((string) ($e['importir_jenis_identitas'] ?? '')) ?: '6',
            'importir_npwp' => trim((string) ($e['importir_npwp'] ?? '')) ?: ($bc20->npwp_perusahaan_lokal ?: config('ceisa.company.npwp')),
            'importir_nama' => trim((string) ($e['importir_nama'] ?? '')) ?: ($bc20->nama_perusahaan_lokal ?: config('ceisa.company.name')),
            'importir_status' => trim((string) ($e['importir_status'] ?? '')) ?: 'LAINNYA',
            'importir_api' => trim((string) ($e['importir_api'] ?? '')) ?: '01',
            'importir_nib' => trim((string) ($e['importir_nib'] ?? '')) ?: config('ceisa.company.nib'),
            'importir_alamat' => trim((string) ($e['importir_alamat'] ?? '')) ?: config('ceisa.company.address'),

            'pemilik_jenis_identitas' => trim((string) ($e['pemilik_jenis_identitas'] ?? '')) ?: '6',
            'pemilik_npwp' => trim((string) ($e['pemilik_npwp'] ?? '')) ?: (trim((string) ($e['importir_npwp'] ?? '')) ?: $bc20->npwp_perusahaan_lokal),
            'pemilik_nama' => trim((string) ($e['pemilik_nama'] ?? '')) ?: (trim((string) ($e['importir_nama'] ?? '')) ?: $bc20->nama_perusahaan_lokal),
            'pemilik_alamat' => trim((string) ($e['pemilik_alamat'] ?? '')) ?: (trim((string) ($e['importir_alamat'] ?? '')) ?: config('ceisa.company.address')),
            'kode_afiliasi' => trim((string) ($e['kode_afiliasi'] ?? '')) ?: 'TAH',

            'pemusatan_jenis_identitas' => trim((string) ($e['pemusatan_jenis_identitas'] ?? '')) ?: '6',
            'pemusatan_npwp' => trim((string) ($e['pemusatan_npwp'] ?? '')) ?: (trim((string) ($e['importir_npwp'] ?? '')) ?: $bc20->npwp_perusahaan_lokal),
            'pemusatan_nama' => trim((string) ($e['pemusatan_nama'] ?? '')) ?: (trim((string) ($e['importir_nama'] ?? '')) ?: $bc20->nama_perusahaan_lokal),
            'pemusatan_alamat' => trim((string) ($e['pemusatan_alamat'] ?? '')) ?: (trim((string) ($e['importir_alamat'] ?? '')) ?: config('ceisa.company.address')),

            'supplier_nama' => trim((string) ($e['supplier_nama'] ?? '')) ?: ($bc20->nama_mitra_luar_negeri ?? ''),
            'supplier_negara' => trim((string) ($e['supplier_negara'] ?? '')) ?: ($bc20->negara_mitra_luar_negeri ?? 'CN'),
            'supplier_alamat' => trim((string) ($e['supplier_alamat'] ?? '')) ?: 'Overseas Address',

            'seller_nama' => trim((string) ($e['seller_nama'] ?? '')) ?: (trim((string) ($e['supplier_nama'] ?? '')) ?: ($bc20->nama_mitra_luar_negeri ?? '')),
            'seller_negara' => trim((string) ($e['seller_negara'] ?? '')) ?: (trim((string) ($e['supplier_negara'] ?? '')) ?: ($bc20->negara_mitra_luar_negeri ?? 'CN')),
            'seller_alamat' => trim((string) ($e['seller_alamat'] ?? '')) ?: (trim((string) ($e['supplier_alamat'] ?? '')) ?: 'Overseas Address'),

            'ppjk_jenis_identitas' => trim((string) ($e['ppjk_jenis_identitas'] ?? '')) ?: '6',
            'ppjk_npwp' => trim((string) ($e['ppjk_npwp'] ?? '')) ?: config('ceisa.company.npwp'),
            'ppjk_nama' => trim((string) ($e['ppjk_nama'] ?? '')) ?: config('ceisa.company.name'),
            'ppjk_alamat' => trim((string) ($e['ppjk_alamat'] ?? '')) ?: config('ceisa.company.address'),

            'dokumen' => array_values(array_map(function ($d, $idx) {
                return [
                    'seriDokumen' => $idx + 1,
                    'kodeDokumen' => (string) ($d['kodeDokumen'] ?? '380'),
                    'namaDokumen' => trim((string) ($d['namaDokumen'] ?? '')),
                    'nomorDokumen' => (string) ($d['nomorDokumen'] ?? ''),
                    'tanggalDokumen' => (string) ($d['tanggalDokumen'] ?? date('Y-m-d')),
                    'shipmentDocumentId' => $d['shipmentDocumentId'] ?? null,
                    'ecooStatus' => (string) ($d['ecooStatus'] ?? '-'),
                    'linkedSeri' => (string) ($d['linkedSeri'] ?? ''),
                ];
            }, $docs, array_keys($docs))),
            'invoice_no' => $invDoc['nomorDokumen'] ?? ('INV/' . date('Ymd')),
            'invoice_date' => $invDoc['tanggalDokumen'] ?? date('Y-m-d'),

            'kode_tutup_pu' => $p['kode_tutup_pu'] ?? ($h['kode_tutup_pu'] ?? '11'),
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

            'kode_valuta' => trim((string) ($t['kode_valuta'] ?? '')) ?: ($bc20->kode_valuta ?: 'USD'),
            'ndbm_kurs' => (float) ($t['ndbm_kurs'] ?? 0) > 0 ? (float) $t['ndbm_kurs'] : (float) $bc20->ndbm_kurs,
            'kode_jenis_nilai' => trim((string) ($t['kode_jenis_nilai'] ?? '')) ?: ($h['kode_jenis_nilai'] ?? 'NTR'),
            'kode_incoterm' => trim((string) ($t['kode_incoterm'] ?? '')) ?: 'FOB',
            'fob' => (float) ($t['fob'] ?? 0) > 0
                ? (float) $t['fob']
                : (float) collect($w['barang'] ?? [])->sum(fn ($it) => (float) ($it['fob'] ?? ($it['cif'] ?? 0))),
            'biaya_tambahan' => (float) ($t['biaya_tambahan'] ?? 0),
            'biaya_pengurang' => (float) ($t['biaya_pengurang'] ?? 0),
            'freight' => (float) ($t['freight'] ?? 0),
            'kode_asuransi' => $t['kode_asuransi'] ?? 'LN',
            'asuransi' => (float) ($t['asuransi'] ?? 0),
            'flag_vd' => $h['flag_vd'] ?? ($t['flag_vd'] ?? null),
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

}
