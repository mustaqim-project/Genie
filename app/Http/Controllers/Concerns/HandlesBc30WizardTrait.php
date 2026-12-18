<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CeisaDocument;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Services\Ceisa\DocumentBC30Service;

trait HandlesBc30WizardTrait
{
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
                'kode_cara_bayar' => $extracted['kode_cara_bayar'] ?? '1',
                'kode_jenis_ekspor' => $extracted['kode_jenis_ekspor'] ?? '1',
                'kode_kategori_ekspor' => $extracted['kode_kategori_ekspor'] ?? '1',
                'kode_cara_dagang' => $extracted['kode_cara_dagang'] ?? '1',
                'flag_curah' => $extracted['flag_curah'] ?? '2',
                'flag_migas' => $extracted['flag_migas'] ?? '2',
                'flag_barkir' => $extracted['flag_barkir'] ?? 'T',
                'detected_schema_label' => $extracted['detected_schema_label'] ?? '',
                'detected_schema_badges' => $extracted['detected_schema_badges'] ?? [],
            ],
            'entitas' => [
                'buyer_nama' => $extracted['buyer_nama'] ?? ($extracted['exporter_name'] ?? null),
                'buyer_negara' => $extracted['buyer_negara'] ?? ($extracted['exporter_country'] ?? null),
                'buyer_alamat' => $extracted['buyer_alamat'] ?? ($extracted['exporter_address'] ?? null),
                'eksportir_nama' => $extracted['client_name'] ?? null,
                'eksportir_npwp' => $extracted['client_npwp'] ?? null,
                'eksportir_alamat' => $extracted['client_address'] ?? null,
                'eksportir_nib' => $extracted['detected_nib'] ?? null,
            ],
            'pengangkut' => [
                'nama_sarana_pengangkut' => $extracted['vessel_name'] ?? null,
                'voyage_no' => $extracted['voyage_number'] ?? null,
                'bendera_sarana_pengangkut' => $extracted['bendera_kapal'] ?? ($extracted['vessel_flag'] ?? null),
                'cara_angkut' => $extracted['cara_pengangkutan'] ?? '1',
                'pelabuhan_muat' => $pol,
                'pelabuhan_bongkar' => $pod,
                'tanggal_ekspor' => $extracted['etd_date'] ?? ($extracted['tgl_bl'] ?? ($extracted['eta'] ?? null)),
                'kode_tps' => $extracted['kode_tps'] ?? null,
            ],
            'transaksi' => [
                'kode_valuta' => $extracted['currency'] ?? 'USD',
                'ndbm_kurs' => (float) ($extracted['ndbm_kurs'] ?? 0),
                'kode_incoterm' => $extracted['incoterm'] ?? null,
                'kode_asuransi' => $extracted['kode_asuransi'] ?? null,
                'bank_kode' => $extracted['bank_kode'] ?? null,
                'bank_nama' => $extracted['bank_nama'] ?? null,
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
                'namaDokumen' => trim((string) ($d['namaDokumen'] ?? '')),
                'nomorDokumen' => (string) ($d['nomorDokumen'] ?? ''),
                'tanggalDokumen' => (string) ($d['tanggalDokumen'] ?? date('Y-m-d')),
                'shipmentDocumentId' => $docId,
            ];
        }

        return [$previewFiles, $dokumenList];
    }

    /**
     * Label human-readable untuk cakupan sinkronisasi per tab wizard BC 3.0.
     */
    protected function syncScopeLabel(string $scope): string
    {
        return match (strtolower(trim($scope))) {
            'header' => 'Tab Header & Skema',
            'entitas' => 'Tab Entitas',
            'dokumen' => 'Tab Dokumen',
            'pengangkut' => 'Tab Pengangkut',
            'kemasan' => 'Tab Kemasan & Peti Kemas',
            'transaksi' => 'Tab Transaksi & DHE',
            'barang' => 'Tab Barang Ekspor',
            default => 'Seluruh Tab PEB',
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
            'kemasan' => ['kemasan', 'ref_updates'],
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
        bool $forceReplaceBarang = false,
        string $syncScope = 'all'
    ): void {
        if (!$bc30->canEditData()) {
            return;
        }

        $syncScope = strtolower(trim($syncScope)) ?: 'all';
        $shouldSync = static fn (string $tab): bool => $syncScope === 'all' || $syncScope === $tab;

        $payload = is_array($bc30->raw_payload) ? $bc30->raw_payload : [];
        \App\Models\CeisaReference::syncFromData(array_merge($syncData, [
            'port_of_loading_label' => $extracted['port_of_loading_label'] ?? ($extracted['port_of_loading'] ?? null),
            'port_of_discharge_label' => $extracted['port_of_discharge_label'] ?? ($extracted['port_of_discharge'] ?? null),
        ]));

        // 0. Header Kantor & Pelabuhan
        $hSync = $syncData['header'] ?? [];
        $pSync = $syncData['pengangkut'] ?? [];
        $kSync = $syncData['kemasan'] ?? [];
        $eSync = $syncData['entitas'] ?? [];

        if ($shouldSync('header')) {
            if (!empty($hSync['kode_kantor']) && empty($bc30->kode_kantor)) {
                $payload['kodeKantor'] = (string) $hSync['kode_kantor'];
                $bc30->kode_kantor = (string) $hSync['kode_kantor'];
            }
            if (!empty($hSync['kode_cara_bayar'])) {
                $payload['kodeCaraBayar'] = (string) $hSync['kode_cara_bayar'];
            }
            if (!empty($hSync['kode_jenis_ekspor'])) {
                $payload['kodeJenisEkspor'] = (string) $hSync['kode_jenis_ekspor'];
            }
            if (!empty($hSync['kode_kategori_ekspor'])) {
                $payload['kodeKategoriEkspor'] = (string) $hSync['kode_kategori_ekspor'];
            }
            if (!empty($hSync['kode_cara_dagang'])) {
                $payload['kodeCaraDagang'] = (string) $hSync['kode_cara_dagang'];
            }
            if (!empty($hSync['flag_curah'])) {
                $payload['flagCurah'] = (string) $hSync['flag_curah'];
            }
            if (!empty($hSync['flag_migas'])) {
                $payload['flagMigas'] = (string) $hSync['flag_migas'];
            }
            if (!empty($hSync['flag_barkir'])) {
                $payload['flagBarkir'] = (string) $hSync['flag_barkir'];
            }
            if (!empty($hSync['detected_schema_label'])) {
                $payload['detectedSchemaLabel'] = (string) $hSync['detected_schema_label'];
            }
            if (!empty($hSync['detected_schema_badges']) && is_array($hSync['detected_schema_badges'])) {
                $payload['detectedSchemaBadges'] = array_values($hSync['detected_schema_badges']);
            }
        }
        if ($shouldSync('header') || $shouldSync('pengangkut')) {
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
        }

        // 1. Pengangkut
        if ($shouldSync('pengangkut')) {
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
            if (!empty($pSync['kode_tps'])) {
                $tpsClean = strtoupper(trim((string) $pSync['kode_tps']));
                $payload['kodeTps'] = $tpsClean;
                $bc30->kode_tps = $tpsClean;
                if (empty($shipment->tps_location)) {
                    $shipment->tps_location = $tpsClean;
                }
            }
            $payload['pengangkut'] = [$angkut];
        }

        // 2. Kontainer & Kemasan
        if ($shouldSync('kemasan')) {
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
        }

        // 3. Transaksi & Bobot
        if ($shouldSync('transaksi')) {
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
            if (!empty($tSync['kode_asuransi'])) {
                $payload['kodeAsuransi'] = strtoupper((string) $tSync['kode_asuransi']);
            }
            if (!empty($tSync['bank_kode'])) {
                $bankCode = strtoupper(trim((string) $tSync['bank_kode']));
                $bankName = trim((string) ($tSync['bank_nama'] ?? '')) ?: $bankCode;
                $bc30->bank_kode = $bankCode;
                $bc30->bank_nama = $bankName;
                $payload['bankDevisa'] = [[
                    'seriBank' => 1,
                    'kodeBank' => $bankCode,
                    'namaBank' => $bankName,
                ]];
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
        }

        // 4. Entitas Buyer Luar Negeri
        if ($shouldSync('entitas')) {
            $entitas = is_array($payload['entitas'] ?? null) ? $payload['entitas'] : [];
            if (!empty($eSync['eksportir_nib'])) {
                foreach ($entitas as $ei => $row) {
                    if ((string) ($row['kodeEntitas'] ?? '') === '2' && empty($row['nibEntitas'])) {
                        $entitas[$ei]['nibEntitas'] = (string) $eSync['eksportir_nib'];
                    }
                }
                $payload['entitas'] = array_values($entitas);
            }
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
            ['codes' => ['380'], 'default' => '380', 'num' => $dNomor['invoice'] ?? null, 'date' => $dNomor['tgl_invoice'] ?? null, 'fasilitas' => ''],
            ['codes' => ['217'], 'default' => '217', 'num' => $dNomor['packing_list'] ?? null, 'date' => $dNomor['tgl_packing_list'] ?? ($dNomor['tgl_invoice'] ?? null), 'fasilitas' => ''],
            ['codes' => ['705', '704', '706', '740', '741'], 'default' => '705', 'num' => $dNomor['bl'] ?? null, 'date' => $dNomor['tgl_bl'] ?? null, 'fasilitas' => ''],
            ['codes' => \App\Services\Ceisa\CustomsDocumentClassifierService::SKA_CODES, 'default' => $resolvedCooDefault, 'num' => $dNomor['coo'] ?? null, 'date' => $dNomor['tgl_coo'] ?? null, 'fasilitas' => $resolvedCooFasilitas],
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
                if (!empty($target['fasilitas']) && empty($dokumenList[$foundIdx]['kodeFasilitas'])) {
                    $dokumenList[$foundIdx]['kodeFasilitas'] = $target['fasilitas'];
                }
            } else {
                $dokumenList[] = [
                    'seriDokumen' => count($dokumenList) + 1,
                    'kodeDokumen' => $target['default'],
                    'nomorDokumen' => $num,
                    'tanggalDokumen' => ($targetDate !== '' ? $targetDate : date('Y-m-d')),
                    'kodeFasilitas' => $target['fasilitas'],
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
            foreach ($dokumenList as $dRow) {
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
                ];
            }
        }
        foreach ($dokumenList as $di => &$dRow) {
            $dRow['seriDokumen'] = $di + 1;
        }
        unset($dRow);
        $payload['dokumen'] = $dokumenList;
        }

        // 6. Barang Ekspor (isi jika kosong/belum terklasifikasi, atau timpa ulang saat user menjalankan Re-Sync Ekstraksi)
        $syncItems = $syncData['items'] ?? [];
        $existingBarang = is_array($payload['barang'] ?? null) ? $payload['barang'] : [];
        if ($shouldSync('barang') && !empty($syncItems) && ($forceReplaceBarang || $this->shouldReplaceBarangPayload($existingBarang))) {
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

        // 7. Penempatan Terintegrasi Dokumen Ekspor ke Rincian Barang (barangDokumen, Lartas, & Spek COA/MSDS/Teknik)
        if (($shouldSync('barang') || $shouldSync('dokumen')) && !empty($payload['barang']) && is_array($payload['barang'])) {
            $autoLinkDocs = [];
            $hasLartasDoc = false;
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
            }
            unset($bItem);
        }

        $bc30->raw_payload = $payload;
        $bc30->save();
        $shipment->save();

        $this->workflowService->syncShipmentFromCeisaDocument($bc30->fresh(), $shipment->fresh(), false);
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
                '4' => '4 - Maklon / Subkontrak (Toll Manufacturing)',
                '9' => '9 - Lainnya',
            ]),
            'cara_bayar' => \App\Models\CeisaReference::labeledOptions('cara_bayar', [
                '1' => '1 - Pembayaran Kemudian (Open Account)',
                '2' => '2 - Letter of Credit (L/C)',
                '3' => '3 - Pembayaran Dimuka (Advance Payment)',
                '4' => '4 - Collection / Dokumen Penagihan',
                '9' => '9 - Lainnya',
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
            'kode_dokumen' => \App\Models\CeisaReference::dokumenOptions(),
            'kode_dokumen_groups' => \App\Models\CeisaReference::groupedDokumenCatalog(),
            'kode_dokumen_placement' => \App\Services\Ceisa\CustomsDocumentClassifierService::placementMap(),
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
            $fasilitasTarif = (string) ($b['kodeFasilitasTarif'] ?? ($b['kode_fasilitas_tarif'] ?? '1'));
            foreach (($b['barangTarif'] ?? []) as $bt) {
                if (strtoupper((string) ($bt['kodeJenisPungutan'] ?? '')) === 'BK') {
                    $tarifBk = (float) ($bt['tarif'] ?? 0.0);
                    if (!empty($bt['kodeFasilitasTarif'])) {
                        $fasilitasTarif = (string) $bt['kodeFasilitasTarif'];
                    }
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
                'spesifikasi' => (string) ($b['spesifikasiLain'] ?? ($b['spesifikasi'] ?? '-')),
                'jumlah' => (float) ($b['jumlahSatuan'] ?? ($b['jumlah'] ?? 1)),
                'satuan' => (string) ($b['kodeSatuanBarang'] ?? ($b['satuan'] ?? 'KGM')),
                'satuan_cipl' => (string) ($b['satuanCipl'] ?? ($b['satuan_cipl'] ?? '')),
                'jumlah_kemasan' => (float) ($b['jumlahKemasan'] ?? ($b['jumlah_kemasan'] ?? 1)),
                'kemasan' => (string) ($b['kodeJenisKemasan'] ?? ($b['jenisKemasan'] ?? 'PK')),
                'netto' => (float) ($b['netto'] ?? 0),
                'fob' => (float) ($b['fob'] ?? ($b['cif'] ?? 0)),
                'tarif_bk' => $tarifBk,
                'kode_fasilitas_tarif' => $fasilitasTarif,
                'nilai_dana_sawit' => (float) ($b['nilaiDanaSawit'] ?? ($b['nilai_dana_sawit'] ?? 0.0)),
                'daerah_asal' => (string) ($b['kodeDaerahAsal'] ?? '3171'),
                'kode_negara_asal' => (string) ($b['kodeNegaraAsal'] ?? 'ID'),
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
                'kode_pembayar' => (string) ($payload['kodePembayar'] ?? '1'),
                'flag_curah' => (string) ($payload['flagCurah'] ?? '2'),
                'flag_migas' => (string) ($payload['flagMigas'] ?? '2'),
                'flag_barkir' => (string) ($payload['flagBarkir'] ?? 'T'),
                'detected_schema_label' => (string) ($payload['detectedSchemaLabel'] ?? ''),
                'detected_schema_badges' => is_array($payload['detectedSchemaBadges'] ?? null) ? $payload['detectedSchemaBadges'] : [],
            ],
            'entitas' => (function () use ($eEksp, $ePemilik, $eBuyer, $ePpjk, $bc30, $payload, $shipment) {
                $firstNonEmpty = static function (mixed ...$vals): string {
                    foreach ($vals as $v) {
                        if ($v !== null && trim((string) $v) !== '') {
                            return trim((string) $v);
                        }
                    }

                    return '';
                };
                $ekspNpwp = $firstNonEmpty($eEksp['nomorIdentitas'] ?? null, $bc30->npwp_perusahaan_lokal ?? null, $shipment?->client?->npwp ?? null, config('ceisa.company.npwp'));
                $ekspNama = $firstNonEmpty($eEksp['namaEntitas'] ?? null, $bc30->nama_perusahaan_lokal ?? null, $shipment?->client?->name ?? null, config('ceisa.company.name'));
                $ekspAlamat = $firstNonEmpty($eEksp['alamatEntitas'] ?? null, $shipment?->client?->address ?? null, config('ceisa.company.address'));
                $ekspNib = $firstNonEmpty($eEksp['nibEntitas'] ?? null, $shipment?->client?->nib ?? null, config('ceisa.company.nib'));

                return [
                    'eksportir_jenis_identitas' => \App\Services\Ceisa\CeisaPayloadSerializer::resolveIdentityType(
                        $ekspNpwp,
                        $eEksp['kodeJenisIdentitas'] ?? null
                    ),
                    'eksportir_npwp' => $ekspNpwp,
                    'eksportir_nama' => $ekspNama,
                    'eksportir_status' => $firstNonEmpty($eEksp['kodeStatus'] ?? null, 'LAINNYA'),
                    'eksportir_nib' => $ekspNib,
                    'eksportir_alamat' => $ekspAlamat,

                    'pemilik_npwp' => $firstNonEmpty($ePemilik['nomorIdentitas'] ?? null, $ekspNpwp),
                    'pemilik_nama' => $firstNonEmpty($ePemilik['namaEntitas'] ?? null, $ekspNama),
                    'pemilik_alamat' => $firstNonEmpty($ePemilik['alamatEntitas'] ?? null, $ekspAlamat),

                    'buyer_nama' => $firstNonEmpty($eBuyer['namaEntitas'] ?? null, $bc30->nama_mitra_luar_negeri ?? null),
                    'buyer_negara' => $firstNonEmpty($eBuyer['kodeNegara'] ?? null, $payload['kodeNegaraTujuan'] ?? null, $bc30->negara_mitra_luar_negeri ?? null),
                    'buyer_alamat' => $firstNonEmpty($eBuyer['alamatEntitas'] ?? null),

                    'ppjk_npwp' => $firstNonEmpty($ePpjk['nomorIdentitas'] ?? null),
                    'ppjk_nama' => $firstNonEmpty($ePpjk['namaEntitas'] ?? null),
                    'ppjk_alamat' => $firstNonEmpty($ePpjk['alamatEntitas'] ?? null),
                ];
            })(),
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
                'kode_asuransi' => (string) ($payload['kodeAsuransi'] ?? 'DN'),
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
            'kode_pembayar' => (string) ($h['kode_pembayar'] ?? ($t['kode_pembayar'] ?? '1')),
            'kode_asuransi' => (string) ($t['kode_asuransi'] ?? 'DN'),
            'flag_curah' => (string) ($h['flag_curah'] ?? '2'),
            'flag_migas' => (string) ($h['flag_migas'] ?? '2'),
            'flag_barkir' => (string) ($h['flag_barkir'] ?? 'T'),
            'ndbm_kurs' => (float) ($t['ndbm_kurs'] ?? 0) > 0 ? (float) $t['ndbm_kurs'] : (float) ($bc30->ndbm_kurs ?: 15850.0),
            'kode_valuta' => trim((string) ($t['kode_valuta'] ?? '')) ?: ($bc30->kode_valuta ?: 'USD'),
            'kode_incoterm' => trim((string) ($t['kode_incoterm'] ?? '')) ?: 'FOB',
            'fob' => (float) ($t['fob'] ?? 0) > 0
                ? (float) $t['fob']
                : (float) collect($w['barang'] ?? [])->sum(fn ($it) => (float) ($it['fob'] ?? 0)),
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

            'buyer_nama' => trim((string) ($e['buyer_nama'] ?? '')) ?: (string) ($bc30->nama_mitra_luar_negeri ?? ''),
            'buyer_negara' => trim((string) ($e['buyer_negara'] ?? '')) ?: (string) ($bc30->negara_mitra_luar_negeri ?? ''),
            'buyer_alamat' => trim((string) ($e['buyer_alamat'] ?? '')),
            'eksportir_jenis_identitas' => trim((string) ($e['eksportir_jenis_identitas'] ?? '')) ?: '6',
            'eksportir_status' => trim((string) ($e['eksportir_status'] ?? '')) ?: 'LAINNYA',
            'eksportir_nama' => trim((string) ($e['eksportir_nama'] ?? '')) ?: ($bc30->nama_perusahaan_lokal ?: config('ceisa.company.name')),
            'eksportir_npwp' => trim((string) ($e['eksportir_npwp'] ?? '')) ?: ($bc30->npwp_perusahaan_lokal ?: config('ceisa.company.npwp')),
            'eksportir_nib' => trim((string) ($e['eksportir_nib'] ?? '')) ?: config('ceisa.company.nib'),
            'eksportir_alamat' => trim((string) ($e['eksportir_alamat'] ?? '')) ?: config('ceisa.company.address'),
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
                    'namaDokumen' => trim((string) ($d['namaDokumen'] ?? '')),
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
                    'spesifikasi' => (string) ($b['spesifikasi'] ?? ($b['spesifikasiLain'] ?? '-')),
                    'jumlahSatuan' => (float) ($b['jumlah'] ?? 1),
                    'kodeSatuanBarang' => (string) ($b['satuan'] ?? 'KGM'),
                    'satuanCipl' => !empty($b['satuan_cipl']) ? strtoupper(trim((string) $b['satuan_cipl'])) : null,
                    'jumlahKemasan' => (float) ($b['jumlah_kemasan'] ?? 1),
                    'kodeJenisKemasan' => (string) ($b['jenis_kemasan'] ?? ($b['kemasan'] ?? 'PK')),
                    'netto' => (float) ($b['netto'] ?? 0),
                    'bruto' => isset($b['bruto']) && $b['bruto'] !== '' ? (float) $b['bruto'] : (float) ($b['netto'] ?? 0),
                    'fob' => (float) ($b['fob'] ?? 0),
                    'tarifBk' => (float) ($b['tarif_bk'] ?? 0.0),
                    'kodeFasilitasTarif' => (string) ($b['kode_fasilitas_tarif'] ?? ($b['kodeFasilitasTarif'] ?? '1')),
                    'nilaiDanaSawit' => (float) ($b['nilai_dana_sawit'] ?? 0.0),
                    'kodeDaerahAsal' => (string) ($b['kode_daerah_asal'] ?? ($b['daerah_asal'] ?? '3171')),
                    'kodeNegaraAsal' => (string) ($b['kode_negara_asal'] ?? ($b['negara_asal'] ?? 'ID')),
                    'pernyataanLartas' => (string) ($b['pernyataan_lartas'] ?? (!empty($b['has_lartas']) ? 'Y' : 'T')),
                    'barangDokumen' => array_values(array_map(fn ($sd) => ['seriDokumen' => (int) $sd], $b['barang_dokumen'] ?? [])),
                ];
            }, $w['barang'] ?? [], array_keys($w['barang'] ?? []))),
        ];
    }

}
