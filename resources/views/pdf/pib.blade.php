<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>BC 2.0 - Pemberitahuan Impor Barang (PIB) - {{ $shipment->ceisaDocument?->nomor_aju ?? $shipment->project_no }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 8mm 9mm 9mm 9mm;
        }
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 7.2pt;
            color: #000;
            line-height: 1.15;
            margin: 0;
            padding: 0;
            background-color: #fff;
        }
        .screen-shell {
            max-width: 960px;
            margin: 14px auto;
            padding: 0 12px 24px 12px;
        }
        .page {
            width: 100%;
            position: relative;
            background: #fff;
        }
        .page-break {
            page-break-before: always;
        }
        .border-all { border: 1px solid #000; }
        .border-t { border-top: 1px solid #000; }
        .border-b { border-bottom: 1px solid #000; }
        .border-l { border-left: 1px solid #000; }
        .border-r { border-right: 1px solid #000; }

        table {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
            padding: 0;
        }
        tr {
            page-break-inside: avoid;
        }
        td, th {
            padding: 2px 3.5px;
            vertical-align: top;
            font-size: 7.1pt;
        }
        .inner-table td, .inner-table th {
            border: none;
            padding: 0.5px 1px;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .font-bold { font-weight: bold; }
        .uppercase { text-transform: uppercase; }

        .header-title {
            text-align: center;
            font-size: 10pt;
            font-weight: bold;
            margin-bottom: 2px;
            letter-spacing: 0.4px;
        }
        .doc-type-badge {
            font-size: 10pt;
            font-weight: bold;
            text-align: right;
        }
        .section-band {
            background: #f3f4f6;
            font-weight: bold;
            font-size: 7pt;
            padding: 2px 4px;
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
        .table-items th {
            background-color: #f3f4f6;
            font-weight: bold;
            border: 1px solid #000;
            text-align: left;
            font-size: 6.7pt;
            padding: 2.5px 3.5px;
        }
        .table-items td {
            border: 1px solid #000;
            font-size: 6.9pt;
            padding: 2.5px 3.5px;
        }
        .table-levy th, .table-levy td {
            border: 1px solid #000;
            font-size: 6.9pt;
            padding: 2px 4px;
        }
        @media print {
            .no-print { display: none !important; }
            .screen-shell { max-width: none; margin: 0; padding: 0; }
            body { padding: 0; background: #fff; }
        }
    </style>
</head>
<body>

@php
    $items = $shipment->items;
    $itemsValues = $items->values();
    $itemsBySeri = $items->keyBy('nomor_urut');

    $client = $shipment->client;
    $ceisa = $shipment->ceisaDocument;
    $rawPayload = is_array($ceisa?->raw_payload) ? $ceisa->raw_payload : [];
    $payloadBarangList = collect($rawPayload['barang'] ?? [])->values();
    $payloadBarangBySeri = $payloadBarangList->keyBy('seriBarang');
    $entitasByKode = collect($rawPayload['entitas'] ?? [])->keyBy('kodeEntitas');
    $pengirimEntitas = $entitasByKode->get('9', []);
    $penjualEntitas = $entitasByKode->get('10', $pengirimEntitas);
    $importirEntitas = $entitasByKode->get('1', []);
    $pemilikEntitas = $entitasByKode->get('7', $importirEntitas);
    $ppjkEntitas = $entitasByKode->get('4', []);
    $angkutPayload = ($rawPayload['pengangkut'][0] ?? []);
    $payloadDocsRaw = collect($rawPayload['dokumen'] ?? []);
    $payloadDocs = $payloadDocsRaw->keyBy('kodeDokumen');
    $shipmentDocs = $shipment->relationLoaded('documents') ? $shipment->documents : $shipment->documents()->get();
    $invShipDoc = $shipmentDocs->firstWhere('jenis_dokumen', 'INVOICE');
    $plShipDoc = $shipmentDocs->firstWhere('jenis_dokumen', 'PACKING_LIST');
    $cooShipDoc = $shipmentDocs->firstWhere('jenis_dokumen', 'COO_FORME');

    $fasilitasLabelMap = [
        '1' => 'BYR',
        '2' => 'DTP',
        '4' => 'TND',
        '5' => 'TDK',
        '6' => 'BBS',
        '7' => 'LNS',
    ];

    $fallbackCooCode = $cooShipDoc
        ? app(\App\Services\Ceisa\CustomsDocumentClassifierService::class)->resolveCooCodeFromMetadata(null, (string) ($cooShipDoc->nomor_dokumen ?? ''), (string) ($cooShipDoc->catatan ?? ''), (string) ($cooShipDoc->nama_file ?? ''))
        : '861';

    $pdfDokumenForCol33 = $payloadDocsRaw->isNotEmpty()
        ? $payloadDocsRaw->values()->all()
        : array_values(array_filter([
            ['seriDokumen' => 1, 'kodeDokumen' => '705', 'nomorDokumen' => trim((string) ($shipment->nomor_bl_awb ?? '')), 'tanggalDokumen' => $shipment->bl_date?->format('Y-m-d') ?? ''],
            ['seriDokumen' => 2, 'kodeDokumen' => '380', 'nomorDokumen' => trim((string) ($shipment->nomor_invoice ?? '')), 'tanggalDokumen' => $shipment->invoice_date?->format('Y-m-d') ?? ''],
            ['seriDokumen' => 3, 'kodeDokumen' => '217', 'nomorDokumen' => trim((string) ($shipment->nomor_packing_list ?? '')), 'tanggalDokumen' => $shipment->invoice_date?->format('Y-m-d') ?? ''],
            $cooShipDoc ? ['seriDokumen' => 4, 'kodeDokumen' => $fallbackCooCode, 'nomorDokumen' => trim((string) ($cooShipDoc->nomor_dokumen ?? $cooShipDoc->nama_file ?? '')), 'tanggalDokumen' => $cooShipDoc->created_at?->format('Y-m-d') ?? ''] : null,
        ]));

    $buildRenderRow = static function (int $idx, ?array $pbRow, ?\App\Models\ShipmentItem $si, string $defaultNegara) use ($fasilitasLabelMap, $pdfDokumenForCol33): array {
        $seri = (int) ($pbRow['seriBarang'] ?? ($si?->nomor_urut ?? ($idx + 1)));
        $satUnit = strtoupper(trim((string) ($pbRow['kodeSatuanBarang'] ?? ($si?->satuan_barang ?? ($si?->jenis_kemasan ?: 'PCE')))));
        $satQty = (float) ($pbRow['jumlahSatuan'] ?? ($si?->jumlah_satuan ?? ($si?->jumlah_kemasan ?? 1)));
        $kmQty = (float) ($pbRow['jumlahKemasan'] ?? ($si?->jumlah_kemasan ?? $satQty));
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

        $tarifMap = [];
        foreach (($pbRow['barangTarif'] ?? []) as $tRow) {
            $kJenis = strtoupper(trim((string) ($tRow['kodeJenisPungutan'] ?? '')));
            if ($kJenis !== '') {
                $kFas = (string) ($tRow['kodeFasilitasTarif'] ?? '1');
                $tarifMap[$kJenis] = [
                    'tarif' => (float) ($tRow['tarif'] ?? 0),
                    'persen' => (float) ($tRow['tarifFasilitas'] ?? 100),
                    'fas' => $fasilitasLabelMap[$kFas] ?? 'BYR',
                ];
            }
        }

        $bmInfo = $tarifMap['BM'] ?? ['tarif' => (float) ($si?->tarif_bm_persen ?? 0), 'persen' => 100.0, 'fas' => 'BYR'];
        $ppnInfo = $tarifMap['PPN'] ?? ['tarif' => (float) ($si?->tarif_ppn_persen ?? 11), 'persen' => 100.0, 'fas' => 'BYR'];
        $pphInfo = $tarifMap['PPH'] ?? ['tarif' => (float) ($si?->tarif_pph_persen ?? 2.5), 'persen' => 100.0, 'fas' => 'BYR'];

        $lartasFlag = strtoupper((string) ($pbRow['pernyataanLartas'] ?? ''));
        $isLartas = $lartasFlag === 'Y' || (bool) ($si?->has_lartas ?? false);
        $originCode = strtoupper(trim((string) ($pbRow['kodeNegaraAsal'] ?? ($pbRow['negara_asal'] ?? $defaultNegara))));
        $col33Item = array_merge($pbRow ?? [], [
            'pernyataanLartas' => $isLartas ? 'Y' : ($pbRow['pernyataanLartas'] ?? 'T'),
            'kodeNegaraAsal' => $originCode,
            'hs_legal_basis' => $si?->hs_legal_basis ?? '',
        ]);
        $keterangan33 = \App\Services\Ceisa\DocumentBC20Service::resolveDefaultColumn33($col33Item, $pdfDokumenForCol33);
        $upperKet33 = strtoupper($keterangan33);
        $hasAcfta = str_contains($upperKet33, 'PREFERENSI')
            || str_contains($upperKet33, 'FASILITAS')
            || str_contains($upperKet33, 'ACFTA')
            || str_contains($upperKet33, 'ATIGA')
            || str_contains($upperKet33, 'AKFTA')
            || str_contains($upperKet33, 'IJEPA')
            || str_contains($upperKet33, 'AJCEP')
            || str_contains($upperKet33, 'AANZFTA')
            || str_contains($upperKet33, 'AIFTA')
            || str_contains($upperKet33, 'RCEP')
            || str_contains($upperKet33, 'KITE')
            || str_contains($upperKet33, 'FORM ');
        $kondisiRaw = strtoupper(trim((string) ($pbRow['kodeKondisiBarang'] ?? '1')));
        $kondisiLabel = match ($kondisiRaw) {
            '3', 'BUKAN BARU', 'BEKAS' => 'BUKAN BARU',
            default => 'BARU',
        };

        $kodeHsRaw = (string) ($pbRow['posTarif'] ?? ($si?->kode_hs ?? ''));
        $kodeHs = str_replace('.', '', trim($kodeHsRaw)) ?: '-';

        return [
            'seri' => $seri,
            'kode_hs' => $kodeHs,
            'kode_barang' => trim((string) ($pbRow['kodeBarang'] ?? '')) ?: '-',
            'uraian' => $uraianClean,
            'merk' => trim((string) ($pbRow['merk'] ?? '')) ?: 'TANPA MEREK',
            'tipe' => trim((string) ($pbRow['tipe'] ?? '')) ?: 'TANPA TIPE',
            'ukuran' => trim((string) ($pbRow['ukuran'] ?? '')) ?: '-',
            'spesifikasi' => trim((string) ($pbRow['spesifikasiLain'] ?? '')) ?: '-',
            'kondisi' => $kondisiLabel,
            'negara' => strtoupper(trim((string) ($pbRow['kodeNegaraAsal'] ?? ($si?->negara_asal ?? $defaultNegara)))) ?: '-',
            'sat_qty' => $satQty,
            'sat_unit' => $satUnit,
            'sat_label' => \App\Services\Ceisa\CustomsItemSanitizer::formatSatuanLabel($satUnit),
            'netto' => $itemNetto,
            'bruto' => $itemBruto,
            'km_qty' => $kmQty,
            'km_unit' => $kmUnit,
            'cif' => (float) ($pbRow['cif'] ?? ($pbRow['fob'] ?? ($si?->nilai_fob ?? 0))),
            'bm' => $bmInfo,
            'ppn' => $ppnInfo,
            'pph' => $pphInfo,
            'has_acfta' => $hasAcfta,
            'keterangan_33' => $keterangan33,
            'is_lartas' => $isLartas,
        ];
    };

    $defaultOrigin = (string) ($shipment->country_of_loading ?: ($ceisa?->negara_mitra_luar_negeri ?: ($pengirimEntitas['kodeNegara'] ?? '-')));
    if ($payloadBarangList->isNotEmpty()) {
        $renderItems = $payloadBarangList->sortBy(fn ($r, $i) => (int) ($r['seriBarang'] ?? ($i + 1)))->values()->map(function ($pbRow, $idx) use ($itemsBySeri, $itemsValues, $defaultOrigin, $buildRenderRow) {
            $seri = (int) ($pbRow['seriBarang'] ?? ($idx + 1));
            $si = $itemsBySeri->get($seri) ?? $itemsValues->get($idx);
            return $buildRenderRow($idx, $pbRow, $si, $defaultOrigin);
        });
    } else {
        $renderItems = $itemsValues->map(function ($si, $idx) use ($payloadBarangBySeri, $payloadBarangList, $defaultOrigin, $buildRenderRow) {
            $seri = (int) ($si->nomor_urut ?: ($idx + 1));
            $pbRow = $payloadBarangBySeri->get($seri) ?? ($payloadBarangList->get($idx) ?? null);
            return $buildRenderRow($idx, is_array($pbRow) ? $pbRow : null, $si, $defaultOrigin);
        });
    }

    $itemCount = $renderItems->count();
    $chunkSize = 9;
    $itemChunks = $renderItems->chunk($chunkSize);
    $totalItemSheets = $itemCount > 1 ? $itemChunks->count() : 0;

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

    $nomorAju = $ceisa?->nomor_aju ?: '-';
    $tglAju = $formatDateId($ceisa?->tanggal_aju ?? $ceisa?->created_at);
    $nomorDaftar = $ceisa?->nomor_daftar ?: '-';
    $tglDaftar = $formatDateId($ceisa?->tanggal_daftar);
    $kantorPabean = $ceisa?->nama_kantor_pendek ?? ($ceisa?->nama_kantor ?: '-');
    $kodeKantor = $ceisa?->kode_kantor ?: '-';

    $jenisPib = (string) ($rawPayload['kodeJenisProsedur'] ?? '1');
    $jenisImpor = (string) ($rawPayload['kodeJenisImpor'] ?? '1');
    $caraBayar = (string) ($rawPayload['kodeCaraBayar'] ?? ($rawPayload['kodePembayaran'] ?? '1'));

    $valuta = strtoupper(trim((string) ($shipment->kode_valuta ?: ($ceisa?->kode_valuta ?: 'USD'))));
    $valutaNames = [
        'USD' => 'US DOLLAR',
        'CNY' => 'YUAN RENMINBI',
        'RMB' => 'YUAN RENMINBI',
        'EUR' => 'EURO',
        'JPY' => 'JAPANESE YEN',
        'SGD' => 'SINGAPORE DOLLAR',
        'GBP' => 'BRITISH POUND',
        'AUD' => 'AUSTRALIAN DOLLAR',
        'MYR' => 'MALAYSIAN RINGGIT',
        'KRW' => 'SOUTH KOREAN WON',
        'THB' => 'THAI BAHT',
        'CHF' => 'SWISS FRANC',
        'IDR' => 'RUPIAH',
    ];
    $valutaLabel = $valutaNames[$valuta] ?? $valuta;

    $kursNdbm = (float) ($shipment->ndbm_kurs ?: ($ceisa?->ndbm_kurs ?? 0));
    $itemsSumFob = (float) $renderItems->sum('cif');
    $fobValuta = isset($rawPayload['fob']) && is_numeric($rawPayload['fob']) && (float) $rawPayload['fob'] > 0
        ? (float) $rawPayload['fob']
        : ($itemsSumFob > 0 ? $itemsSumFob : (float) ($shipment->total_nilai_valuta ?: ($ceisa?->total_nilai ?? 0)));
    $asuransiValuta = (float) ($rawPayload['asuransi'] ?? 0);
    $freightValuta = (float) ($rawPayload['freight'] ?? 0);
    $totalCifValuta = isset($rawPayload['cif']) && is_numeric($rawPayload['cif']) && (float) $rawPayload['cif'] > 0
        ? (float) $rawPayload['cif']
        : (float) ($shipment->total_nilai_valuta ?: ($ceisa?->total_nilai ?? ($fobValuta + $asuransiValuta + $freightValuta)));
    $totalCifIdr = (float) ($shipment->total_nilai_idr ?: ($ceisa?->total_nilai_idr ?? ($totalCifValuta * $kursNdbm)));

    $itemsSumNetto = (float) $renderItems->sum('netto');
    $itemsSumBruto = (float) $renderItems->sum('bruto');
    $payloadBruto = (float) ($rawPayload['bruto'] ?? ($rawPayload['header']['bruto'] ?? 0));
    $payloadNetto = (float) ($rawPayload['netto'] ?? ($rawPayload['header']['netto'] ?? 0));
    $headerBruto = $payloadBruto > 0 ? $payloadBruto
        : ((float) ($ceisa?->total_bruto ?? 0) > 0 ? (float) $ceisa->total_bruto
        : ((float) ($shipment->total_bruto ?? 0) > 0 ? (float) $shipment->total_bruto : $itemsSumBruto));
    $headerNetto = $payloadNetto > 0 ? $payloadNetto
        : ((float) ($ceisa?->total_netto ?? 0) > 0 ? (float) $ceisa->total_netto
        : ((float) ($shipment->total_netto ?? 0) > 0 ? (float) $shipment->total_netto : $itemsSumNetto));

    $supplierName = $shipment->supplier_name ?? ($ceisa?->nama_mitra_luar_negeri ?? ($pengirimEntitas['namaEntitas'] ?? '-'));
    $supplierAddress = $cleanAddress($shipment->supplier_address ?? ($pengirimEntitas['alamatEntitas'] ?? '-'));
    $supplierCountry = $shipment->country_of_loading ?? ($ceisa?->negara_mitra_luar_negeri ?? ($pengirimEntitas['kodeNegara'] ?? '-'));
    $sellerName = $penjualEntitas['namaEntitas'] ?? $supplierName;
    $sellerAddress = $cleanAddress($penjualEntitas['alamatEntitas'] ?? $supplierAddress);
    $sellerCountry = $penjualEntitas['kodeNegara'] ?? $supplierCountry;

    $importirNpwp = $client->npwp ?? ($importirEntitas['nomorIdentitas'] ?? '-');
    $importirName = $client->name ?? ($importirEntitas['namaEntitas'] ?? '-');
    $importirAddr = $cleanAddress($client->address ?? ($importirEntitas['alamatEntitas'] ?? '-'));
    $importirNib = $client->nib ?? ($importirEntitas['nibEntitas'] ?? '-');
    $pemilikNpwp = $pemilikEntitas['nomorIdentitas'] ?? $importirNpwp;
    $pemilikName = $pemilikEntitas['namaEntitas'] ?? $importirName;
    $pemilikAddr = $cleanAddress($pemilikEntitas['alamatEntitas'] ?? $importirAddr);

    $ppjkNpwp = $ppjkEntitas['nomorIdentitas'] ?? config('ceisa.company.npwp', '-');
    $ppjkName = $ppjkEntitas['namaEntitas'] ?? config('ceisa.company.name', '-');
    $ppjkAddr = $cleanAddress($ppjkEntitas['alamatEntitas'] ?? config('ceisa.company.address', '-'));

    $caraAngkutKode = (string) ($angkutPayload['kodeCaraAngkut'] ?? '1');
    $caraAngkutLabel = match ($caraAngkutKode) {
        '4' => 'UDARA',
        '3' => 'DARAT',
        default => 'LAUT',
    };
    $vesselName = $shipment->nama_kapal ?: ($angkutPayload['namaPengangkut'] ?? '-');
    $voyageNo = $shipment->voyage_no ?: ($angkutPayload['nomorPengangkut'] ?? '-');
    $vesselFlag = trim((string) (($angkutPayload['kodeBendera'] ?? '') ?: ($shipment->bendera_kapal ?? ''))) ?: '-';
    $polCode = $shipment->pelabuhan_muat ?: ($rawPayload['kodePelMuat'] ?? '-');
    $pelTransit = trim((string) ($rawPayload['kodePelTransit'] ?? '')) ?: '-';
    $podCode = $shipment->pelabuhan_bongkar ?: ($rawPayload['kodePelTujuan'] ?? '-');
    $tpsLocation = $shipment->tps_location ?: ($ceisa?->kode_tps ?? ($rawPayload['kodeTps'] ?? '-'));

    $invDocEntry = $payloadDocs->get('380');
    $blDocEntry = $payloadDocs->get('705') ?? $payloadDocs->get('740');
    $masterBlDocEntry = $payloadDocs->get('704') ?? $payloadDocs->get('741');
    $plDocEntry = $payloadDocs->get('217');
    $cooDocEntry = $payloadDocs->get('861') ?? $payloadDocs->get('860');

    $invNo = $shipment->invoice_number ?: ($invDocEntry['nomorDokumen'] ?? '-');
    $invDate = $formatDateId($invDocEntry['tanggalDokumen'] ?? $invShipDoc?->created_at);
    $blNo = $shipment->nomor_bl_awb ?: ($blDocEntry['nomorDokumen'] ?? '-');
    $blDate = $formatDateId($shipment->tgl_bl_awb ?? ($blDocEntry['tanggalDokumen'] ?? null));
    $masterBlNo = trim((string) ($masterBlDocEntry['nomorDokumen'] ?? '')) ?: '-';
    $masterBlDate = $formatDateId($masterBlDocEntry['tanggalDokumen'] ?? null);
    $plNo = $shipment->packing_list_number ?: ($plDocEntry['nomorDokumen'] ?? $invNo);
    $plDate = $formatDateId($plDocEntry['tanggalDokumen'] ?? $plShipDoc?->created_at, $invDate);
    $cooNo = $cooDocEntry['nomorDokumen'] ?? '-';
    $cooKode = $cooDocEntry ? (string) ($cooDocEntry['kodeDokumen'] ?? '861') : '-';
    $cooDate = $formatDateId($cooDocEntry['tanggalDokumen'] ?? $cooShipDoc?->created_at);

    $kontainerRows = collect($rawPayload['kontainer'] ?? []);
    if ($kontainerRows->isNotEmpty()) {
        $kontainerText = $kontainerRows->map(function ($k) {
            $no = trim((string) ($k['nomorKontainer'] ?? ($k['nomor'] ?? '')));
            if ($no === '') {
                return null;
            }
            $uk = trim((string) ($k['kodeUkuranKontainer'] ?? ($k['ukuran'] ?? '')));
            $tp = trim((string) ($k['kodeTipeKontainer'] ?? ($k['tipe'] ?? '')));
            $jn = trim((string) ($k['kodeJenisKontainer'] ?? ($k['jenis'] ?? '')));
            $tpLabel = match ($tp) {
                '8' => 'HC',
                '4' => 'RF',
                '3' => 'OT',
                '5' => 'TK',
                '1' => 'GP',
                default => $tp,
            };
            $jnLabel = match (strtoupper($jn)) {
                '8', 'F', 'FCL' => 'FCL',
                '7', 'L', 'LCL' => 'LCL',
                default => $jn,
            };
            $spec = trim(implode(' ', array_filter([$uk ? $uk . "'" : '', $tpLabel])));
            $tail = trim(implode(' / ', array_filter([$spec, $jnLabel])));
            return $tail !== '' ? "{$no} ({$tail})" : $no;
        })->filter()->implode(', ');
        if ($kontainerText === '') {
            $kontainerText = $shipment->nomor_kontainer ?: '-';
        }
    } else {
        $kontainerText = $shipment->nomor_kontainer ?: '-';
    }

    $kemasanPayload = $rawPayload['kemasan'][0] ?? [];
    $kemasanQty = (int) ($shipment->total_kemasan ?? ($kemasanPayload['jumlahKemasan'] ?? 0));
    $kemasanJenis = strtoupper(trim((string) ($shipment->jenis_kemasan ?: ($kemasanPayload['kodeJenisKemasan'] ?? '-'))));
    $kemasanMerk = trim((string) ($kemasanPayload['merkKemasan'] ?? ''));
    $kemasanDisplay = number_format($kemasanQty) . ' ' . $kemasanJenis . ($kemasanMerk !== '' ? ' (' . $kemasanMerk . ')' : '');

    $docNameMap = array_map('strtoupper', \App\Models\CeisaReference::dokumenNameMap());

    $attachmentRows = [];
    if ($payloadDocsRaw->isNotEmpty()) {
        foreach ($payloadDocsRaw->sortBy(fn ($d) => (int) ($d['seriDokumen'] ?? 999))->values() as $idx => $pd) {
            $kDok = trim((string) ($pd['kodeDokumen'] ?? '-'));
            $nDok = trim((string) ($pd['nomorDokumen'] ?? ''));
            $tDok = $formatDateId($pd['tanggalDokumen'] ?? null);
            $customName = trim((string) ($pd['namaDokumen'] ?? ''));
            $attachmentRows[] = [
                'no' => $idx + 1,
                'kode' => $kDok,
                'nama' => $customName !== '' ? strtoupper($customName) : ($docNameMap[$kDok] ?? 'DOKUMEN PELENGKAP PABEAN'),
                'nomor' => $nDok !== '' ? $nDok : '-',
                'tanggal' => $tDok,
                'status' => $nDok !== '' && $nDok !== '-' ? 'YA' : 'TIDAK',
            ];
        }
    } else {
        $attachmentRows = [
            ['no' => 1, 'kode' => '705', 'nama' => $docNameMap['705'] ?? 'HOUSE BILL OF LADING (B/L)', 'nomor' => $blNo, 'tanggal' => $blDate, 'status' => ($blNo && $blNo !== '-') ? 'YA' : 'TIDAK'],
            ['no' => 2, 'kode' => '380', 'nama' => $docNameMap['380'] ?? 'COMMERCIAL INVOICE', 'nomor' => $invNo, 'tanggal' => $invDate, 'status' => ($invNo && $invNo !== '-') ? 'YA' : 'TIDAK'],
            ['no' => 3, 'kode' => '217', 'nama' => $docNameMap['217'] ?? 'PACKING LIST', 'nomor' => $plNo, 'tanggal' => $plDate, 'status' => ($plNo && $plNo !== '-') ? 'YA' : 'TIDAK'],
            ['no' => 4, 'kode' => $fallbackCooCode, 'nama' => $docNameMap[$fallbackCooCode] ?? ($fallbackCooCode === '860' ? 'ELECTRONIC CERTIFICATE OF ORIGIN (E-COO / E-FORM E)' : 'CERTIFICATE OF ORIGIN (COO / SKA)'), 'nomor' => $cooNo, 'tanggal' => $cooDate, 'status' => ($cooNo && $cooNo !== '-') ? 'YA' : 'TIDAK'],
        ];
    }

    $existingAttachmentKeys = collect($attachmentRows)->map(fn ($r) => $r['kode'] . '|' . $r['nomor'])->all();
    foreach ($shipment->itemCustomsDocuments as $cDoc) {
        $cKey = trim((string) $cDoc->kode_dokumen) . '|' . trim((string) ($cDoc->nomor_dokumen ?: ''));
        if (!in_array($cKey, $existingAttachmentKeys, true)) {
            $attachmentRows[] = [
                'no' => count($attachmentRows) + 1,
                'kode' => $cDoc->kode_dokumen,
                'nama' => strtoupper((string) ($cDoc->nama_dokumen ?: ($docNameMap[$cDoc->kode_dokumen] ?? 'DOKUMEN LARTAS'))),
                'nomor' => $cDoc->nomor_dokumen ?: 'DALAM PROSES',
                'tanggal' => $cDoc->tanggal_dokumen ? $cDoc->tanggal_dokumen->format('d-m-Y') : '-',
                'status' => !empty($cDoc->nomor_dokumen) ? 'YA' : 'TIDAK',
            ];
        }
    }

    $hasAttachmentSheet = true;
    $attachmentChunks = array_chunk($attachmentRows, 24);
    if (empty($attachmentChunks)) {
        $attachmentChunks = [[]];
    }
    $totalAttachmentPages = count($attachmentChunks);

    $kontainerListArr = $kontainerRows->values()->all();
    $hasContainerSheet = count($kontainerListArr) > 2;
    $containerChunks = $hasContainerSheet ? array_chunk($kontainerListArr, 30) : [];
    $totalContainerPages = count($containerChunks);

    $totalPages = 1 + $totalItemSheets + $totalContainerPages + $totalAttachmentPages;

    $extraFacilityDoc = collect($attachmentRows)->first(
        fn ($r) => !in_array((string) $r['kode'], ['380', '217', '704', '705', '740', '741'], true)
    );
    $col19No = $cooNo !== '-' ? $cooNo : ($extraFacilityDoc['nomor'] ?? '-');
    $col19Date = $cooNo !== '-' ? $cooDate : ($extraFacilityDoc['tanggal'] ?? '-');
    $col19Kode = $cooNo !== '-' ? $cooKode : ($extraFacilityDoc['kode'] ?? '-');

    $signName = $rawPayload['namaTtd'] ?? ($rawPayload['pernyataan']['namaTtd'] ?? (auth()->user()?->name ?? config('ceisa.company.name', '-')));
    $signTitle = $rawPayload['jabatanTtd'] ?? ($rawPayload['pernyataan']['jabatanTtd'] ?? 'Importir/PPJK');
    $signCity = strtoupper(trim((string) ($rawPayload['kotaTtd'] ?? ($rawPayload['pernyataan']['kotaTtd'] ?? 'JAKARTA')))) ?: 'JAKARTA';

    $importirStatus = strtoupper(trim((string) ($importirEntitas['kodeStatus'] ?? 'LAINNYA'))) ?: 'LAINNYA';
    $apiCode = strtoupper(trim((string) ($importirEntitas['kodeJenisApi'] ?? '01')));
    $importirApiLabel = match ($apiCode) {
        '02' => 'API-P',
        '00', '0', 'NON', '' => 'NON-API',
        default => 'API-U',
    };

    $tutupPuKode = (string) ($rawPayload['kodeTutupPu'] ?? '11');
    $tutupPuLabel = match ($tutupPuKode) {
        '12' => 'BC 1.2',
        '14' => 'BC 1.4',
        default => 'BC 1.1',
    };
    $bc11Nomor = $ceisa?->nomor_bc11 ?: ($rawPayload['nomorBc11'] ?? '-');
    $bc11Tanggal = $formatDateId($ceisa?->tanggal_bc11 ?? ($rawPayload['tanggalBc11'] ?? null));
    $bc11Pos = $ceisa?->pos_bc11 ?: ($rawPayload['posBc11'] ?? '-');
    $bc11Subpos = $ceisa?->subpos_bc11 ?: ($rawPayload['subposBc11'] ?? '-');

    $kodeAsuransiLabel = strtoupper(trim((string) ($rawPayload['kodeAsuransi'] ?? 'LN'))) ?: 'LN';
    $kodeJenisNilaiDisplay = strtoupper(trim((string) ($rawPayload['kodeJenisNilai'] ?? 'NTR'))) ?: 'NTR';
    $vdTotalDisplay = (float) ($rawPayload['vd'] ?? 0);

    $tax = $shipment->estimated_taxes ?? [];
    $pungutanPayload = is_array($rawPayload['pungutan'] ?? null) ? $rawPayload['pungutan'] : [];
    $bucketNames = ['dibayar', 'ditanggung_pemerintah', 'ditunda', 'tidak_dipungut', 'dibebaskan', 'sudah_dilunasi'];
    $fasToBucket = [
        '1' => 'dibayar',
        '2' => 'ditanggung_pemerintah',
        '4' => 'ditunda',
        '5' => 'tidak_dipungut',
        '6' => 'dibebaskan',
        '7' => 'sudah_dilunasi',
    ];
    $computedMatrix = [
        'BM' => array_fill_keys($bucketNames, 0.0),
        'BM_KITE' => array_fill_keys($bucketNames, 0.0),
        'PPN' => array_fill_keys($bucketNames, 0.0),
        'PPH' => array_fill_keys($bucketNames, 0.0),
    ];
    $hasKiteHeader = collect($attachmentRows)->contains(fn ($r) => (string) ($r['kode'] ?? '') === '913');
    foreach ($payloadBarangList as $pbRow) {
        $ketStr = strtoupper((string) ($pbRow['keteranganFasilitas'] ?? ''));
        $itemCifRp = (float) ($pbRow['cifRupiah'] ?? (round((float) ($pbRow['cif'] ?? 0) * ($kursNdbm ?: 1))));
        $bmAmtItem = 0.0;
        foreach (($pbRow['barangTarif'] ?? []) as $tRow) {
            $kJ = strtoupper(trim((string) ($tRow['kodeJenisPungutan'] ?? '')));
            if (!isset($computedMatrix[$kJ])) {
                continue;
            }
            $kF = (string) ($tRow['kodeFasilitasTarif'] ?? '1');
            $bkt = $fasToBucket[$kF] ?? 'dibayar';
            $rate = (float) ($tRow['tarif'] ?? 0);
            $valFromRow = ($kF === '1') ? (float) ($tRow['nilaiBayar'] ?? 0) : (float) ($tRow['nilaiFasilitas'] ?? 0);
            if ($valFromRow <= 0 && $rate > 0 && $itemCifRp > 0) {
                $base = ($kJ === 'BM') ? $itemCifRp : ($itemCifRp + $bmAmtItem);
                $valFromRow = round(($rate / 100) * $base);
            }
            if ($kJ === 'BM') {
                $bmAmtItem = $valFromRow;
                if ($kF !== '1' && ($hasKiteHeader || str_contains($ketStr, 'KITE'))) {
                    $computedMatrix['BM_KITE'][$bkt] += $valFromRow;
                    continue;
                }
            }
            $computedMatrix[$kJ][$bkt] += $valFromRow;
        }
    }

    $resolveMatrixRow = static function (string $key) use ($pungutanPayload, $computedMatrix, $bucketNames, $tax): array {
        $row = [];
        $hasPayloadRow = is_array($pungutanPayload[$key] ?? null);
        foreach ($bucketNames as $bkt) {
            if ($hasPayloadRow && isset($pungutanPayload[$key][$bkt])) {
                $row[$bkt] = (float) $pungutanPayload[$key][$bkt];
            } else {
                $row[$bkt] = (float) ($computedMatrix[$key][$bkt] ?? 0.0);
            }
        }
        $sumRow = array_sum($row);
        if ($sumRow <= 0 && !$hasPayloadRow) {
            if ($key === 'BM') {
                $row['dibayar'] = (float) ($tax['bea_masuk'] ?? 0);
            } elseif ($key === 'PPN') {
                $row['dibayar'] = (float) ($tax['ppn'] ?? 0);
            } elseif ($key === 'PPH') {
                $row['dibayar'] = (float) ($tax['pph'] ?? 0);
            }
        }
        return $row;
    };

    $bmKiteRow = $resolveMatrixRow('BM_KITE');
    $bmTotalRow = $resolveMatrixRow('BM');
    $bmRegulerRow = [];
    foreach ($bucketNames as $bkt) {
        // Jika payload lama memasukkan KITE di BM total, pisahkan agar Baris 37 + 38 = Total BM
        $bmRegulerRow[$bkt] = max(0.0, $bmTotalRow[$bkt] - ($pungutanPayload ? $bmKiteRow[$bkt] : 0.0));
    }
    $ppnRow = $resolveMatrixRow('PPN');
    $pphRow = $resolveMatrixRow('PPH');
    $totalRow = [];
    foreach ($bucketNames as $bkt) {
        $totalRow[$bkt] = $bmRegulerRow[$bkt] + $bmKiteRow[$bkt] + $ppnRow[$bkt] + $pphRow[$bkt];
    }
@endphp

@if(empty($isPdf))
<div class="screen-shell">
    <!-- Print Control Bar (Screen Preview Only - Tidak Pernah Dirender ke File PDF) -->
    <div class="no-print" style="background: #0f172a; color: #ffffff; padding: 10px 16px; margin-bottom: 12px; border-radius: 8px; border: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: center; gap: 12px; font-family: system-ui, -apple-system, sans-serif;">
        <div>
            <strong style="font-size: 11pt; color: #ffffff;">Pratinjau Dokumen BC 2.0 (Pemberitahuan Impor Barang)</strong>
            <span style="font-size: 8.5pt; color: #cbd5e1; margin-left: 10px;">
                Format Standar DJBC 1:1 | No. Aju: <strong>{{ $nomorAju }}</strong> | Total: <strong>{{ $itemCount }} Jenis Barang</strong>
            </span>
        </div>
        <div style="display: flex; gap: 8px; flex-shrink: 0;">
            <button type="button" onclick="window.print()" style="background: #0284c7; color: #ffffff; border: none; padding: 6px 14px; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 8.5pt;">
                Cetak / Simpan PDF
            </button>
            <a href="?download=1" style="background: #059669; color: #ffffff; text-decoration: none; padding: 6px 14px; border-radius: 6px; font-weight: bold; font-size: 8.5pt; display: inline-block;">
                Download PDF Langsung
            </a>
        </div>
    </div>
@endif

    <!-- ======================================================== -->
    <!-- HALAMAN 1: LEMBAR UTAMA BC 2.0 (PIB)                      -->
    <!-- ======================================================== -->
    <div class="page">
        <table class="inner-table" style="margin-bottom: 2px;">
            <tr>
                <td style="width: 20%;"></td>
                <td style="width: 60%; text-align: center;">
                    <div class="header-title">PEMBERITAHUAN IMPOR BARANG (PIB)</div>
                </td>
                <td style="width: 20%; text-align: right;">
                    <span class="doc-type-badge">BC 2.0</span>
                </td>
            </tr>
        </table>

        <!-- Header Information Box -->
        <table class="border-all" style="margin-bottom: 3px;">
            <tr>
                <td style="width: 15%; white-space: nowrap;" class="font-bold">Kantor Pabean</td>
                <td style="width: 2%; text-align: center;">:</td>
                <td style="width: 41%;">{{ $kantorPabean }}</td>
                <td style="width: 17%; text-align: center;" class="border-l border-r font-bold">{{ $kodeKantor }}</td>
                <td style="width: 25%; text-align: right; white-space: nowrap;">Halaman ke-1 dari {{ $totalPages }}</td>
            </tr>
            <tr class="border-t">
                <td class="font-bold" style="white-space: nowrap;">Nomor Pengajuan</td>
                <td style="text-align: center;">:</td>
                <td class="font-bold" style="font-family: monospace; font-size: 7.5pt;">{{ $nomorAju }}</td>
                <td class="border-l font-bold" style="white-space: nowrap;">Tanggal Pengajuan</td>
                <td style="text-align: right; white-space: nowrap;">: {{ $tglAju }}</td>
            </tr>
        </table>

        <!-- Checklist Baris A, B, C (Tanpa Spasi Paksa &nbsp;) -->
        <table class="border-all" style="margin-bottom: 3px;">
            <tr>
                <td style="width: 26%;" class="border-r">
                    <table class="inner-table">
                        <tr>
                            <td style="width: 42%; white-space: nowrap;"><strong>A. JENIS PIB</strong></td>
                            <td style="width: 10%;"><span class="check-box">{{ $jenisPib }}</span></td>
                            <td style="font-size: 6.8pt;">1. Biasa;&nbsp; 2. Berkala.</td>
                        </tr>
                    </table>
                </td>
                <td style="width: 40%;" class="border-r">
                    <table class="inner-table">
                        <tr>
                            <td style="width: 34%; white-space: nowrap;"><strong>B. JENIS IMPOR</strong></td>
                            <td style="width: 8%;"><span class="check-box">{{ $jenisImpor }}</span></td>
                            <td style="font-size: 6.8pt;">1. Untuk Dipakai; 2. Sementara; 5. Pelayanan Segera;<br>6. Vooruitslag; 9. Gabungan.</td>
                        </tr>
                    </table>
                </td>
                <td style="width: 34%;">
                    <table class="inner-table">
                        <tr>
                            <td style="width: 44%; white-space: nowrap;"><strong>C. CARA BAYAR</strong></td>
                            <td style="width: 8%;"><span class="check-box">{{ $caraBayar }}</span></td>
                            <td style="font-size: 6.8pt;">1. Biasa/Tunai; 2. Berkala;<br>3. Dengan Jaminan; 9. Lainnya.</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- Bagian D. DATA -->
        <div style="font-weight: bold; font-size: 7.2pt; margin-bottom: 1.5px;">D. DATA</div>
        <table class="border-all" style="margin-bottom: 3px;">
            <tr>
                <!-- KOLOM KIRI: Entitas Bisnis -->
                <td style="width: 50%; padding: 0; vertical-align: top;" class="border-r">
                    <table style="width: 100%;">
                        <tr>
                            <td class="section-band" style="width: 85%;">PENGIRIM</td>
                            <td class="section-band border-l text-center" style="width: 15%;">{{ $supplierCountry }}</td>
                        </tr>
                        <tr>
                            <td colspan="2" style="padding: 2.5px 4px 3.5px 4px;">
                                <strong>1. Nama, Alamat :</strong> {{ $supplierName }}<br>
                                <span style="font-size: 6.6pt; color: #333;">{{ $supplierAddress }}</span>
                            </td>
                        </tr>
                        <tr class="border-t">
                            <td class="section-band">PENJUAL</td>
                            <td class="section-band border-l text-center">{{ $sellerCountry }}</td>
                        </tr>
                        <tr>
                            <td colspan="2" style="padding: 2.5px 4px 3.5px 4px;">
                                <strong>1a. Nama, Alamat :</strong> {{ $sellerName }}<br>
                                <span style="font-size: 6.6pt; color: #333;">{{ $sellerAddress }}</span>
                            </td>
                        </tr>
                        <tr class="border-t">
                            <td class="section-band" colspan="2">IMPORTIR</td>
                        </tr>
                        <tr>
                            <td colspan="2" style="padding: 2.5px 4px;">
                                <strong>2. Identitas :</strong> {{ $importirNpwp }}<br>
                                <strong>3. Nama, Alamat :</strong> {{ $importirName }}<br>
                                <span style="font-size: 6.6pt; color: #333;">{{ $importirAddr }}</span>
                                <table class="inner-table" style="margin-top: 2px;">
                                    <tr>
                                        <td style="width: 48%;"><strong>4. Status :</strong> {{ $importirStatus }}</td>
                                        <td style="width: 52%;"><strong>5. {{ $importirApiLabel }} / NIB :</strong> {{ $importirNib }}</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr class="border-t">
                            <td class="section-band" colspan="2">PEMILIK BARANG</td>
                        </tr>
                        <tr>
                            <td colspan="2" style="padding: 2.5px 4px;">
                                <strong>2a. Identitas :</strong> {{ $pemilikNpwp }}<br>
                                <strong>3a. Nama, Alamat :</strong> {{ $pemilikName }}<br>
                                <span style="font-size: 6.6pt; color: #333;">{{ $pemilikAddr }}</span>
                            </td>
                        </tr>
                        <tr class="border-t">
                            <td class="section-band" colspan="2">PPJK</td>
                        </tr>
                        <tr>
                            <td colspan="2" style="padding: 2.5px 4px;">
                                <strong>6. NPWP :</strong> {{ $ppjkNpwp }}<br>
                                <strong>7. Nama, Alamat :</strong> {{ $ppjkName }}<br>
                                <span style="font-size: 6.6pt; color: #333;">{{ $ppjkAddr }}</span><br>
                                <strong>8. NP-PPJK :</strong> -
                            </td>
                        </tr>
                    </table>
                </td>

                <!-- KOLOM KANAN: Pengangkutan, Pelabuhan, Dokumen, Valuta & Nilai Transaksi -->
                <td style="width: 50%; padding: 0; vertical-align: top;">
                    <table style="width: 100%;">
                        <tr>
                            <td style="width: 64%;"><strong>G. Nomor dan Tanggal Pendaftaran</strong></td>
                            <td style="width: 36%; text-align: right;" class="font-bold">{{ $nomorDaftar }} &nbsp; {{ $tglDaftar }}</td>
                        </tr>
                        <tr class="border-t">
                            <td colspan="2">
                                <table class="inner-table">
                                    <tr>
                                        <td style="width: 85%;"><strong>9. Cara Pengangkutan :</strong> {{ $caraAngkutLabel }}</td>
                                        <td style="width: 15%; text-align: right;" class="font-bold">{{ $caraAngkutKode }}</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr class="border-t">
                            <td colspan="2">
                                <strong>10. Nama Sarana Pengangkutan &amp; No. Voy/Flight dan Bendera :</strong>
                                <table class="inner-table" style="margin-top: 1px;">
                                    <tr>
                                        <td style="width: 56%;" class="font-bold">{{ $vesselName }}</td>
                                        <td style="width: 28%; text-align: center;">{{ $voyageNo }}</td>
                                        <td style="width: 16%; text-align: right;" class="font-bold">{{ $vesselFlag }}</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr class="border-t">
                            <td colspan="2">
                                <strong>11. Perkiraan Tanggal Tiba :</strong> {{ $formatDateId($shipment->eta_date ?? ($ceisa?->tanggal_tiba ?? ($rawPayload['tanggalTiba'] ?? null))) }}
                            </td>
                        </tr>
                        <tr class="border-t">
                            <td colspan="2">
                                <table class="inner-table">
                                    <tr>
                                        <td style="width: 75%;"><strong>12. Pelabuhan Muat :</strong> {{ $polCode }}</td>
                                        <td style="width: 25%; text-align: right;" class="font-bold">{{ $polCode }}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>13. Pelabuhan Transit :</strong> {{ $pelTransit }}</td>
                                        <td style="text-align: right;">{{ $pelTransit }}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>14. Pelabuhan Tujuan :</strong> {{ $podCode }}</td>
                                        <td style="text-align: right;" class="font-bold">{{ $podCode }}</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr class="border-t">
                            <td colspan="2">
                                <table class="inner-table">
                                    <tr>
                                        <td style="width: 65%;"><strong>15. Invoice :</strong> No. {{ $invNo }}</td>
                                        <td style="width: 35%; text-align: right;">Tgl. {{ $invDate }}</td>
                                    </tr>
                                    <tr>
                                        <td colspan="2"><strong>16. Transaksi :</strong> {{ $rawPayload['kodeJenisNilai'] ?? '-' }}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>17. House-BL/AWB :</strong> No. {{ $blNo }}</td>
                                        <td style="text-align: right;">Tgl. {{ $blDate }}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>Master-BL/AWB :</strong> No. {{ $masterBlNo }}</td>
                                        <td style="text-align: right;">{{ $masterBlDate !== '-' ? 'Tgl. ' . $masterBlDate : '' }}</td>
                                    </tr>
                                    <tr>
                                        <td colspan="2">
                                            <strong>18. {{ $tutupPuLabel }} :</strong> No. {{ $bc11Nomor }}
                                            &nbsp;|&nbsp; Tgl. {{ $bc11Tanggal }}
                                            &nbsp;|&nbsp; Pos {{ $bc11Pos }} / {{ $bc11Subpos }}
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr class="border-t">
                            <td colspan="2">
                                <table class="inner-table">
                                    <tr>
                                        <td style="width: 86%;">
                                            <strong>19. Pemenuhan Persyaratan/Fasilitas Impor :</strong><br>
                                            No. {{ $col19No }} &nbsp;&nbsp; Tgl. {{ $col19Date }}
                                            @if(count($attachmentRows) > 1)
                                                <br><span style="font-size: 6.3pt; color: #333;">Total {{ count($attachmentRows) }} dokumen pelengkap &mdash; Lihat Lembar Lanjutan</span>
                                            @endif
                                        </td>
                                        <td style="width: 14%; text-align: right; vertical-align: middle;" class="font-bold">{{ $col19Kode }}</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr class="border-t">
                            <td colspan="2">
                                <table class="inner-table">
                                    <tr>
                                        <td style="width: 75%;"><strong>20. Tempat Penimbunan :</strong> {{ $tpsLocation }}</td>
                                        <td style="width: 25%; text-align: right;" class="font-bold">{{ $tpsLocation }}</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr class="border-t">
                            <td colspan="2">
                                <table class="inner-table">
                                    <tr>
                                        <td style="width: 58%;"><strong>21. Valuta :</strong> {{ $valuta }} ({{ $valutaLabel }})</td>
                                        <td style="width: 42%; text-align: right;"><strong>22. NDPBM :</strong> {{ number_format($kursNdbm, 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>23. Nilai FOB :</strong> {{ number_format($fobValuta, 2) }}</td>
                                        <td rowspan="2" style="text-align: right; vertical-align: top;">
                                            <strong>26. Nilai Pabean :</strong><br>
                                            <span class="font-bold">{{ number_format($totalCifValuta, 2) }}</span><br>
                                            <span style="font-size: 6.9pt; color: #1e3a8a; font-weight: bold;">RP {{ number_format($totalCifIdr, 2) }}</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <strong>24. Asuransi ({{ $kodeAsuransiLabel }}) :</strong> {{ number_format($asuransiValuta, 2) }}<br>
                                            <strong>25. Freight :</strong> {{ number_format($freightValuta, 2) }}
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            <!-- Baris Peti Kemas, Kemasan, dan Berat (27 - 30) -->
            <tr class="border-t">
                <td colspan="2" style="padding: 0;">
                    <table style="width: 100%;">
                        <tr>
                            <td style="width: 34%;" class="border-r">
                                <strong>27. Nomor, Ukuran, dan Tipe Peti Kemas</strong><br>
                                @if($hasContainerSheet)
                                    <span class="font-bold" style="font-size: 7.2pt;">{{ count($kontainerListArr) }} Peti Kemas &mdash; Lihat Lembar Lanjutan Peti Kemas</span>
                                @else
                                    <span class="font-bold" style="font-size: 7.3pt;">{{ $kontainerText }}</span>
                                @endif
                            </td>
                            <td style="width: 32%;" class="border-r">
                                <strong>28. Jumlah, Jenis, dan Merek Kemas :</strong><br>
                                <span class="font-bold">{{ $kemasanDisplay }}</span>
                            </td>
                            <td style="width: 17%;" class="border-r">
                                <strong>29. Berat Kotor (Kg)</strong><br>
                                <span class="font-bold">{{ number_format($headerBruto, 4) }} Kg</span>
                            </td>
                            <td style="width: 17%;">
                                <strong>30. Berat Bersih (Kg)</strong><br>
                                <span class="font-bold">{{ number_format($headerNetto, 4) }} Kg</span>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            <!-- Kolom 31 s.d. 36 -->
            <tr class="border-t">
                <td colspan="2" style="padding: 0;">
                    <table class="table-items" style="width: 100%; border: none;">
                        <thead>
                            <tr>
                                <th style="width: 4%; text-align: center;">31.<br>No.</th>
                                <th style="width: 33%;">32. - Pos Tarif HS<br>
                                    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Uraian Jenis Barang, Merek, Tipe, Spesifikasi Wajib<br>
                                    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Negara Asal Barang
                                </th>
                                <th style="width: 18%;">33. Keterangan<br>
                                    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Fasilitas &amp; No. Urut<br>
                                    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Persyaratan &amp; No. Urut
                                </th>
                                <th style="width: 13%;">34. Tarif dan<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;Fasilitas</th>
                                <th style="width: 16%;">35. - Jumlah &amp; Satuan Barang<br>
                                    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Berat Bersih (Kg)<br>
                                    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Jumlah &amp; Jenis Kemasan
                                </th>
                                <th style="width: 16%;">36. - Nilai Pabean<br>
                                    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Jenis<br>
                                    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Nilai yg Ditambahkan
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @if($itemCount > 1)
                                <tr>
                                    <td colspan="6" style="text-align: center; padding: 14px 10px; font-weight: bold; font-size: 7.5pt; background: #fff;">
                                        ---------------------------------------- {{ $itemCount }} Jenis barang. Lihat lembar lanjutan ----------------------------------------
                                    </td>
                                </tr>
                            @elseif($itemCount === 1)
                                @php
                                    $r = $renderItems->first();
                                @endphp
                                <tr>
                                    <td style="text-align: center; font-weight: bold;">{{ $r['seri'] }}</td>
                                    <td>
                                        <strong>Pos Tarif : {{ $r['kode_hs'] }}</strong> &nbsp; Kode Brg : {{ $r['kode_barang'] }}<br>
                                        <strong>Uraian :</strong> {{ $r['uraian'] }}<br>
                                        <span style="font-size: 6.4pt; color: #333;">
                                            Merk: {{ $r['merk'] }}, Tipe: {{ $r['tipe'] }}, Ukuran: {{ $r['ukuran'] }}, Spesifikasi lain: {{ $r['spesifikasi'] }},<br>
                                            Kondisi Brg : {{ $r['kondisi'] }} &nbsp;|&nbsp; Negara : {{ $r['negara'] }}
                                        </span>
                                    </td>
                                    <td style="font-size: 6.4pt;">{!! nl2br(e($r['keterangan_33'] ?: '-')) !!}</td>
                                    <td>
                                        BM {{ number_format($r['bm']['tarif'], 2) }}% {{ number_format($r['bm']['persen'], 0) }}% {{ $r['bm']['fas'] }}<br>
                                        PPH {{ number_format($r['pph']['tarif'], 2) }}% {{ number_format($r['pph']['persen'], 0) }}% {{ $r['pph']['fas'] }}<br>
                                        PPN {{ number_format($r['ppn']['tarif'], 2) }}% {{ number_format($r['ppn']['persen'], 0) }}% {{ $r['ppn']['fas'] }}
                                    </td>
                                    <td>
                                        {{ number_format($r['sat_qty'], 4) }} {{ $r['sat_label'] }}<br>
                                        <strong>Berat Bersih: {{ number_format($r['netto'], 4) }} Kg</strong><br>
                                        @if($r['bruto'] > 0 && abs($r['bruto'] - $r['netto']) > 0.0001)
                                            <span style="font-size: 6.2pt; color: #444;">Bruto: {{ number_format($r['bruto'], 4) }} Kg</span><br>
                                        @endif
                                        <span style="font-size: 6.4pt;">Kemasan: {{ number_format($r['km_qty'], 2) }} {{ $r['km_unit'] }}</span>
                                    </td>
                                    <td>
                                        - {{ number_format($r['cif'], 2) }}<br>
                                        - {{ $kodeJenisNilaiDisplay }}<br>
                                        - {{ $vdTotalDisplay > 0 ? number_format($vdTotalDisplay, 2) : '0' }}
                                    </td>
                                </tr>
                            @else
                                <tr>
                                    <td colspan="6" style="text-align: center; padding: 12px; color: #666;">
                                        Data barang belum tersedia di sistem.
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </td>
            </tr>

            <!-- Tabel Jenis Pungutan Impor (Baris 37 s.d. 44) -->
            <tr class="border-t">
                <td colspan="2" style="padding: 0;">
                    <table class="table-levy" style="width: 100%; border: none;">
                        <thead>
                            <tr style="background: #f3f4f6; font-size: 6.7pt;">
                                <th style="width: 16%;">Jenis Pungutan</th>
                                <th style="width: 14%; text-align: right;">Dibayar</th>
                                <th style="width: 14%; text-align: right;">Ditanggung</th>
                                <th style="width: 14%; text-align: right;">Ditunda</th>
                                <th style="width: 14%; text-align: right;">Tidak Dipungut</th>
                                <th style="width: 14%; text-align: right;">Dibebaskan</th>
                                <th style="width: 14%; text-align: right;">Telah Dilunasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>37. BM</td>
                                <td class="text-right">{{ number_format($bmRegulerRow['dibayar'], 2) }}</td>
                                <td class="text-right">{{ number_format($bmRegulerRow['ditanggung_pemerintah'], 2) }}</td>
                                <td class="text-right">{{ number_format($bmRegulerRow['ditunda'], 2) }}</td>
                                <td class="text-right">{{ number_format($bmRegulerRow['tidak_dipungut'], 2) }}</td>
                                <td class="text-right">{{ number_format($bmRegulerRow['dibebaskan'], 2) }}</td>
                                <td class="text-right">{{ number_format($bmRegulerRow['sudah_dilunasi'], 2) }}</td>
                            </tr>
                            <tr>
                                <td>38. BM KITE</td>
                                <td class="text-right">{{ number_format($bmKiteRow['dibayar'], 2) }}</td>
                                <td class="text-right">{{ number_format($bmKiteRow['ditanggung_pemerintah'], 2) }}</td>
                                <td class="text-right">{{ number_format($bmKiteRow['ditunda'], 2) }}</td>
                                <td class="text-right">{{ number_format($bmKiteRow['tidak_dipungut'], 2) }}</td>
                                <td class="text-right">{{ number_format($bmKiteRow['dibebaskan'], 2) }}</td>
                                <td class="text-right">{{ number_format($bmKiteRow['sudah_dilunasi'], 2) }}</td>
                            </tr>
                            <tr>
                                <td>39. BMT</td>
                                <td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td>
                            </tr>
                            <tr>
                                <td>40. Cukai</td>
                                <td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td>
                            </tr>
                            <tr>
                                <td>41. PPN</td>
                                <td class="text-right">{{ number_format($ppnRow['dibayar'], 2) }}</td>
                                <td class="text-right">{{ number_format($ppnRow['ditanggung_pemerintah'], 2) }}</td>
                                <td class="text-right">{{ number_format($ppnRow['ditunda'], 2) }}</td>
                                <td class="text-right">{{ number_format($ppnRow['tidak_dipungut'], 2) }}</td>
                                <td class="text-right">{{ number_format($ppnRow['dibebaskan'], 2) }}</td>
                                <td class="text-right">{{ number_format($ppnRow['sudah_dilunasi'], 2) }}</td>
                            </tr>
                            <tr>
                                <td>42. PPnBM</td>
                                <td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td>
                            </tr>
                            <tr>
                                <td>43. PPh</td>
                                <td class="text-right">{{ number_format($pphRow['dibayar'], 2) }}</td>
                                <td class="text-right">{{ number_format($pphRow['ditanggung_pemerintah'], 2) }}</td>
                                <td class="text-right">{{ number_format($pphRow['ditunda'], 2) }}</td>
                                <td class="text-right">{{ number_format($pphRow['tidak_dipungut'], 2) }}</td>
                                <td class="text-right">{{ number_format($pphRow['dibebaskan'], 2) }}</td>
                                <td class="text-right">{{ number_format($pphRow['sudah_dilunasi'], 2) }}</td>
                            </tr>
                            <tr class="font-bold" style="background: #f3f4f6;">
                                <td>44. TOTAL</td>
                                <td class="text-right">{{ number_format($totalRow['dibayar'], 2) }}</td>
                                <td class="text-right">{{ number_format($totalRow['ditanggung_pemerintah'], 2) }}</td>
                                <td class="text-right">{{ number_format($totalRow['ditunda'], 2) }}</td>
                                <td class="text-right">{{ number_format($totalRow['tidak_dipungut'], 2) }}</td>
                                <td class="text-right">{{ number_format($totalRow['dibebaskan'], 2) }}</td>
                                <td class="text-right">{{ number_format($totalRow['sudah_dilunasi'], 2) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>

            <!-- Bagian Bawah: F. Pernyataan Importir/PPJK & E. Pembayaran/Jaminan -->
            <tr class="border-t">
                <td style="width: 58%; padding: 4px 5px; vertical-align: top;" class="border-r">
                    <strong>F. Dengan ini saya menyatakan :</strong><br>
                    <div style="font-size: 6.5pt; line-height: 1.15; margin-top: 2px;">
                        a. Bertanggung jawab atas kebenaran hal - hal yang diberitahukan dalam dokumen ini dan keabsahan dokumen pelengkap pabean yang menjadi dasar buatan dokumen ini ; dan<br>
                        b. Sanggup menyiapkan dan menyerahkan barang impor untuk diperiksa, serta menyaksikan pemeriksaan fisik. Dalam hal saya tidak memenuhi ketentuan ini dalam jangka waktu yang ditetapkan maka saya menguasakannya kepada pengusaha Tempat Penimbunan Sementara tempat pemeriksaan atas risiko dan biaya saya.
                    </div>
                    <div style="margin-top: 8px; text-align: center; font-size: 7.2pt;">
                        {{ $signCity }}, {{ $tglAju }}<br>
                        Importir/PPJK<br><br><br>
                        <strong>{{ $signName }}</strong><br>
                        <span style="font-size: 6.7pt;">{{ $signTitle }}</span>
                    </div>
                </td>
                <td style="width: 42%; padding: 4px 5px; vertical-align: top;">
                    <strong>E. UNTUK PEMBAYARAN DAN JAMINAN :</strong>
                    <table class="inner-table" style="margin-top: 3px; font-size: 6.9pt;">
                        <tr>
                            <td style="width: 30%;">a. Pembayaran</td>
                            <td style="width: 70%;">: <span class="check-box">{{ $caraBayar }}</span> 1. Bank &nbsp; 2. Pos &nbsp; 3. Kantor Pabean</td>
                        </tr>
                        <tr>
                            <td>b. Jaminan</td>
                            <td>: 1. Tunai &nbsp;&nbsp; 2. Bank Garansi<br>
                                &nbsp;&nbsp;3. Customs Bond &nbsp; 4. Lainnya
                            </td>
                        </tr>
                    </table>
                    <table class="border-all" style="width: 100%; margin-top: 6px; font-size: 6.8pt;">
                        <tr class="border-b" style="background: #f3f4f6;">
                            <th style="width: 12%; text-align: center;"></th>
                            <th style="width: 52%; text-align: center;">Nomor</th>
                            <th style="width: 36%; text-align: center;">Tanggal</th>
                        </tr>
                        <tr class="border-b">
                            <td style="text-align: center;">a.</td>
                            <td style="height: 15px; font-family: monospace;">{{ $ceisa?->kode_billing ?: '-' }}</td>
                            <td style="text-align: center;">{{ $formatDateId($ceisa?->tgl_jatuh_tempo_billing ?? ($ceisa?->tanggal_daftar ?? null)) }}</td>
                        </tr>
                        @php
                            $ntpnVal = $ceisa?->ntpn ?? ($rawPayload['ntpn'] ?? ($ceisa?->last_response['ntpn'] ?? null));
                            $colERef = $ntpnVal
                                ? ('NTPN: ' . $ntpnVal)
                                : ($ceisa?->nomor_sppb_npe ? ('SPPB: ' . $ceisa->nomor_sppb_npe) : ($nomorDaftar !== '-' ? 'Nopen: ' . $nomorDaftar : '-'));
                            $colEDate = $ceisa?->tanggal_sppb_npe
                                ? $formatDateId($ceisa->tanggal_sppb_npe)
                                : ($tglDaftar !== '-' ? $tglDaftar : '-');
                        @endphp
                        <tr>
                            <td style="text-align: center;">b.</td>
                            <td style="height: 15px; font-family: monospace;">{{ $colERef }}</td>
                            <td style="text-align: center;">{{ $colEDate }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- Footer PIB Resmi (Menggunakan Table agar Rapi di DomPDF) -->
        <table class="inner-table" style="margin-top: 2px; font-size: 6.5pt; color: #444;">
            <tr>
                <td style="width: 70%;">Rangkap ke-1/2/3/4 untuk Importir/Kantor Pabean/BPS/BI</td>
                <td style="width: 30%; text-align: right;">BC 2.0 - CEISA 4.0 DJBC</td>
            </tr>
        </table>
    </div>

    <!-- ======================================================== -->
    <!-- HALAMAN 2 S.D. N: LEMBAR LANJUTAN BARANG (PIB)           -->
    <!-- ======================================================== -->
    @if($itemCount > 1)
        @foreach($itemChunks as $chunkIndex => $chunkItems)
            @php
                $currentPageNumber = 2 + $chunkIndex;
            @endphp
            <div class="page page-break">
                <table class="inner-table" style="margin-bottom: 2px;">
                    <tr>
                        <td style="width: 15%;"></td>
                        <td style="width: 70%; text-align: center;">
                            <div style="font-size: 7.5pt; font-weight: bold;">LEMBAR LANJUTAN</div>
                            <div class="header-title" style="margin-bottom: 0;">PEMBERITAHUAN IMPOR BARANG (PIB)</div>
                        </td>
                        <td style="width: 15%; text-align: right;">
                            <span class="doc-type-badge">BC 2.0</span>
                        </td>
                    </tr>
                </table>

                <table class="border-all" style="margin-bottom: 3px;">
                    <tr>
                        <td style="width: 16%; white-space: nowrap;" class="font-bold">Kantor Pabean</td>
                        <td style="width: 2%; text-align: center;">:</td>
                        <td style="width: 40%;">{{ $kantorPabean }}</td>
                        <td style="width: 17%; text-align: center;" class="border-l border-r font-bold">{{ $kodeKantor }}</td>
                        <td style="width: 25%; text-align: right; white-space: nowrap;">Halaman ke-{{ $currentPageNumber }} dari {{ $totalPages }}</td>
                    </tr>
                    <tr class="border-t">
                        <td class="font-bold" style="white-space: nowrap;">Nomor Pengajuan</td>
                        <td style="text-align: center;">:</td>
                        <td class="font-bold" style="font-family: monospace;">{{ $nomorAju }}</td>
                        <td class="border-l font-bold" style="white-space: nowrap;">Tanggal Pengajuan</td>
                        <td style="text-align: right; white-space: nowrap;">: {{ $tglAju }}</td>
                    </tr>
                    <tr class="border-t">
                        <td class="font-bold" style="white-space: nowrap;">Nomor Pendaftaran</td>
                        <td style="text-align: center;">:</td>
                        <td class="font-bold">{{ $nomorDaftar }}</td>
                        <td class="border-l font-bold" style="white-space: nowrap;">Tanggal Pendaftaran</td>
                        <td style="text-align: right; white-space: nowrap;">: {{ $tglDaftar }}</td>
                    </tr>
                </table>

                <table class="table-items" style="width: 100%; border: 1px solid #000;">
                    <thead>
                        <tr>
                            <th style="width: 4%; text-align: center;">31.<br>No</th>
                            <th style="width: 33%;">32. - Pos Tarif HS<br>
                                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Uraian Jenis Barang, Merek, Tipe, Spek Wajib<br>
                                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Negara Asal Barang
                            </th>
                            <th style="width: 18%;">33. Keterangan<br>
                                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Fasilitas &amp; No. Urut<br>
                                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Persyaratan &amp; No. Urut
                            </th>
                            <th style="width: 13%;">34. Tarif dan<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;Fasilitas</th>
                            <th style="width: 16%;">35. - Jumlah &amp; Satuan Barang<br>
                                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Berat Bersih (Kg)<br>
                                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Jumlah &amp; Jenis Kemasan
                            </th>
                            <th style="width: 16%;">36. - Nilai Pabean<br>
                                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Jenis<br>
                                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Nilai yg Ditambahkan<br>
                                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Jatuh Tempo
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($chunkItems->values() as $r)
                            <tr>
                                <td style="text-align: center; font-weight: bold;">{{ $r['seri'] }}</td>
                                <td>
                                    <strong>Pos Tarif : {{ $r['kode_hs'] }}</strong> &nbsp;&nbsp; Kode Brg : {{ $r['kode_barang'] }}<br>
                                    <strong>Uraian :</strong> {{ $r['uraian'] }}<br>
                                    <span style="font-size: 6.4pt; color: #333;">
                                        Merk: {{ $r['merk'] }}, Tipe: {{ $r['tipe'] }}, Ukuran: {{ $r['ukuran'] }}, Spesifikasi lain: {{ $r['spesifikasi'] }},<br>
                                        Kondisi Brg : {{ $r['kondisi'] }} &nbsp;|&nbsp; Negara : {{ $r['negara'] }}
                                    </span>
                                </td>
                                <td>
                                    <div style="font-size: 6.4pt;">
                                        {!! nl2br(e($r['keterangan_33'] ?: '-')) !!}
                                    </div>
                                </td>
                                <td>
                                    BM {{ number_format($r['bm']['tarif'], 2) }}% {{ number_format($r['bm']['persen'], 0) }}% {{ $r['bm']['fas'] }}<br>
                                    PPH {{ number_format($r['pph']['tarif'], 2) }}% {{ number_format($r['pph']['persen'], 0) }}% {{ $r['pph']['fas'] }}<br>
                                    PPN {{ number_format($r['ppn']['tarif'], 2) }}% {{ number_format($r['ppn']['persen'], 0) }}% {{ $r['ppn']['fas'] }}
                                </td>
                                <td>
                                    {{ number_format($r['sat_qty'], 4) }}<br>
                                    {{ $r['sat_label'] }}<br>
                                    <strong>Berat Bersih: {{ number_format($r['netto'], 4) }} Kg</strong><br>
                                    @if($r['bruto'] > 0 && abs($r['bruto'] - $r['netto']) > 0.0001)
                                        <span style="font-size: 6.2pt; color: #444;">Bruto: {{ number_format($r['bruto'], 4) }} Kg</span><br>
                                    @endif
                                    <span style="font-size: 6.4pt;">Kemasan: {{ number_format($r['km_qty'], 2) }} {{ $r['km_unit'] }}</span>
                                </td>
                                <td>
                                    - {{ number_format($r['cif'], 2) }}<br>
                                    - {{ $kodeJenisNilaiDisplay }}<br>
                                    - {{ $vdTotalDisplay > 0 ? number_format($vdTotalDisplay, 2) : '0' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div style="margin-top: 14px; text-align: right; font-size: 7.2pt; padding-right: 25px;">
                    {{ $signCity }}, {{ $tglAju }}<br>
                    Importir/PPJK<br><br><br>
                    <strong>{{ $signName }}</strong>
                </div>
            </div>
        @endforeach
    @endif

    <!-- ======================================================== -->
    <!-- LEMBAR LANJUTAN PETI KEMAS (JIKA KONTAINER > 2)          -->
    <!-- ======================================================== -->
    @if($hasContainerSheet)
        @foreach($containerChunks as $contIdx => $contChunk)
            @php
                $contPageNumber = 1 + $totalItemSheets + 1 + $contIdx;
            @endphp
            <div class="page page-break">
                <table class="inner-table" style="margin-bottom: 2px;">
                    <tr>
                        <td style="width: 15%;"></td>
                        <td style="width: 70%; text-align: center;">
                            <div style="font-size: 7.5pt; font-weight: bold;">LEMBAR LANJUTAN PETI KEMAS</div>
                            <div class="header-title" style="margin-bottom: 0;">PEMBERITAHUAN IMPOR BARANG (PIB)</div>
                        </td>
                        <td style="width: 15%; text-align: right;">
                            <span class="doc-type-badge">BC 2.0</span>
                        </td>
                    </tr>
                </table>

                <table class="border-all" style="margin-bottom: 4px;">
                    <tr>
                        <td style="width: 17%; white-space: nowrap;" class="font-bold">Kantor Pabean</td>
                        <td style="width: 2%; text-align: center;">:</td>
                        <td style="width: 37%;">{{ $kantorPabean }}</td>
                        <td style="width: 19%; text-align: center;" class="border-l border-r font-bold">{{ $kodeKantor }}</td>
                        <td style="width: 25%; text-align: right;">Halaman ke-{{ $contPageNumber }} dari {{ $totalPages }}</td>
                    </tr>
                    <tr class="border-t">
                        <td class="font-bold" style="white-space: nowrap;">Nomor Pengajuan</td>
                        <td style="text-align: center;">:</td>
                        <td class="font-bold" style="font-family: monospace;">{{ $nomorAju }}</td>
                        <td class="border-l font-bold" style="white-space: nowrap;">Tanggal Pengajuan</td>
                        <td style="text-align: right; white-space: nowrap;">: {{ $tglAju }}</td>
                    </tr>
                </table>

                <table class="border-all" style="width: 100%; border: 1px solid #000; margin-top: 4px;">
                    <thead>
                        <tr style="background: #f3f4f6; font-size: 7.1pt;">
                            <th style="width: 8%; text-align: center;" class="border-r border-b">No.</th>
                            <th style="width: 34%;" class="border-r border-b">Nomor Peti Kemas</th>
                            <th style="width: 18%; text-align: center;" class="border-r border-b">Ukuran</th>
                            <th style="width: 20%; text-align: center;" class="border-r border-b">Jenis Muatan</th>
                            <th style="width: 20%; text-align: center;" class="border-b">Tipe Kontainer</th>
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
                            <tr class="border-b">
                                <td class="text-center border-r">{{ $cRow['seriKontainer'] ?? (($contIdx * 30) + $loop->iteration) }}</td>
                                <td class="font-bold border-r" style="font-family: monospace;">{{ $cNum }}</td>
                                <td class="text-center border-r">{{ $cUk }} Feet</td>
                                <td class="text-center border-r">{{ $cJnText }}</td>
                                <td class="text-center">{{ $cTpText }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div style="margin-top: 24px; text-align: right; font-size: 7.2pt; padding-right: 30px;">
                    {{ $signCity }}, {{ $tglAju }}<br>
                    Importir/PPJK<br><br><br>
                    <strong>{{ $signName }}</strong>
                </div>
            </div>
        @endforeach
    @endif

    <!-- ======================================================== -->
    <!-- HALAMAN TERAKHIR: LEMBAR LANJUTAN DOKUMEN LAMPIRAN       -->
    <!-- ======================================================== -->
    @foreach($attachmentChunks as $attPageIdx => $attChunk)
        @php
            $attPageNumber = 1 + $totalItemSheets + $totalContainerPages + 1 + $attPageIdx;
        @endphp
        <div class="page page-break">
            <table class="inner-table" style="margin-bottom: 2px;">
                <tr>
                    <td style="width: 15%;"></td>
                    <td style="width: 70%; text-align: center;">
                        <div style="font-size: 7.5pt; font-weight: bold;">LEMBAR LANJUTAN DOKUMEN DAN PEMENUHAN PERSYARATAN/FASILITAS</div>
                        <div class="header-title" style="margin-bottom: 0;">PEMBERITAHUAN IMPOR BARANG (PIB)</div>
                    </td>
                    <td style="width: 15%; text-align: right;">
                        <span class="doc-type-badge">BC 2.0</span>
                    </td>
                </tr>
            </table>

            <table class="border-all" style="margin-bottom: 4px;">
                <tr>
                    <td style="width: 17%; white-space: nowrap;" class="font-bold">Kantor Pabean</td>
                    <td style="width: 2%; text-align: center;">:</td>
                    <td style="width: 37%;">{{ $kantorPabean }}</td>
                    <td style="width: 19%; text-align: center;" class="border-l border-r font-bold">{{ $kodeKantor }}</td>
                    <td style="width: 25%; text-align: right;">Halaman ke-{{ $attPageNumber }} dari {{ $totalPages }}</td>
                </tr>
                <tr class="border-t">
                    <td class="font-bold" style="white-space: nowrap;">Nomor Pengajuan</td>
                    <td style="text-align: center;">:</td>
                    <td class="font-bold" style="font-family: monospace;">{{ $nomorAju }}</td>
                    <td class="border-l font-bold" style="white-space: nowrap;">Tanggal Pengajuan</td>
                    <td style="text-align: right; white-space: nowrap;">: {{ $tglAju }}</td>
                </tr>
                <tr class="border-t">
                    <td class="font-bold" style="white-space: nowrap;">Nomor Pendaftaran</td>
                    <td style="text-align: center;">:</td>
                    <td class="font-bold">{{ $nomorDaftar }}</td>
                    <td class="border-l font-bold" style="white-space: nowrap;">Tanggal Pendaftaran</td>
                    <td style="text-align: right; white-space: nowrap;">: {{ $tglDaftar }}</td>
                </tr>
            </table>

            <table class="border-all" style="width: 100%; border: 1px solid #000; margin-top: 4px;">
                <thead>
                    <tr style="background: #f3f4f6; font-size: 7.1pt;">
                        <th style="width: 5%; text-align: center;" class="border-r border-b">No</th>
                        <th style="width: 12%; text-align: center;" class="border-r border-b">Kode Dokumen</th>
                        <th style="width: 38%;" class="border-r border-b">Nama Dokumen</th>
                        <th style="width: 33%;" class="border-r border-b">Nomor dan Tanggal Dokumen</th>
                        <th style="width: 12%; text-align: center;" class="border-b">Dilampirkan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($attChunk as $att)
                        <tr class="border-b">
                            <td style="text-align: center;" class="border-r">{{ $att['no'] }}</td>
                            <td style="text-align: center; font-weight: bold;" class="border-r">{{ $att['kode'] }}</td>
                            <td class="border-r">{{ $att['nama'] }}</td>
                            <td class="border-r font-bold">
                                No. {{ $att['nomor'] }}<br>
                                <span style="font-weight: normal; font-size: 6.7pt;">Tgl. {{ $att['tanggal'] }}</span>
                            </td>
                            <td style="text-align: center; font-weight: bold;">{{ $att['status'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 10px;">Belum ada dokumen pelengkap.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <div style="margin-top: 28px; text-align: right; font-size: 7.2pt; padding-right: 30px;">
                {{ $signCity }}, {{ $tglAju }}<br>
                Importir/PPJK<br><br><br><br>
                <strong>{{ $signName }}</strong>
            </div>
        </div>
    @endforeach

@if(empty($isPdf))
</div>
@endif

</body>
</html>
