<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>BC 3.0 - Pemberitahuan Ekspor Barang (PEB) - {{ $shipment->ceisaDocument?->nomor_aju ?? $shipment->shipment_number }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 6mm 7mm 7mm 7mm;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 7pt;
            color: #000;
            line-height: 1.24;
            margin: 0;
            padding: 0;
            background: #fff;
        }
        * {
            box-sizing: border-box;
        }
        .screen-shell {
            max-width: 960px;
            margin: 0 auto;
            padding: 12px;
        }
        .page {
            width: 100%;
            background: #fff;
        }
        .page-break {
            page-break-before: always;
            margin-top: 14px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        td, th {
            vertical-align: top;
            padding: 2px 4px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .border-all { border: 1px solid #000; }
        .border-t { border-top: 1px solid #000; }
        .border-b { border-bottom: 1px solid #000; }
        .border-l { border-left: 1px solid #000; }
        .border-r { border-right: 1px solid #000; }
        .inner-table td {
            border: none;
            padding: 1px 2px;
        }
        .header-title {
            font-size: 10.5pt;
            font-weight: bold;
            text-align: center;
            letter-spacing: 0.4px;
            margin-bottom: 1px;
        }
        .doc-type-badge {
            font-size: 10pt;
            font-weight: bold;
            border: 1px solid #000;
            padding: 2px 6px;
            display: inline-block;
        }
        .section-band {
            background: #f3f4f6;
            font-weight: bold;
            font-size: 6.9pt;
            padding: 2px 4px;
            text-transform: uppercase;
            border-top: 1px solid #000;
            border-bottom: 1px solid #000;
        }
        .table-items th {
            background-color: #f3f4f6;
            font-weight: bold;
            border: 1px solid #000;
            text-align: left;
            font-size: 6.6pt;
            padding: 2.5px 3.5px;
        }
        .table-items td {
            border: 1px solid #000;
            font-size: 6.8pt;
            padding: 2.5px 3.5px;
        }
        .check-box {
            display: inline-block;
            width: 11px;
            height: 11px;
            border: 1px solid #000;
            text-align: center;
            line-height: 10px;
            font-size: 7.5pt;
            font-weight: bold;
            margin-right: 3px;
            vertical-align: middle;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .font-bold { font-weight: bold; }
        .mono { font-family: 'Courier New', Courier, monospace; }
        @media print {
            .no-print { display: none !important; }
            .screen-shell { max-width: none; margin: 0; padding: 0; }
            body { padding: 0; background: #fff; }
        }
    </style>
</head>
<body>

@php
    $client = $shipment->client;
    $ceisa = $shipment->ceisaDocument;
    $rawPayload = is_array($ceisa?->raw_payload) ? $ceisa->raw_payload : [];
    $headerPayload = is_array($rawPayload['header'] ?? null) ? $rawPayload['header'] : [];

    $items = $shipment->items;
    $itemsValues = $items->values();
    $itemsBySeri = $items->keyBy('nomor_urut');
    $payloadBarangList = collect($rawPayload['barang'] ?? [])->values();
    $payloadBarangBySeri = $payloadBarangList->keyBy('seriBarang');

    $entitasByKode = collect($rawPayload['entitas'] ?? [])->keyBy('kodeEntitas');
    $eksportirEntitas = $entitasByKode->get('2', []);
    $pemilikEntitas = $entitasByKode->get('7', $eksportirEntitas);
    $consigneeEntitas = $entitasByKode->get('8', []);
    $buyerEntitas = $entitasByKode->get('6', $consigneeEntitas);
    $ppjkEntitas = $entitasByKode->get('4', []);

    $angkutPayload = ($rawPayload['pengangkut'][0] ?? []);
    $kesiapanPayload = ($rawPayload['kesiapanBarang'][0] ?? []);
    $bankPayload = ($rawPayload['bankDevisa'][0] ?? []);
    $payloadDocsRaw = collect($rawPayload['dokumen'] ?? []);
    $shipmentDocs = $shipment->relationLoaded('documents') ? $shipment->documents : $shipment->documents()->get();

    $cleanAddress = static function (?string $addr): string {
        $s = trim((string) $addr);
        if ($s === '') {
            return '-';
        }
        $s = (string) preg_replace('/,?\s*KODE\s+POS\s*:\s*$/i', '', $s);
        return trim($s, " ,\t\n\r") ?: '-';
    };

    $formatDateId = static function ($rawDate, string $fallback = '-'): string {
        if ($rawDate instanceof \Carbon\CarbonInterface) {
            return $rawDate->format('d-m-Y');
        }
        $str = trim((string) $rawDate);
        if ($str === '' || $str === '-') {
            return $fallback;
        }
        $ts = strtotime($str);
        return $ts ? date('d-m-Y', $ts) : $str;
    };

    $payloadDocsBySeri = $payloadDocsRaw->keyBy(fn ($d) => (int) ($d['seriDokumen'] ?? 0));

    // Build unified render items (primary: raw_payload['barang'], fallback: shipment_items)
    $defaultOriginCountry = 'ID';
    $buildExportRow = static function (int $idx, ?array $pbRow, ?\App\Models\ShipmentItem $si) use ($defaultOriginCountry, $payloadDocsBySeri): array {
        $seri = (int) ($pbRow['seriBarang'] ?? ($si?->nomor_urut ?? ($idx + 1)));
        $satUnit = strtoupper(trim((string) ($pbRow['kodeSatuanBarang'] ?? ($si?->satuan_barang ?? ($si?->jenis_kemasan ?: 'KGM')))));
        $satQty = (float) ($pbRow['jumlahSatuan'] ?? ($si?->jumlah_satuan ?? ($si?->jumlah_kemasan ?? 1)));
        $kmQty = (float) ($pbRow['jumlahKemasan'] ?? ($si?->jumlah_kemasan ?? 1));
        $kmUnit = strtoupper(trim((string) ($pbRow['kodeJenisKemasan'] ?? ($si?->jenis_kemasan ?: 'PK'))));

        $pbNetto = isset($pbRow['netto']) && is_numeric($pbRow['netto']) ? (float) $pbRow['netto'] : null;
        $siNetto = $si !== null ? (float) $si->berat_netto : 0.0;
        $itemNetto = ($pbNetto !== null && $pbNetto > 0) ? $pbNetto : ($siNetto > 0 ? $siNetto : ($pbNetto ?? 0.0));

        $pbBruto = isset($pbRow['bruto']) && is_numeric($pbRow['bruto']) ? (float) $pbRow['bruto'] : null;
        $siBruto = $si !== null ? (float) $si->berat_bruto : 0.0;
        $itemBruto = ($pbBruto !== null && $pbBruto > 0) ? $pbBruto : ($siBruto > 0 ? $siBruto : $itemNetto);

        $rawUraian = (string) ($pbRow['uraian'] ?? ($si?->uraian_barang ?? '-'));
        $sanitized = \App\Services\Ceisa\CustomsItemSanitizer::sanitizeUraianAndUnit($rawUraian, $satUnit);
        $uraianClean = $sanitized['uraian'] !== '' ? $sanitized['uraian'] : trim($rawUraian);

        $tarifBk = 0.0;
        foreach (($pbRow['barangTarif'] ?? []) as $tRow) {
            if (strtoupper((string) ($tRow['kodeJenisPungutan'] ?? '')) === 'BK') {
                $tarifBk = (float) ($tRow['tarif'] ?? 0);
                break;
            }
        }
        if ($tarifBk <= 0 && $si !== null) {
            $tarifBk = (float) $si->tarif_bm_persen;
        }

        $kodeHsRaw = (string) ($pbRow['posTarif'] ?? ($si?->kode_hs ?? ''));
        $kodeHs = str_replace('.', '', trim($kodeHsRaw)) ?: '-';

        // Gabungkan dokumen terkait item dari payload barangDokumen & relasi DB customsDocuments
        $mergedItemDocs = [];
        $seenDocKeys = [];
        foreach (($pbRow['barangDokumen'] ?? []) as $bd) {
            $sDoc = is_array($bd) ? (int) ($bd['seriDokumen'] ?? 0) : (int) $bd;
            $docEntry = $sDoc > 0 ? $payloadDocsBySeri->get($sDoc) : null;
            $kD = trim((string) ($docEntry['kodeDokumen'] ?? ($bd['kodeDokumen'] ?? '')));
            $nD = trim((string) ($docEntry['nomorDokumen'] ?? ($bd['nomorDokumen'] ?? '')));
            if ($kD !== '' || $nD !== '') {
                $key = $kD . '|' . $nD;
                if (!isset($seenDocKeys[$key])) {
                    $mergedItemDocs[] = ['kode' => $kD ?: '-', 'nomor' => $nD ?: 'Proses', 'seri' => $sDoc];
                    $seenDocKeys[$key] = true;
                }
            }
        }
        foreach (($si?->customsDocuments ?? collect()) as $idoc) {
            $kD = trim((string) $idoc->kode_dokumen);
            $nD = trim((string) ($idoc->nomor_dokumen ?: 'Proses'));
            $key = $kD . '|' . $nD;
            if (!isset($seenDocKeys[$key])) {
                $mergedItemDocs[] = ['kode' => $kD, 'nomor' => $nD, 'seri' => null];
                $seenDocKeys[$key] = true;
            }
        }

        return [
            'seri' => $seri,
            'kode_hs' => $kodeHs,
            'kode_barang' => trim((string) ($pbRow['kodeBarang'] ?? '')) ?: '-',
            'uraian' => $uraianClean,
            'merk' => trim((string) ($pbRow['merk'] ?? '')) ?: '-',
            'tipe' => trim((string) ($pbRow['tipe'] ?? '')) ?: '-',
            'ukuran' => trim((string) ($pbRow['ukuran'] ?? '')) ?: '-',
            'spesifikasi' => trim((string) ($pbRow['spesifikasiLain'] ?? '')) ?: '-',
            'daerah_asal' => trim((string) ($pbRow['kodeDaerahAsal'] ?? '')) ?: '-',
            'negara_asal' => strtoupper(trim((string) ($pbRow['kodeNegaraAsal'] ?? ($si?->negara_asal ?? $defaultOriginCountry)))) ?: $defaultOriginCountry,
            'sat_qty' => $satQty,
            'sat_unit' => $satUnit,
            'sat_label' => \App\Services\Ceisa\CustomsItemSanitizer::formatSatuanLabel($satUnit),
            'netto' => $itemNetto,
            'bruto' => $itemBruto,
            'km_qty' => $kmQty,
            'km_unit' => $kmUnit,
            'fob' => (float) ($pbRow['fob'] ?? ($pbRow['nilaiBarang'] ?? ($si?->nilai_fob ?? 0))),
            'tarif_bk' => $tarifBk,
            'nilai_sawit' => (float) ($pbRow['nilaiDanaSawit'] ?? 0),
            'pernyataan_lartas' => strtoupper((string) ($pbRow['pernyataanLartas'] ?? (!empty($si?->has_lartas) ? 'Y' : 'T'))),
            'linked_docs' => $mergedItemDocs,
        ];
    };

    if ($payloadBarangList->isNotEmpty()) {
        $renderItems = $payloadBarangList->sortBy(fn ($r, $i) => (int) ($r['seriBarang'] ?? ($i + 1)))->values()->map(function ($pbRow, $idx) use ($itemsBySeri, $itemsValues, $buildExportRow) {
            $seri = (int) ($pbRow['seriBarang'] ?? ($idx + 1));
            $si = $itemsBySeri->get($seri) ?? $itemsValues->get($idx);
            return $buildExportRow($idx, $pbRow, $si);
        });
    } else {
        $renderItems = $itemsValues->map(function ($si, $idx) use ($payloadBarangBySeri, $payloadBarangList, $buildExportRow) {
            $seri = (int) ($si->nomor_urut ?: ($idx + 1));
            $pbRow = $payloadBarangBySeri->get($seri) ?? ($payloadBarangList->get($idx) ?? null);
            return $buildExportRow($idx, is_array($pbRow) ? $pbRow : null, $si);
        });
    }

    $itemCount = $renderItems->count();
    $chunkSize = 9;
    $itemChunks = $renderItems->chunk($chunkSize);
    $totalItemSheets = $itemCount > 1 ? $itemChunks->count() : 0;

    $nomorAju = $ceisa?->nomor_aju ?: '-';
    $tglAju = $formatDateId($ceisa?->tanggal_aju ?? ($rawPayload['tanggalAju'] ?? $ceisa?->created_at));
    $nomorDaftar = $ceisa?->nomor_daftar ?: '-';
    $tglDaftar = $formatDateId($ceisa?->tanggal_daftar);
    $kodeKantor = $ceisa?->kode_kantor ?: ($rawPayload['kodeKantor'] ?? '-');
    $kantorPabean = $ceisa?->nama_kantor_pendek ?? ($ceisa?->nama_kantor ?: (config('ceisa.kantor_pabean.' . $kodeKantor) ?? '-'));
    $kodeKantorEkspor = $rawPayload['kodeKantorEkspor'] ?? ($headerPayload['kodeKantorEkspor'] ?? $kodeKantor);

    $jenisEksporMap = [
        '1' => '1 - Ekspor Biasa',
        '2' => '2 - Ekspor Terikat Fasilitas (KITE/KB)',
        '3' => '3 - Ekspor Kembali (Re-Ekspor)',
        '4' => '4 - Ekspor Komoditas Khusus',
        '5' => '5 - Ekspor Sementara (Re-Impor)',
    ];
    $kategoriEksporMap = [
        '1' => '1 - Umum (General Cargo)',
        '2' => '2 - Barang Curah / Bea Keluar',
        '3' => '3 - Minyak & Gas (Migas)',
        '4' => '4 - Perikanan & Pertanian',
        '21' => '21 - Ekspor Barang Kena Bea Keluar',
        '31' => '31 - Ekspor dengan Fasilitas KITE',
        '32' => '32 - Ekspor dari Kawasan Berikat / TPB',
    ];
    $caraDagangMap = [
        '1' => '1 - Biasa / Normal',
        '2' => '2 - Imbal Dagang (Barter)',
        '3' => '3 - Konsinyasi',
        '4' => '4 - Maklon / Subkontrak',
        '9' => '9 - Lainnya',
    ];
    $caraBayarMap = [
        '1' => '1 - Open Account / Biasa',
        '2' => '2 - Letter of Credit (L/C)',
        '3' => '3 - Advance Payment (T/T)',
        '4' => '4 - Collection (D/P - D/A)',
        '9' => '9 - Lainnya',
    ];

    $jenisEksporCode = (string) ($rawPayload['kodeJenisEkspor'] ?? ($headerPayload['kodeJenisEkspor'] ?? '1'));
    $kategoriEksporCode = (string) ($rawPayload['kodeKategoriEkspor'] ?? ($headerPayload['kodeKategoriEkspor'] ?? '1'));
    $caraDagangCode = (string) ($rawPayload['kodeCaraDagang'] ?? ($headerPayload['kodeCaraDagang'] ?? '1'));
    $caraBayarCode = (string) ($rawPayload['kodeCaraBayar'] ?? ($headerPayload['kodeCaraBayar'] ?? '1'));

    $flagCurahCode = (string) ($rawPayload['flagCurah'] ?? '2');
    $flagMigasCode = (string) ($rawPayload['flagMigas'] ?? '2');
    $flagBarkirCode = strtoupper((string) ($rawPayload['flagBarkir'] ?? 'T'));
    $flagCurahLabel = $flagCurahCode === '1' ? '1 - Ya (Curah)' : '2 - Tidak (Non-Curah)';
    $flagMigasLabel = $flagMigasCode === '1' ? '1 - Ya (Migas)' : '2 - Tidak (Non-Migas)';
    $flagBarkirLabel = $flagBarkirCode === 'Y' ? 'Y - Ya (Barang Kiriman)' : 'T - Tidak';

    $jenisEksporLabel = $jenisEksporMap[$jenisEksporCode] ?? $jenisEksporCode;
    $kategoriEksporLabel = $kategoriEksporMap[$kategoriEksporCode] ?? $kategoriEksporCode;
    $caraDagangLabel = $caraDagangMap[$caraDagangCode] ?? $caraDagangCode;
    $caraBayarLabel = $caraBayarMap[$caraBayarCode] ?? $caraBayarCode;
    $eksportirStatus = strtoupper(trim((string) ($eksportirEntitas['kodeStatus'] ?? 'LAINNYA'))) ?: 'LAINNYA';

    // Entitas dinamis
    $eksportirNama = $eksportirEntitas['namaEntitas'] ?? ($ceisa?->nama_perusahaan_lokal ?: ($client?->name ?? config('ceisa.company.name', '-')));
    $eksportirNpwp = $eksportirEntitas['nomorIdentitas'] ?? ($ceisa?->npwp_perusahaan_lokal ?: ($client?->npwp ?? config('ceisa.company.npwp', '-')));
    $eksportirNib = $eksportirEntitas['nibEntitas'] ?? ($client?->nib ?? config('ceisa.company.nib', '-'));
    $eksportirAlamat = $cleanAddress($eksportirEntitas['alamatEntitas'] ?? ($client?->address ?? config('ceisa.company.address', '-')));

    $pemilikNama = $pemilikEntitas['namaEntitas'] ?? $eksportirNama;
    $pemilikNpwp = $pemilikEntitas['nomorIdentitas'] ?? $eksportirNpwp;
    $pemilikAlamat = $cleanAddress($pemilikEntitas['alamatEntitas'] ?? $eksportirAlamat);

    $buyerNama = $buyerEntitas['namaEntitas'] ?? ($ceisa?->nama_mitra_luar_negeri ?: ($shipment->buyer_name ?? ($shipment->supplier_name ?? '-')));
    $buyerNegara = strtoupper(trim((string) ($buyerEntitas['kodeNegara'] ?? ($ceisa?->negara_mitra_luar_negeri ?: ($rawPayload['kodeNegaraTujuan'] ?? ($shipment->country_of_destination ?? '-'))))));
    $buyerAlamat = $cleanAddress($buyerEntitas['alamatEntitas'] ?? ($shipment->buyer_address ?? '-'));

    $consigneeNama = $consigneeEntitas['namaEntitas'] ?? $buyerNama;
    $consigneeNegara = strtoupper(trim((string) ($consigneeEntitas['kodeNegara'] ?? $buyerNegara)));
    $consigneeAlamat = $cleanAddress($consigneeEntitas['alamatEntitas'] ?? $buyerAlamat);

    $ppjkNama = $ppjkEntitas['namaEntitas'] ?? config('ceisa.company.name', '-');
    $ppjkNpwp = $ppjkEntitas['nomorIdentitas'] ?? config('ceisa.company.npwp', '-');
    $ppjkAlamat = $cleanAddress($ppjkEntitas['alamatEntitas'] ?? config('ceisa.company.address', '-'));

    // Pengangkutan, Pelabuhan & Kesiapan Barang (PKB)
    $caraAngkutKode = (string) ($angkutPayload['kodeCaraAngkut'] ?? ($rawPayload['kodeJenisPengangkutan'] ?? '1'));
    $caraAngkutLabel = match ($caraAngkutKode) {
        '4' => '4 - UDARA',
        '3' => '3 - DARAT',
        '2' => '2 - KERETA API',
        default => '1 - LAUT',
    };
    $vesselName = $angkutPayload['namaPengangkut'] ?? ($shipment->nama_kapal ?: '-');
    $voyageNo = $angkutPayload['nomorPengangkut'] ?? ($shipment->voyage_no ?: '-');
    $vesselFlag = strtoupper(trim((string) ($angkutPayload['kodeBendera'] ?? ($shipment->bendera_kapal ?: '-'))));
    $etdDate = $formatDateId($rawPayload['tanggalEkspor'] ?? ($shipment->etd_date ?? null));

    $pelMuat = strtoupper(trim((string) ($rawPayload['kodePelMuat'] ?? ($shipment->pelabuhan_muat ?: '-'))));
    $pelEkspor = strtoupper(trim((string) ($rawPayload['kodePelEkspor'] ?? $pelMuat)));
    $pelBongkar = strtoupper(trim((string) ($rawPayload['kodePelBongkar'] ?? ($shipment->pelabuhan_bongkar ?: '-'))));
    $pelTujuan = strtoupper(trim((string) ($rawPayload['kodePelTujuan'] ?? $pelBongkar)));
    $kodeTps = strtoupper(trim((string) ($rawPayload['kodeTps'] ?? ($shipment->tps_location ?: '-'))));

    $lokasiPkb = $kesiapanPayload['lokasiSiapPeriksa'] ?? ($ceisa?->lokasi_siap_periksa ?: '-');
    $tglPkb = $formatDateId($kesiapanPayload['tanggalPkb'] ?? ($rawPayload['tanggalPeriksa'] ?? $ceisa?->tanggal_periksa));
    $picPkb = $kesiapanPayload['namaPic'] ?? ($ceisa?->pic_pembuat ?: '-');
    $telpPkb = $kesiapanPayload['nomorTelpPic'] ?? ($ceisa?->telepon_pembuat ?: '-');

    // Dokumen Pelengkap
    $docNameMap = array_map('strtoupper', \App\Models\CeisaReference::dokumenNameMap());

    $attachmentRows = [];
    if ($payloadDocsRaw->isNotEmpty()) {
        foreach ($payloadDocsRaw->sortBy(fn ($d) => (int) ($d['seriDokumen'] ?? 999))->values() as $idx => $pd) {
            $kDok = trim((string) ($pd['kodeDokumen'] ?? '-'));
            $nDok = trim((string) ($pd['nomorDokumen'] ?? ''));
            $customName = trim((string) ($pd['namaDokumen'] ?? ''));
            $attachmentRows[] = [
                'no' => $idx + 1,
                'kode' => $kDok,
                'nama' => $customName !== '' ? strtoupper($customName) : ($docNameMap[$kDok] ?? 'DOKUMEN PELENGKAP EKSPOR'),
                'nomor' => $nDok !== '' ? $nDok : '-',
                'tanggal' => $formatDateId($pd['tanggalDokumen'] ?? null),
            ];
        }
    } else {
        $docFallbackCandidates = [
            ['380', $shipment->invoice_number, $shipmentDocs->firstWhere('jenis_dokumen', 'INVOICE')?->created_at],
            ['705', $shipment->nomor_bl_awb, $shipment->tgl_bl_awb],
            ['217', $shipment->packing_list_number, $shipmentDocs->firstWhere('jenis_dokumen', 'PACKING_LIST')?->created_at],
        ];
        foreach ($docFallbackCandidates as [$cKode, $cNomor, $cTgl]) {
            if (!empty($cNomor)) {
                $attachmentRows[] = [
                    'no' => count($attachmentRows) + 1,
                    'kode' => $cKode,
                    'nama' => $docNameMap[$cKode] ?? 'DOKUMEN EKSPOR',
                    'nomor' => (string) $cNomor,
                    'tanggal' => $formatDateId($cTgl),
                ];
            }
        }
    }

    $existingAttKeys = collect($attachmentRows)->map(fn ($r) => $r['kode'] . '|' . $r['nomor'])->all();
    foreach ($shipment->itemCustomsDocuments as $cDoc) {
        $cKey = trim((string) $cDoc->kode_dokumen) . '|' . trim((string) ($cDoc->nomor_dokumen ?: ''));
        if (!in_array($cKey, $existingAttKeys, true)) {
            $attachmentRows[] = [
                'no' => count($attachmentRows) + 1,
                'kode' => $cDoc->kode_dokumen,
                'nama' => strtoupper((string) ($cDoc->nama_dokumen ?: ($docNameMap[$cDoc->kode_dokumen] ?? 'DOKUMEN LARTAS EKSPOR'))),
                'nomor' => $cDoc->nomor_dokumen ?: 'DALAM PROSES',
                'tanggal' => $cDoc->tanggal_dokumen ? $cDoc->tanggal_dokumen->format('d-m-Y') : '-',
            ];
        }
    }

    $kontainerRowsPre = collect($rawPayload['kontainer'] ?? []);
    $kontainerListArr = $kontainerRowsPre->values()->all();
    $hasContainerSheet = count($kontainerListArr) > 2;
    $containerChunks = $hasContainerSheet ? array_chunk($kontainerListArr, 30) : [];
    $totalContainerPages = count($containerChunks);

    $hasAttachmentSheet = count($attachmentRows) > 6;
    $attachmentChunks = $hasAttachmentSheet ? array_chunk($attachmentRows, 24) : [];
    $totalPages = 1 + $totalItemSheets + $totalContainerPages + count($attachmentChunks);

    // Transaksi, Valuta, Bank Devisa DHE & Berat Header
    $valuta = strtoupper(trim((string) ($rawPayload['kodeValuta'] ?? ($ceisa?->kode_valuta ?: ($shipment->kode_valuta ?: 'USD')))));
    $kursNdbm = (float) ($rawPayload['ndpbm'] ?? ($ceisa?->ndbm_kurs ?: ($shipment->ndbm_kurs ?? 0)));
    $incoterm = strtoupper(trim((string) ($rawPayload['kodeIncoterm'] ?? ($headerPayload['kodeIncoterm'] ?? 'FOB'))));
    $kodeAsuransiPeb = strtoupper(trim((string) ($rawPayload['kodeAsuransi'] ?? 'LN'))) ?: 'LN';
    $nilaiMaklonValuta = (float) ($rawPayload['nilaiMaklon'] ?? ($headerPayload['nilaiMaklon'] ?? 0));

    $itemsSumFob = (float) $renderItems->sum('fob');
    $fobValuta = isset($rawPayload['fob']) && is_numeric($rawPayload['fob']) && (float) $rawPayload['fob'] > 0
        ? (float) $rawPayload['fob']
        : ($itemsSumFob > 0 ? $itemsSumFob : (float) ($ceisa?->total_nilai ?: ($shipment->total_nilai_valuta ?? 0)));
    $fobRupiah = (float) ($headerPayload['fobRupiah'] ?? ($ceisa?->total_nilai_idr ?: ($shipment->total_nilai_idr ?: ($fobValuta * $kursNdbm))));
    $freightValuta = (float) ($rawPayload['freight'] ?? ($headerPayload['freight'] ?? 0));
    $asuransiValuta = (float) ($rawPayload['asuransi'] ?? ($headerPayload['asuransi'] ?? 0));

    $bankKode = strtoupper(trim((string) ($bankPayload['kodeBank'] ?? ($ceisa?->bank_kode ?: '-'))));
    $bankNama = trim((string) ($bankPayload['namaBank'] ?? ($ceisa?->bank_nama ?: '-')));

    // Berat Kotor & Berat Bersih Header
    $itemsSumNetto = (float) $renderItems->sum('netto');
    $itemsSumBruto = (float) $renderItems->sum('bruto');
    $payloadBruto = (float) ($rawPayload['bruto'] ?? ($headerPayload['bruto'] ?? 0));
    $payloadNetto = (float) ($rawPayload['netto'] ?? ($headerPayload['netto'] ?? 0));
    $headerBruto = $payloadBruto > 0 ? $payloadBruto
        : ((float) ($ceisa?->total_bruto ?? 0) > 0 ? (float) $ceisa->total_bruto
        : ((float) ($shipment->total_bruto ?? 0) > 0 ? (float) $shipment->total_bruto : $itemsSumBruto));
    $headerNetto = $payloadNetto > 0 ? $payloadNetto
        : ((float) ($ceisa?->total_netto ?? 0) > 0 ? (float) $ceisa->total_netto
        : ((float) ($shipment->total_netto ?? 0) > 0 ? (float) $shipment->total_netto : $itemsSumNetto));

    // Peti Kemas & Kemasan
    $kontainerRows = collect($rawPayload['kontainer'] ?? []);
    if ($kontainerRows->isNotEmpty()) {
        $kontainerText = $kontainerRows->map(function ($k) {
            $no = trim((string) ($k['nomorKontainer'] ?? ($k['nomor'] ?? '')));
            if ($no === '') {
                return null;
            }
            $uk = trim((string) ($k['kodeUkuranKontainer'] ?? ($k['ukuran'] ?? '')));
            $jn = trim((string) ($k['kodeJenisKontainer'] ?? ($k['jenis'] ?? '')));
            $spec = trim(implode(' ', array_filter([$uk ? $uk . "'" : '', $jn])));
            return $spec !== '' ? "{$no} ({$spec})" : $no;
        })->filter()->implode(', ');
        if ($kontainerText === '') {
            $kontainerText = $shipment->nomor_kontainer ?: '-';
        }
    } else {
        $kontainerText = $shipment->nomor_kontainer ?: '-';
    }

    $kemasanRows = collect($rawPayload['kemasan'] ?? []);
    if ($kemasanRows->isNotEmpty()) {
        $kemasanDisplay = $kemasanRows->map(function ($km) {
            $q = (int) ($km['jumlahKemasan'] ?? 0);
            $j = strtoupper(trim((string) ($km['kodeJenisKemasan'] ?? 'PK')));
            $m = trim((string) ($km['merkKemasan'] ?? ''));
            return number_format($q) . ' ' . $j . ($m !== '' && $m !== '-' ? " ({$m})" : '');
        })->implode(', ');
    } else {
        $kemasanQty = (int) ($ceisa?->total_kemasan ?: ($shipment->total_kemasan ?? 0));
        $kemasanJenis = strtoupper(trim((string) ($shipment->jenis_kemasan ?: 'PK')));
        $kemasanDisplay = $kemasanQty > 0 ? (number_format($kemasanQty) . ' ' . $kemasanJenis) : '-';
    }

    // Pungutan Ekspor dinamis
    $pungutanColl = collect($rawPayload['pungutan'] ?? [])->keyBy('kodeJenisPungutan');
    $beaKeluarIdr = (float) ($pungutanColl->get('BK')['dibayar'] ?? ($headerPayload['totalBeaKeluar'] ?? ($headerPayload['totalBkIdr'] ?? 0)));
    $beaKeluarDibebaskanIdr = (float) ($pungutanColl->get('BK')['dibebaskan'] ?? 0);
    $beaKeluarDitangguhkanIdr = (float) ($pungutanColl->get('BK')['ditangguhkan'] ?? 0);
    $danaSawitIdr = (float) ($pungutanColl->get('DANA_SAWIT')['dibayar'] ?? ($rawPayload['totalDanaSawit'] ?? ($headerPayload['totalDanaSawitIdr'] ?? 0)));
    $totalPungutanIdr = (float) ($pungutanColl->get('TOTAL')['dibayar'] ?? ($headerPayload['totalPungutanIdr'] ?? ($beaKeluarIdr + $danaSawitIdr)));

    // Pernyataan & TTD dinamis
    $kotaTtd = strtoupper(trim((string) ($rawPayload['kotaTtd'] ?? ($rawPayload['pernyataan']['kotaTtd'] ?? 'JAKARTA'))));
    $tglTtd = $formatDateId($rawPayload['tanggalTtd'] ?? ($rawPayload['pernyataan']['tanggalTtd'] ?? ($ceisa?->created_at ?? now())));
    $namaTtd = strtoupper(trim((string) ($rawPayload['namaTtd'] ?? ($rawPayload['pernyataan']['namaTtd'] ?? ($picPkb !== '-' ? $picPkb : config('ceisa.company.name', '-'))))));
    $jabatanTtd = strtoupper(trim((string) ($rawPayload['jabatanTtd'] ?? ($rawPayload['pernyataan']['jabatanTtd'] ?? 'KUASA EKSPORTIR / PPJK'))));
@endphp

@if(empty($isPdf))
<div class="screen-shell">
    <!-- Print Control Bar (Screen Preview Only) -->
    <div class="no-print" style="background: #0f172a; color: #ffffff; padding: 10px 16px; margin-bottom: 12px; border-radius: 8px; border: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: center; gap: 12px; font-family: system-ui, -apple-system, sans-serif;">
        <div>
            <strong style="font-size: 11pt; color: #ffffff;">Pratinjau Dokumen Pabean Resmi BC 3.0 (PEB)</strong>
            <span style="font-size: 9pt; color: #cbd5e1; margin-left: 10px;">No. Aju: <strong>{{ $nomorAju }}</strong> | {{ $itemCount }} Pos Barang</span>
        </div>
        <div style="display: flex; gap: 8px;">
            <button type="button" onclick="window.print()" style="background: #059669; color: #ffffff; border: none; padding: 6px 14px; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 8.5pt;">
                Cetak Dokumen / Simpan PDF
            </button>
            <a href="?download=1" style="background: #0284c7; color: #ffffff; text-decoration: none; padding: 6px 14px; border-radius: 6px; font-weight: bold; display: inline-block; font-size: 8.5pt;">
                Download PDF Langsung
            </a>
        </div>
    </div>
@endif

    <!-- ======================================================== -->
    <!-- HALAMAN 1: LEMBAR UTAMA BC 3.0 (PEB)                      -->
    <!-- ======================================================== -->
    <div class="page">
        <table class="inner-table" style="margin-bottom: 3px;">
            <tr>
                <td style="width: 24%; font-size: 6.7pt; font-weight: bold;">
                    KEMENTERIAN KEUANGAN RI<br>
                    DIREKTORAT JENDERAL BEA DAN CUKAI
                </td>
                <td style="width: 56%; text-align: center;">
                    <div class="header-title">PEMBERITAHUAN EKSPOR BARANG (PEB)</div>
                    <div style="font-size: 6.7pt; color: #333;">Ref. Shipment: <strong>{{ $shipment->shipment_number }}</strong></div>
                </td>
                <td style="width: 20%; text-align: right;">
                    <span class="doc-type-badge">BC 3.0</span>
                </td>
            </tr>
        </table>

        <!-- Kotak Header Kantor, Pengajuan & Skema Ekspor Resmi BC 3.0 -->
        <table class="border-all" style="margin-bottom: 3px;">
            <tr>
                <td style="width: 20%; white-space: nowrap;" class="font-bold">A. KANTOR PABEAN MUAT</td>
                <td style="width: 2%; text-align: center;">:</td>
                <td style="width: 36%;">{{ $kantorPabean }} ({{ $kodeKantor }})</td>
                <td style="width: 18%;" class="border-l font-bold">Kantor Pabean Ekspor</td>
                <td style="width: 24%; text-align: right;">: {{ $kodeKantorEkspor }} &nbsp;|&nbsp; Hal. 1 dari {{ $totalPages }}</td>
            </tr>
            <tr class="border-t">
                <td class="font-bold">Nomor Pengajuan (Aju)</td>
                <td class="text-center">:</td>
                <td class="font-bold mono">{{ $nomorAju }}</td>
                <td class="border-l font-bold">Tanggal Pengajuan</td>
                <td class="text-right">: {{ $tglAju }}</td>
            </tr>
            <tr class="border-t">
                <td class="font-bold">No. Pendaftaran / NPE</td>
                <td class="text-center">:</td>
                <td class="font-bold">{{ $nomorDaftar }}</td>
                <td class="border-l font-bold">Tanggal NPE / Daftar</td>
                <td class="text-right">: {{ $tglDaftar }}</td>
            </tr>
            <tr class="border-t">
                <td colspan="5" style="padding: 0;">
                    <table>
                        <tr>
                            <td style="width: 25%;" class="border-r">
                                <span class="check-box">{{ $jenisEksporCode }}</span><strong>B. JENIS EKSPOR:</strong><br>
                                <span style="font-size: 6.4pt;">{{ $jenisEksporLabel }}</span>
                            </td>
                            <td style="width: 25%;" class="border-r">
                                <span class="check-box">{{ $kategoriEksporCode }}</span><strong>C. KATEGORI EKSPOR:</strong><br>
                                <span style="font-size: 6.4pt;">{{ $kategoriEksporLabel }}</span>
                            </td>
                            <td style="width: 25%;" class="border-r">
                                <span class="check-box">{{ $caraDagangCode }}</span><strong>D. CARA PERDAGANGAN:</strong><br>
                                <span style="font-size: 6.4pt;">{{ $caraDagangLabel }}</span>
                            </td>
                            <td style="width: 25%;">
                                <span class="check-box">{{ $caraBayarCode }}</span><strong>E. CARA PEMBAYARAN:</strong><br>
                                <span style="font-size: 6.4pt;">{{ $caraBayarLabel }}</span>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
            <tr class="border-t" style="background: #f9fafb;">
                <td colspan="5" style="font-size: 6.5pt; padding: 2px 4px;">
                    <strong>Flag Skema CEISA 4.0:</strong> &nbsp;
                    Curah: <strong>{{ $flagCurahLabel }}</strong> &nbsp;|&nbsp;
                    Migas: <strong>{{ $flagMigasLabel }}</strong> &nbsp;|&nbsp;
                    Barang Kiriman: <strong>{{ $flagBarkirLabel }}</strong>
                </td>
            </tr>
        </table>

        <!-- A. ENTITAS EKSPOR -->
        <table class="border-all" style="margin-bottom: 3px;">
            <tr>
                <td colspan="2" class="section-band">H. DATA PEMBERITAHUAN &mdash; ENTITAS KEPABEANAN (1&ndash;11)</td>
            </tr>
            <tr>
                <td style="width: 50%;" class="border-r">
                    <strong>1. EKSPORTIR (Identitas / Nama / Alamat / Status) :</strong><br>
                    <strong>2. NPWP / NITKU :</strong> <span class="mono">{{ $eksportirNpwp }}</span> &nbsp;|&nbsp; <strong>3. NIB :</strong> <span class="mono">{{ $eksportirNib }}</span><br>
                    <strong>4. Nama &amp; Status :</strong> {{ $eksportirNama }} <span style="font-size: 6.4pt;">({{ $eksportirStatus }})</span><br>
                    <strong>Alamat :</strong> {{ $eksportirAlamat }}
                </td>
                <td style="width: 50%;">
                    <strong>5. PENERIMA (CONSIGNEE) &amp; 7. PEMBELI (BUYER) LUAR NEGERI :</strong><br>
                    <strong>Pembeli (Buyer) :</strong> {{ $buyerNama }} ({{ $buyerNegara }})<br>
                    <strong>6/8. Alamat :</strong> {{ $buyerAlamat }}<br>
                    @if($consigneeNama !== $buyerNama && $consigneeNama !== '-')
                        <strong>Penerima (Consignee) :</strong> {{ $consigneeNama }} ({{ $consigneeNegara }})
                    @endif
                </td>
            </tr>
            <tr class="border-t">
                <td class="border-r">
                    <strong>9. PEMILIK BARANG :</strong><br>
                    <strong>NPWP :</strong> <span class="mono">{{ $pemilikNpwp }}</span> &nbsp;|&nbsp; <strong>Nama :</strong> {{ $pemilikNama }}<br>
                    <strong>Alamat :</strong> {{ $pemilikAlamat }}
                </td>
                <td>
                    <strong>10&ndash;11. PPJK (KUASA PENGURUSAN PABEAN) :</strong><br>
                    <strong>NPWP :</strong> <span class="mono">{{ $ppjkNpwp }}</span> &nbsp;|&nbsp; <strong>Nama :</strong> {{ $ppjkNama }}<br>
                    <strong>Alamat :</strong> {{ $ppjkAlamat }}
                </td>
            </tr>
        </table>

        <!-- B. PENGANGKUTAN, PELABUHAN & KESIAPAN BARANG (PKB) -->
        <table class="border-all" style="margin-bottom: 3px;">
            <tr>
                <td colspan="4" class="section-band">DATA PENGANGKUTAN, PELABUHAN &amp; KESIAPAN PEMERIKSAAN BARANG (12&ndash;24)</td>
            </tr>
            <tr>
                <td style="width: 24%;" class="border-r"><strong>12. Cara Pengangkutan:</strong><br>{{ $caraAngkutLabel }}</td>
                <td style="width: 34%;" class="border-r"><strong>13. Nama Sarana Pengangkut:</strong><br>{{ $vesselName }}</td>
                <td style="width: 22%;" class="border-r"><strong>14. No. Voyage / Flight:</strong><br><span class="mono">{{ $voyageNo }}</span></td>
                <td style="width: 20%;"><strong>15. Bendera &amp; Tgl Ekspor:</strong><br>{{ $vesselFlag }} &nbsp;|&nbsp; {{ $etdDate }}</td>
            </tr>
            <tr class="border-t">
                <td class="border-r"><strong>16. Pelabuhan Muat Asal:</strong><br>{{ $pelMuat }}</td>
                <td class="border-r"><strong>17. Pelabuhan Muat Ekspor:</strong><br>{{ $pelEkspor }}</td>
                <td class="border-r"><strong>18. Pelabuhan Bongkar:</strong><br>{{ $pelBongkar }}</td>
                <td><strong>19. Pelabuhan &amp; Negara Tujuan:</strong><br>{{ $pelTujuan }} ({{ $buyerNegara }})</td>
            </tr>
            <tr class="border-t">
                <td class="border-r"><strong>20. Tempat Penimbunan (TPS):</strong><br>{{ $kodeTps }}</td>
                <td class="border-r"><strong>21. Lokasi Siap Periksa (PKB):</strong><br>{{ $lokasiPkb }}</td>
                <td class="border-r"><strong>22. Tanggal Periksa (PKB):</strong><br>{{ $tglPkb }}</td>
                <td><strong>23&ndash;24. PIC / Telp PKB:</strong><br>{{ $picPkb }} ({{ $telpPkb }})</td>
            </tr>
        </table>

        <!-- C. DOKUMEN PELENGKAP & D. TRANSAKSI EKSPOR / DHE -->
        <table class="border-all" style="margin-bottom: 3px;">
            <tr>
                <td style="width: 52%; padding: 0;" class="border-r">
                    <table>
                        <tr>
                            <td colspan="3" class="section-band" style="border-top: none;">DOKUMEN PELENGKAP PABEAN (25&ndash;27)</td>
                        </tr>
                        <tr style="background: #f9fafb; font-size: 6.5pt;">
                            <th style="width: 14%; text-align: center;" class="border-r border-b">Kode</th>
                            <th style="width: 48%;" class="border-r border-b">Nama / Jenis Dokumen</th>
                            <th style="width: 38%;" class="border-b">Nomor &amp; Tanggal</th>
                        </tr>
                        @forelse(array_slice($attachmentRows, 0, 6) as $att)
                            <tr class="border-b">
                                <td class="text-center font-bold border-r">{{ $att['kode'] }}</td>
                                <td class="border-r">{{ $att['nama'] }}</td>
                                <td><strong>{{ $att['nomor'] }}</strong><br><span style="font-size: 6.2pt;">Tgl: {{ $att['tanggal'] }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="text-center" style="padding: 6px; color: #555;">Belum ada dokumen pelengkap.</td>
                            </tr>
                        @endforelse
                        @if($hasAttachmentSheet)
                            <tr>
                                <td colspan="3" class="text-center font-bold" style="font-size: 6.4pt;">
                                    + {{ count($attachmentRows) - 6 }} dokumen lainnya tercantum pada Lembar Lanjutan Dokumen
                                </td>
                            </tr>
                        @endif
                    </table>
                </td>
                <td style="width: 48%; padding: 0;">
                    <table>
                        <tr>
                            <td colspan="2" class="section-band" style="border-top: none;">TRANSAKSI EKSPOR &amp; BANK DEVISA / DHE (28&ndash;34)</td>
                        </tr>
                        <tr class="border-b">
                            <td style="width: 50%;" class="border-r"><strong>28. Valuta / Incoterm:</strong><br>{{ $valuta }} / {{ $incoterm }}</td>
                            <td style="width: 50%;" class="text-right"><strong>29. Kurs NDPBM:</strong><br>Rp {{ number_format($kursNdbm, 2) }}</td>
                        </tr>
                        <tr class="border-b">
                            <td class="border-r"><strong>30. Nilai FOB ({{ $valuta }}):</strong><br><span class="font-bold">{{ number_format($fobValuta, 2) }}</span></td>
                            <td class="text-right"><strong>Nilai FOB (IDR):</strong><br><span class="font-bold">Rp {{ number_format($fobRupiah, 0, ',', '.') }}</span></td>
                        </tr>
                        <tr class="border-b">
                            <td class="border-r"><strong>31. Freight:</strong> {{ number_format($freightValuta, 2) }}</td>
                            <td class="text-right"><strong>32. Asuransi ({{ $kodeAsuransiPeb }}):</strong> {{ number_format($asuransiValuta, 2) }}</td>
                        </tr>
                        @if($nilaiMaklonValuta > 0)
                            <tr class="border-b">
                                <td colspan="2"><strong>33. Nilai Jasa Maklon ({{ $valuta }}):</strong> <span class="font-bold">{{ number_format($nilaiMaklonValuta, 2) }}</span></td>
                            </tr>
                        @endif
                        <tr>
                            <td colspan="2">
                                <strong>34. Bank Devisa Hasil Ekspor (DHE):</strong><br>
                                {{ $bankKode }} - {{ $bankNama }}
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- PETI KEMAS, KEMASAN & BERAT HEADER (35 - 38) -->
        <table class="border-all" style="margin-bottom: 3px;">
            <tr>
                <td style="width: 34%;" class="border-r">
                    <strong>35. Nomor, Ukuran &amp; Tipe Peti Kemas:</strong><br>
                    @if($hasContainerSheet)
                        <span class="font-bold">{{ count($kontainerListArr) }} Peti Kemas &mdash; Lihat Lembar Lanjutan Peti Kemas</span>
                    @else
                        <span class="font-bold">{{ $kontainerText }}</span>
                    @endif
                </td>
                <td style="width: 32%;" class="border-r">
                    <strong>36. Jumlah, Jenis &amp; Merek Kemasan:</strong><br>
                    <span class="font-bold">{{ $kemasanDisplay }}</span>
                </td>
                <td style="width: 17%;" class="border-r">
                    <strong>37. Berat Kotor (Kg):</strong><br>
                    <span class="font-bold">{{ number_format($headerBruto, 4) }} Kg</span>
                </td>
                <td style="width: 17%;">
                    <strong>38. Berat Bersih (Kg):</strong><br>
                    <span class="font-bold">{{ number_format($headerNetto, 4) }} Kg</span>
                </td>
            </tr>
        </table>

        <!-- E. RINCIAN BARANG EKSPOR -->
        <table class="table-items" style="margin-bottom: 3px;">
            <thead>
                <tr>
                    <th colspan="6" style="background: #f3f4f6; font-size: 7pt;">E. RINCIAN DATA BARANG EKSPOR ({{ $itemCount }} POS BARANG)</th>
                </tr>
                <tr>
                    <th style="width: 4%; text-align: center;">No.</th>
                    <th style="width: 35%;">Pos Tarif HS &amp; Uraian Jenis Barang (Merek, Tipe, Ukuran, Spek)</th>
                    <th style="width: 12%;">Daerah &amp; Negara Asal</th>
                    <th style="width: 18%;">Jumlah, Satuan &amp; Kemasan</th>
                    <th style="width: 15%; text-align: right;">Berat Bersih (Kg)</th>
                    <th style="width: 16%; text-align: right;">Nilai FOB ({{ $valuta }}) &amp; BK</th>
                </tr>
            </thead>
            <tbody>
                @if($itemCount > 1)
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 12px 8px; font-weight: bold; font-size: 7.4pt;">
                            -------------------------- {{ $itemCount }} Jenis barang ekspor. Lihat Lembar Lanjutan Data Barang Ekspor --------------------------
                        </td>
                    </tr>
                @elseif($itemCount === 1)
                    @php $r = $renderItems->first(); @endphp
                    <tr>
                        <td class="text-center font-bold">{{ $r['seri'] }}</td>
                        <td>
                            <strong>Pos Tarif : {{ $r['kode_hs'] }}</strong> &nbsp; Kode Brg : {{ $r['kode_barang'] }}<br>
                            <strong>Uraian :</strong> {{ $r['uraian'] }}<br>
                            <span style="font-size: 6.3pt; color: #333;">
                                Merk: {{ $r['merk'] }}, Tipe: {{ $r['tipe'] }}, Ukuran: {{ $r['ukuran'] }}, Spek: {{ $r['spesifikasi'] }}
                            </span>
                            @if(!empty($r['linked_docs']))
                                <div style="font-size: 6.3pt; color: #1e3a8a; margin-top: 2px;">
                                    <strong>Lampiran Izin / Dok. Barang:</strong>
                                    @foreach($r['linked_docs'] as $idoc)
                                        [{{ $idoc['kode'] }}] {{ $idoc['nomor'] }}@if(!$loop->last), @endif
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td>
                            Daerah: {{ $r['daerah_asal'] }}<br>
                            Negara: <strong>{{ $r['negara_asal'] }}</strong>
                        </td>
                        <td>
                            {{ number_format($r['sat_qty'], 4) }} {{ $r['sat_label'] }}<br>
                            <span style="font-size: 6.3pt;">Kemasan: {{ number_format($r['km_qty'], 0) }} {{ $r['km_unit'] }}</span>
                        </td>
                        <td class="text-right">
                            <strong>Berat Bersih: {{ number_format($r['netto'], 4) }} Kg</strong>
                            @if($r['bruto'] > 0 && abs($r['bruto'] - $r['netto']) > 0.0001)
                                <br><span style="font-size: 6.2pt; color: #444;">Bruto: {{ number_format($r['bruto'], 4) }} Kg</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <strong>{{ number_format($r['fob'], 2) }}</strong><br>
                            <span style="font-size: 6.3pt;">Tarif BK: {{ number_format($r['tarif_bk'], 2) }}%</span>
                        </td>
                    </tr>
                @else
                    <tr>
                        <td colspan="6" class="text-center" style="padding: 12px; color: #555;">
                            Data barang ekspor belum tersedia di sistem.
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>

        <!-- F. PUNGUTAN EKSPOR & STATUS NPE -->
        <table class="border-all" style="margin-bottom: 3px;">
            <tr>
                <td colspan="2" class="section-band">F. PUNGUTAN EKSPOR &amp; STATUS NOTA PELAYANAN EKSPOR (NPE)</td>
            </tr>
            <tr>
                <td style="width: 50%;" class="border-r">
                    <strong>PUNGUTAN EKSPOR (IDR):</strong><br>
                    - Bea Keluar (BK): <strong>Rp {{ number_format($beaKeluarIdr, 0, ',', '.') }}</strong><br>
                    @if($beaKeluarDibebaskanIdr > 0)
                        - Bea Keluar Dibebaskan: <strong>Rp {{ number_format($beaKeluarDibebaskanIdr, 0, ',', '.') }}</strong><br>
                    @endif
                    @if($beaKeluarDitangguhkanIdr > 0)
                        - Bea Keluar Ditangguhkan: <strong>Rp {{ number_format($beaKeluarDitangguhkanIdr, 0, ',', '.') }}</strong><br>
                    @endif
                    - Pungutan Sawit / BPDPKS: <strong>Rp {{ number_format($danaSawitIdr, 0, ',', '.') }}</strong><br>
                    - Total Kewajiban Pungutan Ekspor: <strong>Rp {{ number_format($totalPungutanIdr, 0, ',', '.') }}</strong>
                </td>
                <td style="width: 50%;">
                    <strong>STATUS RESPON CEISA 4.0:</strong><br>
                    Status Dokumen: <strong>{{ $ceisa?->status ?? 'DRAFT' }}</strong><br>
                    Nomor NPE / Pendaftaran: <strong>{{ $nomorDaftar }}</strong><br>
                    Tanggal NPE / Pendaftaran: <strong>{{ $tglDaftar }}</strong>
                </td>
            </tr>
        </table>

        <!-- G. PERNYATAAN EKSPORTIR & H. CATATAN BEA CUKAI -->
        <table class="border-all" style="margin-bottom: 3px;">
            <tr>
                <td style="width: 56%;" class="section-band border-r">G. PERNYATAAN EKSPORTIR / PPJK</td>
                <td style="width: 44%;" class="section-band">H. CATATAN PEJABAT BEA CUKAI / NPE</td>
            </tr>
            <tr>
                <td class="border-r">
                    <div style="font-size: 6.6pt; line-height: 1.2;">
                        Dengan ini saya menyatakan bertanggung jawab atas kebenaran hal-hal yang diberitahukan dalam dokumen Pemberitahuan Ekspor Barang (PEB) ini serta keabsahan dokumen pelengkap pabean sesuai ketentuan kepabeanan yang berlaku.
                    </div>
                    <div style="margin-top: 8px; text-align: center;">
                        {{ $kotaTtd }}, {{ $tglTtd }}<br>
                        <strong>{{ $jabatanTtd }}</strong><br><br><br>
                        <strong>( {{ $namaTtd }} )</strong>
                    </div>
                </td>
                <td>
                    Status Dokumen: <strong>{{ $ceisa?->status ?? 'DRAFT' }}</strong><br>
                    No. Pendaftaran / NPE: <strong>{{ $nomorDaftar }}</strong><br>
                    Tanggal NPE: <strong>{{ $tglDaftar }}</strong><br>
                    <span style="font-size: 6.4pt; color: #444;">{{ $ceisa?->status_description ?: 'Dokumen pemberitahuan ekspor terintegrasi CEISA 4.0.' }}</span>
                </td>
            </tr>
        </table>

        <table class="inner-table" style="margin-top: 2px; font-size: 6.5pt; color: #444;">
            <tr>
                <td style="width: 70%;">Rangkap ke-1 / 2 / 3 : Eksportir / Kantor Pabean / BPS / BI</td>
                <td style="width: 30%; text-align: right;">BC 3.0 - CEISA 4.0 DJBC</td>
            </tr>
        </table>
    </div>

    <!-- ======================================================== -->
    <!-- LEMBAR LANJUTAN DATA BARANG EKSPOR (JIKA ITEM > 1)       -->
    <!-- ======================================================== -->
    @if($itemCount > 1)
        @foreach($itemChunks as $chunkIndex => $chunkItems)
            @php $currentPageNumber = 2 + $chunkIndex; @endphp
            <div class="page page-break">
                <table class="inner-table" style="margin-bottom: 2px;">
                    <tr>
                        <td style="width: 18%;"></td>
                        <td style="width: 64%; text-align: center;">
                            <div style="font-size: 7.5pt; font-weight: bold;">LEMBAR LANJUTAN DATA BARANG EKSPOR</div>
                            <div class="header-title" style="margin-bottom: 0;">PEMBERITAHUAN EKSPOR BARANG (PEB)</div>
                        </td>
                        <td style="width: 18%; text-align: right;">
                            <span class="doc-type-badge">BC 3.0</span>
                        </td>
                    </tr>
                </table>

                <table class="border-all" style="margin-bottom: 4px;">
                    <tr>
                        <td style="width: 18%;" class="font-bold">Kantor Pabean</td>
                        <td style="width: 2%;" class="text-center">:</td>
                        <td style="width: 38%;">{{ $kantorPabean }} ({{ $kodeKantor }})</td>
                        <td style="width: 17%;" class="border-l font-bold">Nomor Aju</td>
                        <td style="width: 25%; text-align: right;" class="mono">{{ $nomorAju }}</td>
                    </tr>
                    <tr class="border-t">
                        <td class="font-bold">No. Pendaftaran / NPE</td>
                        <td class="text-center">:</td>
                        <td>{{ $nomorDaftar }} ({{ $tglDaftar }})</td>
                        <td class="border-l font-bold">Halaman</td>
                        <td class="text-right">Halaman ke-{{ $currentPageNumber }} dari {{ $totalPages }}</td>
                    </tr>
                </table>

                <table class="table-items">
                    <thead>
                        <tr>
                            <th style="width: 4%; text-align: center;">No.</th>
                            <th style="width: 35%;">Pos Tarif HS &amp; Uraian Jenis Barang (Merek, Tipe, Ukuran, Spek)</th>
                            <th style="width: 12%;">Daerah &amp; Negara Asal</th>
                            <th style="width: 18%;">Jumlah, Satuan &amp; Kemasan</th>
                            <th style="width: 15%; text-align: right;">Berat Bersih (Kg)</th>
                            <th style="width: 16%; text-align: right;">Nilai FOB ({{ $valuta }}) &amp; BK</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($chunkItems->values() as $r)
                            <tr>
                                <td class="text-center font-bold">{{ $r['seri'] }}</td>
                                <td>
                                    <strong>Pos Tarif : {{ $r['kode_hs'] }}</strong> &nbsp; Kode Brg : {{ $r['kode_barang'] }}<br>
                                    <strong>Uraian :</strong> {{ $r['uraian'] }}<br>
                                    <span style="font-size: 6.3pt; color: #333;">
                                        Merk: {{ $r['merk'] }}, Tipe: {{ $r['tipe'] }}, Ukuran: {{ $r['ukuran'] }}, Spek: {{ $r['spesifikasi'] }}
                                    </span>
                                    @if(!empty($r['linked_docs']))
                                        <div style="font-size: 6.3pt; color: #1e3a8a; margin-top: 2px;">
                                            <strong>Lampiran Izin / Dok. Barang:</strong>
                                            @foreach($r['linked_docs'] as $idoc)
                                                [{{ $idoc['kode'] }}] {{ $idoc['nomor'] }}@if(!$loop->last), @endif
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    Daerah: {{ $r['daerah_asal'] }}<br>
                                    Negara: <strong>{{ $r['negara_asal'] }}</strong>
                                </td>
                                <td>
                                    {{ number_format($r['sat_qty'], 4) }} {{ $r['sat_label'] }}<br>
                                    <span style="font-size: 6.3pt;">Kemasan: {{ number_format($r['km_qty'], 0) }} {{ $r['km_unit'] }}</span>
                                </td>
                                <td class="text-right">
                                    <strong>Berat Bersih: {{ number_format($r['netto'], 4) }} Kg</strong>
                                    @if($r['bruto'] > 0 && abs($r['bruto'] - $r['netto']) > 0.0001)
                                        <br><span style="font-size: 6.2pt; color: #444;">Bruto: {{ number_format($r['bruto'], 4) }} Kg</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <strong>{{ number_format($r['fob'], 2) }}</strong><br>
                                    <span style="font-size: 6.3pt;">Tarif BK: {{ number_format($r['tarif_bk'], 2) }}%</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div style="margin-top: 16px; text-align: right; font-size: 7pt; padding-right: 20px;">
                    {{ $kotaTtd }}, {{ $tglTtd }}<br>
                    {{ $jabatanTtd }}<br><br><br>
                    <strong>{{ $namaTtd }}</strong>
                </div>
            </div>
        @endforeach
    @endif

    <!-- ======================================================== -->
    <!-- LEMBAR LANJUTAN PETI KEMAS (JIKA KONTAINER > 2)          -->
    <!-- ======================================================== -->
    @if($hasContainerSheet)
        @foreach($containerChunks as $contIdx => $contChunk)
            @php $contPageNumber = 1 + $totalItemSheets + 1 + $contIdx; @endphp
            <div class="page page-break">
                <table class="inner-table" style="margin-bottom: 2px;">
                    <tr>
                        <td style="width: 18%;"></td>
                        <td style="width: 64%; text-align: center;">
                            <div style="font-size: 7.5pt; font-weight: bold;">LEMBAR LANJUTAN PETI KEMAS</div>
                            <div class="header-title" style="margin-bottom: 0;">PEMBERITAHUAN EKSPOR BARANG (PEB)</div>
                        </td>
                        <td style="width: 18%; text-align: right;">
                            <span class="doc-type-badge">BC 3.0</span>
                        </td>
                    </tr>
                </table>

                <table class="border-all" style="margin-bottom: 4px;">
                    <tr>
                        <td style="width: 18%;" class="font-bold">Kantor Pabean</td>
                        <td style="width: 2%;" class="text-center">:</td>
                        <td style="width: 38%;">{{ $kantorPabean }} ({{ $kodeKantor }})</td>
                        <td style="width: 17%;" class="border-l font-bold">Nomor Aju</td>
                        <td style="width: 25%; text-align: right;" class="mono">{{ $nomorAju }}</td>
                    </tr>
                    <tr class="border-t">
                        <td class="font-bold">No. Pendaftaran / NPE</td>
                        <td class="text-center">:</td>
                        <td>{{ $nomorDaftar }} ({{ $tglDaftar }})</td>
                        <td class="border-l font-bold">Halaman</td>
                        <td class="text-right">Halaman ke-{{ $contPageNumber }} dari {{ $totalPages }}</td>
                    </tr>
                </table>

                <table class="table-items">
                    <thead>
                        <tr>
                            <th style="width: 8%; text-align: center;">No.</th>
                            <th style="width: 34%;">Nomor Peti Kemas</th>
                            <th style="width: 18%; text-align: center;">Ukuran</th>
                            <th style="width: 20%; text-align: center;">Jenis Muatan</th>
                            <th style="width: 20%; text-align: center;">Tipe Kontainer</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($contChunk as $cRow)
                            @php
                                $cNum = trim((string) ($cRow['nomorKontainer'] ?? ($cRow['nomor'] ?? '-')));
                                $cUk = trim((string) ($cRow['kodeUkuranKontainer'] ?? ($cRow['ukuran'] ?? '40')));
                                $cJn = strtoupper(trim((string) ($cRow['kodeJenisKontainer'] ?? ($cRow['jenis'] ?? '8'))));
                                $cTp = trim((string) ($cRow['kodeTipeKontainer'] ?? ($cRow['tipe'] ?? '1')));
                                $cJnText = match ($cJn) { '7', 'L', 'LCL' => '7 - LCL', '4', 'EMPTY' => '4 - EMPTY', default => '8 - FCL' };
                                $cTpText = match ($cTp) { '2', 'RF' => '2 - REEFER', '3', 'OT' => '3 - OPEN TOP', '4', 'FR' => '4 - FLAT RACK', '5', 'TK' => '5 - TANK', default => '1 - GENERAL / DRY' };
                            @endphp
                            <tr>
                                <td class="text-center">{{ $cRow['seriKontainer'] ?? (($contIdx * 30) + $loop->iteration) }}</td>
                                <td class="font-bold mono">{{ $cNum }}</td>
                                <td class="text-center">{{ $cUk }} Feet</td>
                                <td class="text-center">{{ $cJnText }}</td>
                                <td class="text-center">{{ $cTpText }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div style="margin-top: 20px; text-align: right; font-size: 7pt; padding-right: 20px;">
                    {{ $kotaTtd }}, {{ $tglTtd }}<br>
                    {{ $jabatanTtd }}<br><br><br>
                    <strong>{{ $namaTtd }}</strong>
                </div>
            </div>
        @endforeach
    @endif

    <!-- ======================================================== -->
    <!-- LEMBAR LANJUTAN DOKUMEN PELENGKAP (JIKA > 6 DOKUMEN)     -->
    <!-- ======================================================== -->
    @if($hasAttachmentSheet)
        @foreach($attachmentChunks as $attPageIdx => $attChunk)
            @php $attPageNumber = 1 + $totalItemSheets + $totalContainerPages + 1 + $attPageIdx; @endphp
            <div class="page page-break">
                <table class="inner-table" style="margin-bottom: 2px;">
                    <tr>
                        <td style="width: 18%;"></td>
                        <td style="width: 64%; text-align: center;">
                            <div style="font-size: 7.5pt; font-weight: bold;">LEMBAR LANJUTAN DOKUMEN PELENGKAP PABEAN EKSPOR</div>
                            <div class="header-title" style="margin-bottom: 0;">PEMBERITAHUAN EKSPOR BARANG (PEB)</div>
                        </td>
                        <td style="width: 18%; text-align: right;">
                            <span class="doc-type-badge">BC 3.0</span>
                        </td>
                    </tr>
                </table>

                <table class="border-all" style="margin-bottom: 4px;">
                    <tr>
                        <td style="width: 18%;" class="font-bold">Kantor Pabean</td>
                        <td style="width: 2%;" class="text-center">:</td>
                        <td style="width: 38%;">{{ $kantorPabean }} ({{ $kodeKantor }})</td>
                        <td style="width: 17%;" class="border-l font-bold">Nomor Aju</td>
                        <td style="width: 25%; text-align: right;" class="mono">{{ $nomorAju }}</td>
                    </tr>
                    <tr class="border-t">
                        <td class="font-bold">No. Pendaftaran / NPE</td>
                        <td class="text-center">:</td>
                        <td>{{ $nomorDaftar }} ({{ $tglDaftar }})</td>
                        <td class="border-l font-bold">Halaman</td>
                        <td class="text-right">Halaman ke-{{ $attPageNumber }} dari {{ $totalPages }}</td>
                    </tr>
                </table>

                <table class="table-items">
                    <thead>
                        <tr>
                            <th style="width: 6%; text-align: center;">No</th>
                            <th style="width: 12%; text-align: center;">Kode Dokumen</th>
                            <th style="width: 40%;">Nama / Jenis Dokumen</th>
                            <th style="width: 28%;">Nomor Dokumen</th>
                            <th style="width: 14%;">Tanggal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($attChunk as $att)
                            <tr>
                                <td class="text-center">{{ $att['no'] }}</td>
                                <td class="text-center font-bold">{{ $att['kode'] }}</td>
                                <td>{{ $att['nama'] }}</td>
                                <td class="font-bold">{{ $att['nomor'] }}</td>
                                <td>{{ $att['tanggal'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div style="margin-top: 20px; text-align: right; font-size: 7pt; padding-right: 20px;">
                    {{ $kotaTtd }}, {{ $tglTtd }}<br>
                    {{ $jabatanTtd }}<br><br><br>
                    <strong>{{ $namaTtd }}</strong>
                </div>
            </div>
        @endforeach
    @endif

@if(empty($isPdf))
</div>
@endif

</body>
</html>
