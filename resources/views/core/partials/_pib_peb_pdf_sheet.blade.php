@php
    $ceisa = $shipment->ceisaDocument;
    $client = $shipment->client;
    $items = $shipment->items ?? collect();
    $itemCount = $items->count();
    $chunkSize = 11;
    $itemChunks = $items->chunk($chunkSize);
    $totalItemSheets = max(1, $itemChunks->count());
    $totalPages = $itemCount > 1 ? (1 + $totalItemSheets + 1) : 2;

    $rawPayload = is_array($ceisa?->raw_payload) ? $ceisa->raw_payload : [];
    $entitasByKode = collect($rawPayload['entitas'] ?? [])->keyBy('kodeEntitas');
    $pengirimEntitas = $entitasByKode->get('9', []);
    $penjualEntitas = $entitasByKode->get('10', $pengirimEntitas);
    $pembeliEntitas = $entitasByKode->get('8', $penjualEntitas);
    $angkutPayload = ($rawPayload['pengangkut'][0] ?? []);
    $payloadDocs = collect($rawPayload['dokumen'] ?? [])->keyBy('kodeDokumen');
    $shipmentDocs = $shipment->relationLoaded('documents') ? $shipment->documents : $shipment->documents()->get();
    $itemCustomsDocs = $shipment->relationLoaded('itemCustomsDocuments') ? $shipment->itemCustomsDocuments : $shipment->itemCustomsDocuments()->get();

    $invShipDoc = $shipmentDocs->firstWhere('jenis_dokumen', 'INVOICE');
    $plShipDoc = $shipmentDocs->firstWhere('jenis_dokumen', 'PACKING_LIST');
    $cooShipDoc = $shipmentDocs->firstWhere('jenis_dokumen', 'COO_FORME');

    $nomorAju = $ceisa?->nomor_aju ?: ($rawPayload['nomorAju'] ?? 'DRAFT-' . $shipment->project_no);
    $tglAju = ($ceisa && $ceisa->tanggal_aju)
        ? date('d-m-Y', strtotime($ceisa->tanggal_aju))
        : (!empty($rawPayload['tanggalAju']) ? date('d-m-Y', strtotime($rawPayload['tanggalAju'])) : ($ceisa?->created_at ? $ceisa->created_at->format('d-m-Y') : now()->format('d-m-Y')));
    $nomorDaftar = $ceisa?->nomor_daftar ?: ($rawPayload['nomorDaftar'] ?? '-');
    $tglDaftar = ($ceisa && $ceisa->tanggal_daftar)
        ? date('d-m-Y', strtotime($ceisa->tanggal_daftar))
        : (!empty($rawPayload['tanggalDaftar']) ? date('d-m-Y', strtotime($rawPayload['tanggalDaftar'])) : '-');
    $kantorPabean = $ceisa?->nama_kantor_pendek ?? ($ceisa?->nama_kantor ?: 'KPU BEA DAN CUKAI TIPE A TANJUNG PRIOK');
    $kodeKantor = $ceisa?->kode_kantor ?: ($rawPayload['kodeKantor'] ?? '040300');

    $valuta = $shipment->kode_valuta ?: ($ceisa?->kode_valuta ?? ($rawPayload['kodeValuta'] ?? 'USD'));
    $kursNdbm = (float) ($shipment->ndbm_kurs ?: ($ceisa?->ndbm_kurs ?? ($rawPayload['ndpbm'] ?? ($taxes['kurs'] ?? 15850))));
    $totalCifValuta = (float) ($shipment->total_nilai_valuta ?: ($ceisa?->total_nilai ?? ($rawPayload['cif'] ?? 0)));
    $itemsSumFob = (float) ($rawPayload['fob'] ?? $items->sum('nilai_fob'));
    $freightValuta = (float) ($rawPayload['freight'] ?? max(0, $totalCifValuta - $itemsSumFob));
    $asuransiValuta = (float) ($rawPayload['asuransi'] ?? 0);
    $totalCifIdr = (float) ($shipment->total_nilai_idr ?: ($ceisa?->total_nilai_idr ?: ($totalCifValuta * $kursNdbm)));

    $supplierName = $shipment->supplier_name ?? ($ceisa?->nama_mitra_luar_negeri ?? ($pengirimEntitas['namaEntitas'] ?? ($shipment->shippingVendor?->name ?? '-')));
    $supplierAddress = $shipment->supplier_address ?? ($pengirimEntitas['alamatEntitas'] ?? '-');
    $supplierCountry = $shipment->country_of_loading ?? ($ceisa?->negara_mitra_luar_negeri ?? ($pengirimEntitas['kodeNegara'] ?? '-'));
    $sellerName = $penjualEntitas['namaEntitas'] ?? $supplierName;
    $sellerAddress = $penjualEntitas['alamatEntitas'] ?? $supplierAddress;
    $sellerCountry = $penjualEntitas['kodeNegara'] ?? $supplierCountry;

    $buyerName = $pembeliEntitas['namaEntitas'] ?? ($rawPayload['buyer_nama'] ?? ($ceisa?->nama_mitra_luar_negeri ?? '-'));
    $buyerAddress = $pembeliEntitas['alamatEntitas'] ?? ($rawPayload['buyer_alamat'] ?? '-');
    $buyerCountry = $pembeliEntitas['kodeNegara'] ?? ($ceisa?->negara_mitra_luar_negeri ?? '-');

    $vesselName = $shipment->nama_kapal ?: ($angkutPayload['namaPengangkut'] ?? '-');
    $voyageNo = $shipment->voyage_no ?: ($angkutPayload['nomorPengangkut'] ?? '-');
    $vesselFlag = $angkutPayload['kodeBendera'] ?? $supplierCountry;
    $polCode = $shipment->pelabuhan_muat ?: ($rawPayload['kodePelMuat'] ?? '-');
    $pelTransit = $rawPayload['kodePelTransit'] ?? '-';
    $podCode = $shipment->pelabuhan_bongkar ?: ($rawPayload['kodePelTujuan'] ?? '-');
    $tpsLocation = $shipment->tps_location ?: ($ceisa?->kode_tps ?? ($rawPayload['kodeTps'] ?? '-'));

    $invDocEntry = $payloadDocs->get('380');
    $blDocEntry = $payloadDocs->get('705') ?? $payloadDocs->get('740');
    $plDocEntry = $payloadDocs->get('217');
    $cooDocEntry = $payloadDocs->get('860') ?? $payloadDocs->get('861');

    $invNo = $shipment->invoice_number ?? ($invDocEntry['nomorDokumen'] ?? '-');
    $invDate = !empty($invDocEntry['tanggalDokumen'])
        ? date('d-m-Y', strtotime($invDocEntry['tanggalDokumen']))
        : ($invShipDoc?->created_at?->format('d-m-Y') ?? '-');
    $blNo = $shipment->nomor_bl_awb ?: ($blDocEntry['nomorDokumen'] ?? '-');
    $blDate = $shipment->tgl_bl_awb
        ? $shipment->tgl_bl_awb->format('d-m-Y')
        : (!empty($blDocEntry['tanggalDokumen']) ? date('d-m-Y', strtotime($blDocEntry['tanggalDokumen'])) : '-');
    $plNo = $shipment->packing_list_number ?? ($plDocEntry['nomorDokumen'] ?? $invNo);
    $plDate = !empty($plDocEntry['tanggalDokumen'])
        ? date('d-m-Y', strtotime($plDocEntry['tanggalDokumen']))
        : ($plShipDoc?->created_at?->format('d-m-Y') ?? $invDate);
    $cooNo = $cooDocEntry['nomorDokumen'] ?? '-';
    $cooDate = !empty($cooDocEntry['tanggalDokumen'])
        ? date('d-m-Y', strtotime($cooDocEntry['tanggalDokumen']))
        : ($cooShipDoc?->created_at?->format('d-m-Y') ?? '-');

    $signName = $rawPayload['namaTtd'] ?? (auth()->user()?->name ?? config('ceisa.company.name', 'PPJK PT AGUNG TRANS SOLUSINDO'));
    $signTitle = $rawPayload['jabatanTtd'] ?? ($docKind === 'PEB' ? 'Eksportir/PPJK' : 'Importir/PPJK');

    $bmBayar = (float) ($taxes['bea_masuk'] ?? 0);
    $ppnBayar = (float) ($taxes['ppn'] ?? 0);
    $pphBayar = (float) ($taxes['pph'] ?? 0);
    $bkBayar = (float) ($taxes['bea_keluar'] ?? ($rawPayload['bea_keluar'] ?? ($docKind === 'PEB' ? ($ceisa?->total_billing ?? 0) : 0)));
    $totalBayar = $docKind === 'PEB' ? $bkBayar : ($bmBayar + $ppnBayar + $pphBayar);

    $caraAngkutKode = (string) ($angkutPayload['kodeCaraAngkut'] ?? ($rawPayload['kodeCaraAngkut'] ?? ($shipment->is_air_freight ? '4' : '1')));
    $caraAngkutLabel = match ($caraAngkutKode) {
        '4' => 'UDARA',
        '3' => 'DARAT',
        '2' => 'KERETA API',
        default => 'LAUT',
    };

    $sheetTotalKemasan = (int) ($shipment->total_kemasan ?: ($ceisa?->total_kemasan ?: $items->sum('jumlah_kemasan')));
    $sheetJenisKemasan = $shipment->jenis_kemasan ?: ($items->first()?->jenis_kemasan ?: 'PKG');
    $sheetTotalBruto = (float) ($shipment->total_bruto ?: ($ceisa?->total_bruto ?: $items->sum('berat_bruto')));
    $sheetTotalNetto = (float) ($shipment->total_netto ?: ($ceisa?->total_netto ?: $items->sum('berat_netto')));
    $sheetTotalKontainer = (int) ($shipment->total_kontainer ?: ($ceisa?->total_kontainer ?: count($rawPayload['kontainer'] ?? [])));

    $sheetDocNameMap = array_map('strtoupper', \App\Models\CeisaReference::dokumenNameMap());
    $payloadDocsList = collect($rawPayload['dokumen'] ?? []);
    $sheetAttachmentRows = [];
    if ($payloadDocsList->isNotEmpty()) {
        foreach ($payloadDocsList->sortBy(fn ($d) => (int) ($d['seriDokumen'] ?? 999))->values() as $idx => $pd) {
            $kDok = trim((string) ($pd['kodeDokumen'] ?? '-'));
            $nDok = trim((string) ($pd['nomorDokumen'] ?? ''));
            $customName = trim((string) ($pd['namaDokumen'] ?? ''));
            $tRaw = trim((string) ($pd['tanggalDokumen'] ?? ''));
            $tFmt = $tRaw !== '' && $tRaw !== '-' ? (strtotime($tRaw) ? date('d-m-Y', strtotime($tRaw)) : $tRaw) : '-';
            $sheetAttachmentRows[] = [
                'no' => $idx + 1,
                'kode' => $kDok,
                'nama' => $customName !== '' ? strtoupper($customName) : ($sheetDocNameMap[$kDok] ?? 'DOKUMEN PELENGKAP PABEAN'),
                'nomor' => $nDok !== '' ? $nDok : '-',
                'tanggal' => $tFmt,
                'status' => ($nDok !== '' && $nDok !== '-') ? 'YA' : '-',
            ];
        }
    } else {
        $sheetAttachmentRows = [
            ['no' => 1, 'kode' => '705', 'nama' => $sheetDocNameMap['705'] ?? 'B/L', 'nomor' => $blNo, 'tanggal' => $blDate, 'status' => ($blNo && $blNo !== '-') ? 'YA' : '-'],
            ['no' => 2, 'kode' => '380', 'nama' => $sheetDocNameMap['380'] ?? 'INVOICE', 'nomor' => $invNo, 'tanggal' => $invDate, 'status' => ($invNo && $invNo !== '-') ? 'YA' : '-'],
            ['no' => 3, 'kode' => '217', 'nama' => $sheetDocNameMap['217'] ?? 'PACKING LIST', 'nomor' => $plNo, 'tanggal' => $plDate, 'status' => ($plNo && $plNo !== '-') ? 'YA' : '-'],
        ];
        if ($cooNo !== '-') {
            $sheetAttachmentRows[] = ['no' => 4, 'kode' => '860', 'nama' => $sheetDocNameMap['860'] ?? 'ELECTRONIC CERTIFICATE OF ORIGIN (E-CO)', 'nomor' => $cooNo, 'tanggal' => $cooDate, 'status' => 'YA'];
        }
    }
    $existingSheetKeys = collect($sheetAttachmentRows)->map(fn ($r) => $r['kode'] . '|' . $r['nomor'])->all();
    foreach ($itemCustomsDocs as $cDoc) {
        $cKey = trim((string) $cDoc->kode_dokumen) . '|' . trim((string) ($cDoc->nomor_dokumen ?: ''));
        if (!in_array($cKey, $existingSheetKeys, true)) {
            $sheetAttachmentRows[] = [
                'no' => count($sheetAttachmentRows) + 1,
                'kode' => $cDoc->kode_dokumen,
                'nama' => strtoupper((string) ($cDoc->nama_dokumen ?: ($sheetDocNameMap[$cDoc->kode_dokumen] ?? 'DOKUMEN LARTAS'))),
                'nomor' => $cDoc->nomor_dokumen ?: 'DALAM PROSES',
                'tanggal' => $cDoc->tanggal_dokumen ? $cDoc->tanggal_dokumen->format('d-m-Y') : '-',
                'status' => !empty($cDoc->nomor_dokumen) ? 'YA' : '-',
            ];
        }
    }
@endphp

<style>
    .pib-pdf-page {
        font-family: Arial, Helvetica, sans-serif;
        font-size: 10px;
        color: #000;
        line-height: 1.24;
        background: #fff;
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.14);
        border: 1px solid #cbd5e1;
        padding: 18px 20px;
        position: relative;
    }
    .pib-pdf-page table {
        width: 100%;
        border-collapse: collapse;
        margin: 0;
    }
    .pib-pdf-page td,
    .pib-pdf-page th {
        padding: 3px 4px;
        vertical-align: top;
        font-size: 10px;
        color: #000;
    }
    .pib-border-all { border: 1px solid #000; }
    .pib-border-t { border-top: 1px solid #000; }
    .pib-border-b { border-bottom: 1px solid #000; }
    .pib-border-l { border-left: 1px solid #000; }
    .pib-border-r { border-right: 1px solid #000; }
    .pib-check-box {
        display: inline-block;
        width: 13px;
        height: 13px;
        border: 1px solid #000;
        text-align: center;
        line-height: 11px;
        font-size: 9.5px;
        font-weight: bold;
        margin-right: 3px;
        vertical-align: middle;
    }
    .pib-table-items th {
        background-color: #f8fafc;
        font-weight: bold;
        border: 1px solid #000;
        text-align: left;
        font-size: 9px;
        padding: 4px;
    }
    .pib-table-items td {
        border: 1px solid #000;
        font-size: 9.5px;
        padding: 4px;
    }
    .pib-table-levy th,
    .pib-table-levy td {
        border: 1px solid #000;
        font-size: 9.5px;
        padding: 2.5px 5px;
    }
</style>

<div class="space-y-6">
@if($docKind !== 'PEB')
    {{-- ======================================================================= --}}
    {{-- HALAMAN 1: LEMBAR UTAMA BC 2.0 (PIB)                                    --}}
    {{-- ======================================================================= --}}
    <div id="pdf-page-1" class="pib-pdf-page rounded-xs">
        <div class="flex items-center justify-between mb-1.5">
            <div class="w-16"></div>
            <div class="text-center font-bold text-[13.5px] tracking-wide">PEMBERITAHUAN IMPOR BARANG (PIB)</div>
            <div class="font-bold text-[13px] text-right w-16">BC 2.0</div>
        </div>

        <!-- 1. Kantor Pabean & Jenis PIB -->
        <div id="pdf-sec-kantor_jenis"
             @click="selectChecklist('kantor_jenis', 'header', 'right', '', 'Kantor pabean & jenis PIB')"
             :class="sectionHighlight('kantor_jenis')"
             class="relative transition-colors cursor-pointer mb-1.5">
            @include('core.partials._pib_peb_margin_ctrl', [
                'key' => 'kantor_jenis',
                'label' => 'Kantor pabean & jenis PIB',
                'section' => 'header',
                'side' => 'right',
                'margin' => 'right',
            ])

            <table class="pib-border-all">
                <tr>
                    <td style="width: 16%;" class="font-bold">Kantor Pabean</td>
                    <td style="width: 1%;">:</td>
                    <td style="width: 43%;">{{ $kantorPabean }}</td>
                    <td style="width: 15%; text-align: center;" class="pib-border-l pib-border-r font-bold">{{ $kodeKantor }}</td>
                    <td style="width: 25%; text-align: right;">Halaman ke-1 dari {{ $totalPages }}</td>
                </tr>
                <tr class="pib-border-t">
                    <td class="font-bold">Nomor Pengajuan</td>
                    <td>:</td>
                    <td class="font-bold font-mono">{{ $nomorAju }}</td>
                    <td class="pib-border-l font-bold">Tanggal Pengajuan</td>
                    <td style="text-align: right;">: {{ $tglAju }}</td>
                </tr>
            </table>

            <table class="pib-border-all" style="border-top: none; font-size: 9.5px;">
                <tr>
                    <td style="width: 28%;" class="pib-border-r">
                        <strong>A. JENIS PIB</strong> :
                        <span class="pib-check-box">{{ $rawPayload['kodeJenisProsedur'] ?? '1' }}</span> 1. Biasa;&nbsp;&nbsp; 2. Berkala.
                    </td>
                    <td style="width: 40%;" class="pib-border-r">
                        <strong>B. JENIS IMPOR</strong> :
                        <span class="pib-check-box">{{ $rawPayload['kodeJenisImpor'] ?? '1' }}</span> 1. Untuk Dipakai;&nbsp;&nbsp; 2. Sementara;<br>
                        <span class="pl-20 inline-block">5. Pelayanan Segera;&nbsp;&nbsp; 9. Gabungan 1 &amp; 2.</span>
                    </td>
                    <td style="width: 32%;">
                        <strong>C. CARA PEMBAYARAN</strong> :
                        <span class="pib-check-box">{{ $rawPayload['kodeCaraBayar'] ?? '1' }}</span> 1. Biasa/Tunai;&nbsp;&nbsp; 2. Berkala;<br>
                        <span class="pl-24 inline-block">3. Dengan Jaminan;&nbsp;&nbsp; 9. Lainnya</span>
                    </td>
                </tr>
            </table>
        </div>

        <div class="font-bold text-[11px] mb-1">D. DATA</div>

        <!-- Master Box D. DATA -->
        <div class="border border-black">
            <div class="grid grid-cols-2">
                <!-- KOLOM KIRI: ENTITAS -->
                <div class="border-r border-black flex flex-col">
                    <!-- Pengirim (1) -->
                    <div id="pdf-sec-pengirim"
                         @click="selectChecklist('pengirim', 'parties', 'left', '', 'Pengirim (1)')"
                         :class="sectionHighlight('pengirim')"
                         class="relative border-b border-black transition-colors cursor-pointer">
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'pengirim',
                            'label' => 'Pengirim (1)',
                            'section' => 'parties',
                            'side' => 'left',
                            'margin' => 'left',
                        ])
                        <div class="flex items-center justify-between bg-[#fafafa] border-b border-black/15 px-1.5 py-0.5 font-bold">
                            <span>PENGIRIM</span>
                            <span class="border-l border-black pl-2 font-mono">{{ $supplierCountry }}</span>
                        </div>
                        <div class="px-1.5 py-1.5">
                            <strong>1. Nama, Alamat :</strong> {{ $supplierName }}<br>
                            <span class="text-[11px] text-neutral-700">{{ $supplierAddress }}</span>
                        </div>
                    </div>

                    <!-- Penjual (1a) -->
                    <div id="pdf-sec-penjual"
                         @click="selectChecklist('penjual', 'parties', 'left', '', 'Penjual (1a)')"
                         :class="sectionHighlight('penjual')"
                         class="relative border-b border-black transition-colors cursor-pointer">
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'penjual',
                            'label' => 'Penjual (1a)',
                            'section' => 'parties',
                            'side' => 'left',
                            'margin' => 'left',
                        ])
                        <div class="flex items-center justify-between bg-[#fafafa] border-b border-black/15 px-1.5 py-0.5 font-bold">
                            <span>PENJUAL</span>
                            <span class="border-l border-black pl-2 font-mono">{{ $sellerCountry }}</span>
                        </div>
                        <div class="px-1.5 py-1.5">
                            <strong>1a. Nama, Alamat :</strong> {{ $sellerName }}<br>
                            <span class="text-[11px] text-neutral-700">{{ $sellerAddress }}</span>
                        </div>
                    </div>

                    <!-- Importir (2-4) -->
                    <div id="pdf-sec-importir"
                         @click="selectChecklist('importir', 'parties', 'left', '', 'Importir (2–4)')"
                         :class="sectionHighlight('importir')"
                         class="relative border-b border-black transition-colors cursor-pointer">
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'importir',
                            'label' => 'Importir (2–4)',
                            'section' => 'parties',
                            'side' => 'left',
                            'margin' => 'left',
                        ])
                        <div class="bg-[#fafafa] border-b border-black/15 px-1.5 py-0.5 font-bold">IMPORTIR</div>
                        <div class="px-1.5 py-1.5">
                            <strong>2. Identitas :</strong> {{ $client->npwp ?? ($rawPayload['entitas'][0]['nomorIdentitas'] ?? '-') }}<br>
                            <strong>3. Nama, Alamat :</strong> {{ $client->nama_perusahaan ?? $client->name ?? '-' }}<br>
                            <span class="text-[11px] text-neutral-700">{{ $client->alamat ?? $client->address ?? '-' }}</span><br>
                            <div class="grid grid-cols-2 mt-1">
                                <span><strong>4. Status :</strong> LAINNYA</span>
                                <span><strong>5. NIB :</strong> {{ $client->nib ?? '-' }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Pemilik Barang (2a-4a) -->
                    <div id="pdf-sec-pemilik"
                         @click="selectChecklist('pemilik', 'parties', 'left', '', 'Pemilik barang (2a–4a)')"
                         :class="sectionHighlight('pemilik')"
                         class="relative border-b border-black transition-colors cursor-pointer">
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'pemilik',
                            'label' => 'Pemilik barang (2a–4a)',
                            'section' => 'parties',
                            'side' => 'left',
                            'margin' => 'left',
                        ])
                        <div class="bg-[#fafafa] border-b border-black/15 px-1.5 py-0.5 font-bold">PEMILIK BARANG</div>
                        <div class="px-1.5 py-1.5">
                            <strong>2a. Identitas :</strong> {{ $client->npwp ?? ($rawPayload['entitas'][0]['nomorIdentitas'] ?? '-') }}<br>
                            <strong>3a. Nama, Alamat :</strong> {{ $client->nama_perusahaan ?? $client->name ?? '-' }}<br>
                            <span class="text-[11px] text-neutral-700">{{ $client->alamat ?? $client->address ?? '-' }}</span>
                        </div>
                    </div>

                    <!-- PPJK (6-8) -->
                    <div id="pdf-sec-ppjk"
                         @click="selectChecklist('ppjk', 'parties', 'left', '', 'PPJK (6–8)')"
                         :class="sectionHighlight('ppjk')"
                         class="relative flex-1 transition-colors cursor-pointer">
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'ppjk',
                            'label' => 'PPJK (6–8)',
                            'section' => 'parties',
                            'side' => 'left',
                            'margin' => 'left',
                        ])
                        <div class="bg-[#fafafa] border-b border-black/15 px-1.5 py-0.5 font-bold">PPJK</div>
                        <div class="px-1.5 py-1.5">
                            <strong>6. NPWP :</strong> {{ config('ceisa.company.npwp', '012345678012000') }}<br>
                            <strong>7. Nama, Alamat :</strong> {{ config('ceisa.company.name', 'PT AGUNG TRANS SOLUSINDO') }}<br>
                            <span class="text-[11px] text-neutral-700">{{ config('ceisa.company.address', '-') }}</span><br>
                            <strong>8. NP-PPJK :</strong> -
                        </div>
                    </div>
                </div>

                <!-- KOLOM KANAN: PENGANGKUTAN, DOKUMEN, FASILITAS, TPS & NILAI -->
                <div class="flex flex-col">
                    <!-- G. Nopen & 9-14 Pengangkutan & Pelabuhan -->
                    <div id="pdf-sec-pengangkutan"
                         @click="selectChecklist('pengangkutan', 'transport', 'right', '', 'Pengangkutan & pelabuhan (9–14)')"
                         :class="sectionHighlight('pengangkutan')"
                         class="relative border-b border-black transition-colors cursor-pointer">
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'pengangkutan',
                            'label' => 'Pengangkutan & pelabuhan (9–14)',
                            'section' => 'transport',
                            'side' => 'right',
                            'margin' => 'right',
                        ])
                        <div class="flex justify-between px-1.5 py-1 border-b border-black">
                            <strong>G. Nomor dan Tanggal Pendaftaran</strong>
                            <span class="font-bold">{{ $nomorDaftar }} &nbsp; {{ $tglDaftar }}</span>
                        </div>
                        <div class="flex justify-between px-1.5 py-0.5 border-b border-black">
                            <span><strong>9. Cara Pengangkutan :</strong> {{ $caraAngkutLabel }}</span>
                            <span class="font-bold">{{ $caraAngkutKode }}</span>
                        </div>
                        <div class="px-1.5 py-0.5 border-b border-black">
                            <strong>10. Nama Sarana Pengangkutan &amp; No. Voy/Flight dan Bendera :</strong>
                            <div class="flex justify-between font-bold mt-0.5">
                                <span>{{ $vesselName }}</span>
                                <span>{{ $voyageNo }}</span>
                                <span>{{ $vesselFlag }}</span>
                            </div>
                        </div>
                        <div class="px-1.5 py-0.5 border-b border-black">
                            <strong>11. Perkiraan Tanggal Tiba :</strong> {{ $shipment->eta_date ? $shipment->eta_date->format('d-m-Y') : '-' }}
                        </div>
                        <div class="px-1.5 py-1 space-y-0.5">
                            <div class="flex justify-between"><span><strong>12. Pelabuhan Muat :</strong> {{ $polCode }}</span><span class="font-bold">{{ $polCode }}</span></div>
                            <div class="flex justify-between"><span><strong>13. Pelabuhan Transit :</strong> {{ $pelTransit }}</span><span>{{ $pelTransit }}</span></div>
                            <div class="flex justify-between"><span><strong>14. Pelabuhan Tujuan :</strong> {{ $podCode }}</span><span class="font-bold">{{ $podCode }}</span></div>
                        </div>
                    </div>

                    <!-- 15-18 Invoice, B/L, BC 1.1 -->
                    <div id="pdf-sec-dokumen_pelengkap"
                         @click="selectChecklist('dokumen_pelengkap', 'transport', 'right', '', 'Invoice, B/L, BC 1.1 (15–18)')"
                         :class="sectionHighlight('dokumen_pelengkap')"
                         class="relative border-b border-black px-1.5 py-1 transition-colors cursor-pointer">
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'dokumen_pelengkap',
                            'label' => 'Invoice, B/L, BC 1.1 (15–18)',
                            'section' => 'transport',
                            'side' => 'right',
                            'margin' => 'right',
                        ])
                        <strong>15. Invoice :</strong> No. {{ $invNo }} &nbsp;&nbsp; Tgl. {{ $invDate }}<br>
                        <strong>16. Transaksi :</strong> {{ $rawPayload['kodeJenisNilai'] ?? '-' }}<br>
                        <strong>17. House-BL/AWB :</strong> No. {{ $blNo }} &nbsp;&nbsp; Tgl. {{ $blDate }}<br>
                        <span class="pl-4 inline-block"><strong>Master-BL/AWB :</strong> No. -</span><br>
                        <strong>18. BC 1.1/1.2 :</strong> No. {{ $ceisa?->nomor_bc11 ?? '-' }} &nbsp; Tgl. {{ $ceisa?->tanggal_bc11 ? $ceisa->tanggal_bc11->format('d-m-Y') : '-' }} &nbsp; Pos. {{ $ceisa?->pos_bc11 ?? '-' }} &nbsp; Sub Pos. {{ $ceisa?->subpos_bc11 ?? '-' }}
                    </div>

                    <!-- 19 Fasilitas & persyaratan -->
                    <div id="pdf-sec-fasilitas"
                         @click="selectChecklist('fasilitas', 'transport', 'right', '', 'Fasilitas & persyaratan (19)')"
                         :class="sectionHighlight('fasilitas')"
                         class="relative border-b border-black px-1.5 py-1 flex justify-between transition-colors cursor-pointer">
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'fasilitas',
                            'label' => 'Fasilitas & persyaratan (19)',
                            'section' => 'transport',
                            'side' => 'right',
                            'margin' => 'right',
                        ])
                        <div>
                            <strong>19. Pemenuhan Persyaratan/Fasilitas Impor :</strong><br>
                            No. {{ $cooNo }} &nbsp;&nbsp; Tgl. {{ $cooDate }}
                        </div>
                        <span class="font-bold">{{ $cooDocEntry ? ($cooDocEntry['kodeDokumen'] ?? '-') : '-' }}</span>
                    </div>

                    <!-- 20 Tempat Penimbunan -->
                    <div id="pdf-sec-tps"
                         @click="selectChecklist('tps', 'transport', 'right', '', 'Tempat penimbunan (20)')"
                         :class="sectionHighlight('tps')"
                         class="relative border-b border-black px-1.5 py-1 flex justify-between transition-colors cursor-pointer">
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'tps',
                            'label' => 'Tempat penimbunan (20)',
                            'section' => 'transport',
                            'side' => 'right',
                            'margin' => 'right',
                        ])
                        <span><strong>20. Tempat Penimbunan :</strong> {{ $tpsLocation }}</span>
                        <span class="font-bold">{{ $tpsLocation }}</span>
                    </div>

                    <!-- 21-26 Valuta, NDPBM & Nilai -->
                    <div id="pdf-sec-nilai"
                         @click="selectChecklist('nilai', 'valuation', 'right', '', 'Valuta, NDPBM & nilai (21–26)')"
                         :class="sectionHighlight('nilai')"
                         class="relative flex-1 px-1.5 py-1.5 transition-colors cursor-pointer">
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'nilai',
                            'label' => 'Valuta, NDPBM & nilai (21–26)',
                            'section' => 'valuation',
                            'side' => 'right',
                            'margin' => 'right',
                        ])
                        <table>
                            <tr>
                                <td style="width: 55%; padding: 0;"><strong>21. Valuta :</strong> {{ $valuta }} ({{ $valuta === 'CNY' ? 'YUAN' : ($valuta === 'USD' ? 'US DOLLAR' : $valuta) }})</td>
                                <td style="width: 45%; padding: 0; text-align: right;"><strong>22. NDPBM :</strong> {{ number_format($kursNdbm, 2) }}</td>
                            </tr>
                            <tr>
                                <td style="padding: 1px 0;"><strong>23. Nilai FOB :</strong> {{ number_format($itemsSumFob, 2) }}</td>
                                <td style="padding: 1px 0; text-align: right;" rowspan="2">
                                    <strong>26. Nilai Pabean :</strong><br>
                                    <span class="font-bold">{{ number_format($totalCifValuta, 2) }}</span><br>
                                    <span class="text-[11px] font-bold text-blue-900">RP {{ number_format($totalCifIdr, 2) }}</span>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 0;">
                                    <strong>24. Asuransi/LDN :</strong> {{ number_format($asuransiValuta, 2) }}<br>
                                    <strong>25. Freight :</strong> {{ number_format($freightValuta, 2) }}
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 27-30 Peti Kemas, Kemasan & Berat -->
            <div id="pdf-sec-kemasan_berat"
                 @click="selectChecklist('kemasan_berat', 'transport', 'left', '', 'Peti kemas, kemasan & berat (27–30)')"
                 :class="sectionHighlight('kemasan_berat')"
                 class="relative border-t border-black transition-colors cursor-pointer">
                @include('core.partials._pib_peb_margin_ctrl', [
                    'key' => 'kemasan_berat',
                    'label' => 'Peti kemas, kemasan & berat (27–30)',
                    'section' => 'transport',
                    'side' => 'left',
                    'margin' => 'left',
                ])
                <table>
                    <tr>
                        <td style="width: 32%;" class="pib-border-r">
                            <strong>27. Nomor, Ukuran, dan Tipe Peti Kemas</strong><br>
                            <span class="font-bold text-[11px]">{{ $shipment->nomor_kontainer ?: ($sheetTotalKontainer ? $sheetTotalKontainer . ' Kontainer' : '-') }}</span>
                        </td>
                        <td style="width: 34%;" class="pib-border-r">
                            <strong>28. Jumlah, Jenis, dan Merek Kemas :</strong><br>
                            <span class="font-bold">{{ $sheetTotalKemasan }} {{ $sheetJenisKemasan }}</span>
                        </td>
                        <td style="width: 17%;" class="pib-border-r">
                            <strong>29. Berat Kotor (Kg)</strong><br>
                            <span class="font-bold">{{ number_format($sheetTotalBruto, 4) }}</span>
                        </td>
                        <td style="width: 17%;">
                            <strong>30. Berat Bersih</strong><br>
                            <span class="font-bold">{{ number_format($sheetTotalNetto, 4) }}</span>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Kolom 31 s.d. 36 (Ringkasan atau 1 Item) -->
            <div class="border-t border-black">
                <table class="pib-table-items" style="border: none;">
                    <thead>
                        <tr>
                            <th style="width: 4%; text-align: center; border-left: none; border-top: none;">31.<br>No.</th>
                            <th style="width: 33%; border-top: none;">32. - Pos Tarif HS<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Uraian Jenis Barang, Merek, Tipe, Spesifikasi Wajib<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Negara Asal Barang</th>
                            <th style="width: 18%; border-top: none;">33. Keterangan<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Fasilitas &amp; No. Urut<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Persyaratan &amp; No. Urut</th>
                            <th style="width: 13%; border-top: none;">34. Tarif dan Fasilitas</th>
                            <th style="width: 16%; border-top: none;">35. - Jumlah &amp; Satuan<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Berat Bersih (Kg)<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Jumlah &amp; Jenis</th>
                            <th style="width: 16%; border-right: none; border-top: none;">36. - Nilai Pabean<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Jenis<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Nilai Ditambahkan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if($itemCount > 1)
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 14px 10px; font-weight: bold; border-left: none; border-right: none;">
                                    ---------------------------------------- {{ $itemCount }} Jenis barang. Lihat lembar lanjutan di bawah ----------------------------------------
                                </td>
                            </tr>
                        @elseif($itemCount === 1)
                            @php $single = $items->first(); @endphp
                            <tr id="pdf-sec-item_{{ $single->id }}"
                                @click="selectChecklist('item_{{ $single->id }}', 'items', 'right', '{{ $single->id }}', 'Barang 1 - {{ addslashes(Str::limit($single->uraian_barang, 28)) }}')"
                                :class="sectionHighlight('item_{{ $single->id }}')"
                                class="transition-colors cursor-pointer">
                                <td style="text-align: center; font-weight: bold; border-left: none;">1</td>
                                <td>
                                    <strong>Pos Tarif : {{ $single->kode_hs }}</strong><br>
                                    Uraian : {{ $single->uraian_barang }}<br>
                                    @if($single->spesifikasi_lain) Spesifikasi: {{ $single->spesifikasi_lain }}<br> @endif
                                    Negara : {{ $single->negara_asal ?: ($supplierCountry ?: '-') }}
                                </td>
                                <td>{{ ($single->tarif_bm_persen == 0) ? '- PREFERENSI TARIF IMPORTASI ASEAN-CHINA (ACFTA) (4)' : '-' }}</td>
                                <td>
                                    BM {{ $single->tarif_bm_persen }}% 100% BYR<br>
                                    PPH {{ $single->tarif_pph_persen }}% 100% BYR<br>
                                    PPN {{ $single->tarif_ppn_persen }}% 100% BYR
                                </td>
                                <td>
                                    {{ number_format((float) $single->jumlah_kemasan) }} {{ $single->jenis_kemasan }}<br>
                                    {{ number_format((float) $single->berat_netto, 4) }} Kg
                                </td>
                                <td style="border-right: none; padding: 0;">
                                    <div class="relative p-1">
                                        @include('core.partials._pib_peb_margin_ctrl', [
                                            'key' => 'item_' . $single->id,
                                            'label' => 'Barang 1 - ' . Str::limit($single->uraian_barang, 28),
                                            'section' => 'items',
                                            'side' => 'right',
                                            'itemId' => $single->id,
                                            'margin' => 'right',
                                        ])
                                        <strong>{{ number_format((float) $single->nilai_fob, 2) }}</strong><br>
                                        - NTR<br>- 0
                                    </div>
                                </td>
                            </tr>
                        @else
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 14px; color: #666; border-left: none; border-right: none;">
                                    Data barang belum tersedia di sistem.
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            <!-- 37-44 Tabel Jenis Pungutan Impor -->
            <div id="pdf-sec-pungutan"
                 @click="selectChecklist('pungutan', 'summary', 'left', '', 'Pungutan (37–44)')"
                 :class="sectionHighlight('pungutan')"
                 class="relative border-t border-black transition-colors cursor-pointer">
                @include('core.partials._pib_peb_margin_ctrl', [
                    'key' => 'pungutan',
                    'label' => 'Pungutan (37–44)',
                    'section' => 'summary',
                    'side' => 'left',
                    'margin' => 'left',
                ])
                <div class="px-2 py-1 bg-slate-50 border-b border-black font-bold text-[11px]">DATA PUNGUTAN IMPOR (37–44)</div>
                <table class="pib-table-levy" style="border: none;">
                    <thead>
                        <tr style="background: #fafafa;">
                            <th style="width: 16%; border-left: none;">Jenis Pungutan</th>
                            <th style="width: 14%; text-align: right;">Dibayar</th>
                            <th style="width: 14%; text-align: right;">Ditanggung</th>
                            <th style="width: 14%; text-align: right;">Ditunda</th>
                            <th style="width: 14%; text-align: right;">Tidak Dipungut</th>
                            <th style="width: 14%; text-align: right;">Dibebaskan</th>
                            <th style="width: 14%; text-align: right; border-right: none;">Telah Dilunasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td style="border-left: none;">37. BM</td><td class="text-right">{{ number_format($bmBayar, 2) }}</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right" style="border-right: none;">0.00</td></tr>
                        <tr><td style="border-left: none;">38. BM KITE</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right" style="border-right: none;">0.00</td></tr>
                        <tr><td style="border-left: none;">39. BMT</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right" style="border-right: none;">0.00</td></tr>
                        <tr><td style="border-left: none;">40. Cukai</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right" style="border-right: none;">0.00</td></tr>
                        <tr><td style="border-left: none;">41. PPN</td><td class="text-right">{{ number_format($ppnBayar, 2) }}</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right" style="border-right: none;">0.00</td></tr>
                        <tr><td style="border-left: none;">42. PPnBM</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right" style="border-right: none;">0.00</td></tr>
                        <tr><td style="border-left: none;">43. PPh</td><td class="text-right">{{ number_format($pphBayar, 2) }}</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right" style="border-right: none;">0.00</td></tr>
                        <tr class="font-bold" style="background: #fafafa;"><td style="border-left: none; border-bottom: none;">44. TOTAL</td><td class="text-right" style="border-bottom: none;">{{ number_format($totalBayar, 2) }}</td><td class="text-right" style="border-bottom: none;">0.00</td><td class="text-right" style="border-bottom: none;">0.00</td><td class="text-right" style="border-bottom: none;">0.00</td><td class="text-right" style="border-bottom: none;">0.00</td><td class="text-right" style="border-right: none; border-bottom: none;">0.00</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- F. Pernyataan & E. Pembayaran/Jaminan -->
            <div class="grid grid-cols-12 border-t border-black">
                <div class="col-span-7 p-2 border-r border-black">
                    <strong>F. Dengan ini saya menyatakan :</strong><br>
                    <div class="text-[11px] leading-snug mt-1">
                        a. Bertanggung jawab atas kebenaran hal-hal yang diberitahukan dalam dokumen ini dan keabsahan dokumen pelengkap pabean yang menjadi dasar buatan dokumen ini ; dan<br>
                        b. Sanggup menyiapkan dan menyerahkan barang impor untuk diperiksa, serta menyaksikan pemeriksaan fisik.
                    </div>
                    <div class="mt-3 text-center text-[11px]">
                        JAKARTA, {{ $tglAju }}<br>
                        Importir/PPJK<br><br>
                        <strong>{{ $signName }}</strong><br>
                        {{ $signTitle }}
                    </div>
                </div>
                <div class="col-span-5 p-2">
                    <strong>E. UNTUK PEMBAYARAN DAN JAMINAN :</strong>
                    <table style="font-size: 9px;" class="mt-1">
                        <tr>
                            <td>a. Pembayaran</td>
                            <td>: <span class="pib-check-box">1</span> 1. Bank &nbsp; 2. Post &nbsp; 3. Kantor Pabean</td>
                        </tr>
                        <tr>
                            <td>b. Jaminan</td>
                            <td>: 1. Tunai &nbsp; 2. Bank Garansi<br>&nbsp; 3. Customs Bond &nbsp; 4. Lainnya</td>
                        </tr>
                    </table>
                    <table class="pib-border-all mt-1.5 text-[11px]">
                        <tr class="pib-border-b" style="background: #fafafa;">
                            <th style="width: 10%;"></th>
                            <th style="width: 50%; text-align: center;">Nomor</th>
                            <th style="width: 40%; text-align: center;">Tanggal</th>
                        </tr>
                        <tr class="pib-border-b"><td>a.</td><td style="height: 16px;">{{ $ceisa?->kode_billing ?? '' }}</td><td>{{ $ceisa?->tgl_jatuh_tempo_billing?->format('d-m-Y') ?? '' }}</td></tr>
                        <tr><td>b.</td><td style="height: 16px;"></td><td></td></tr>
                    </table>
                </div>
            </div>
        </div>

        <div class="flex justify-between text-[11px] text-neutral-600 mt-1">
            <span>Rangkap ke-1/2/3/4 untuk Importir/Kantor Pabean/BPS/BI</span>
            <span>BC 2.0 - CEISA 4.0 DJBC</span>
        </div>
    </div>

    {{-- ======================================================================= --}}
    {{-- HALAMAN 2..N: LEMBAR LANJUTAN BARANG (PIB)                              --}}
    {{-- ======================================================================= --}}
    @if($itemCount > 1)
        @foreach($itemChunks as $chunkIndex => $chunkItems)
            @php $currentPageNumber = 2 + $chunkIndex; @endphp
            <div id="pdf-page-items-{{ $chunkIndex }}" class="pib-pdf-page rounded-xs">
                <table class="mb-1">
                    <tr>
                        <td style="width: 15%;"></td>
                        <td style="width: 70%; text-align: center;">
                            <div class="text-[11px] font-bold">LEMBAR LANJUTAN</div>
                            <div class="text-[13px] font-bold">PEMBERITAHUAN IMPOR BARANG (PIB)</div>
                        </td>
                        <td style="width: 15%; text-align: right;"><span class="font-bold text-[13.5px]">2.0</span></td>
                    </tr>
                </table>

                <table class="pib-border-all mb-1.5">
                    <tr>
                        <td style="width: 16%;" class="font-bold">Kantor Pabean</td><td style="width: 1%;">:</td><td style="width: 43%;">{{ $kantorPabean }}</td>
                        <td style="width: 15%; text-align: center;" class="pib-border-l pib-border-r font-bold">{{ $kodeKantor }}</td>
                        <td style="width: 25%; text-align: right;">Halaman ke-{{ $currentPageNumber }} dari {{ $totalPages }}</td>
                    </tr>
                    <tr class="pib-border-t">
                        <td class="font-bold">Nomor Pengajuan</td><td>:</td><td class="font-bold font-mono">{{ $nomorAju }}</td>
                        <td class="pib-border-l font-bold">Tanggal Pengajuan</td><td style="text-align: right;">: {{ $tglAju }}</td>
                    </tr>
                    <tr class="pib-border-t">
                        <td class="font-bold">Nomor Pendaftaran</td><td>:</td><td class="font-bold">{{ $nomorDaftar }}</td>
                        <td class="pib-border-l font-bold">Tanggal Pendaftaran</td><td style="text-align: right;">: {{ $tglDaftar }}</td>
                    </tr>
                </table>

                <table class="pib-table-items">
                    <thead>
                        <tr>
                            <th style="width: 4%; text-align: center;">31.<br>No</th>
                            <th style="width: 33%;">32. - Pos Tarif HS<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Uraian Jenis Barang, Merek, Tipe, Spek Wajib<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Negara Asal Barang</th>
                            <th style="width: 17%;">33. Keterangan<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Fasilitas &amp; No. Urut</th>
                            <th style="width: 14%;">34. Tarif dan Fasilitas</th>
                            <th style="width: 16%;">35. - Satuan Barang<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Berat Bersih (Kg)</th>
                            <th style="width: 16%;">36. - Nilai Pabean<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;- Jenis / Tambahan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($chunkItems as $itIdx => $it)
                            @php
                                $globalIdx = ($chunkIndex * $chunkSize) + $itIdx + 1;
                                $hasAcfta = ($it->tarif_bm_persen == 0 || str_contains(strtolower($it->hs_legal_basis ?? ''), 'acfta'));
                                $itemKey = 'item_' . $it->id;
                                $itemTitle = 'Barang ' . $globalIdx . ' - ' . Str::limit($it->uraian_barang, 28);
                            @endphp
                            <tr id="pdf-sec-{{ $itemKey }}"
                                @click="selectChecklist('{{ $itemKey }}', 'items', 'right', '{{ $it->id }}', '{{ addslashes($itemTitle) }}')"
                                :class="sectionHighlight('{{ $itemKey }}')"
                                class="transition-colors cursor-pointer">
                                <td style="text-align: center; font-weight: bold;">{{ $globalIdx }}</td>
                                <td>
                                    <strong>Pos Tarif : {{ str_replace('.', '', $it->kode_hs) }}</strong><br>
                                    <strong>Uraian :</strong> {{ $it->uraian_barang }}<br>
                                    <span class="text-[11px] text-neutral-700">
                                        @if($it->spesifikasi_lain) Spek: {{ $it->spesifikasi_lain }}<br> @endif
                                        Negara : {{ $it->negara_asal ?: ($supplierCountry ?: '-') }}
                                    </span>
                                </td>
                                <td>{!! $hasAcfta ? '<span class="text-[11px]">- PREFERENSI TARIF IMPORTASI ASEAN-CHINA (ACFTA) (4)</span>' : '-' !!}</td>
                                <td>
                                    BM {{ $it->tarif_bm_persen }}% 100% BYR<br>
                                    PPH {{ $it->tarif_pph_persen }}% 100% BYR<br>
                                    PPN {{ $it->tarif_ppn_persen }}% 100% BYR
                                </td>
                                <td>
                                    {{ number_format((float) $it->jumlah_kemasan, 2) }} {{ strtoupper($it->jenis_kemasan ?? 'CTN') }}<br>
                                    <strong>{{ number_format((float) $it->berat_netto, 4) }} Kg</strong>
                                </td>
                                <td style="padding: 0;">
                                    <div class="relative p-1">
                                        @include('core.partials._pib_peb_margin_ctrl', [
                                            'key' => $itemKey,
                                            'label' => $itemTitle,
                                            'section' => 'items',
                                            'side' => 'right',
                                            'itemId' => $it->id,
                                            'margin' => 'right',
                                        ])
                                        <strong>{{ number_format((float) $it->nilai_fob, 2) }}</strong><br>
                                        - NTR<br>- 0
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="mt-4 text-right text-[11px] pr-6">
                    JAKARTA, {{ $tglAju }}<br>
                    Importir/PPJK<br><br>
                    <strong>{{ $signName }}</strong>
                </div>
            </div>
        @endforeach
    @endif

    {{-- ======================================================================= --}}
    {{-- HALAMAN TERAKHIR: LEMBAR LANJUTAN DOKUMEN LAMPIRAN (PIB)                --}}
    {{-- ======================================================================= --}}
    <div id="pdf-sec-lampiran"
         @click="selectChecklist('lampiran', 'summary', 'right', '', 'Daftar dokumen lampiran')"
         :class="sectionHighlight('lampiran')"
         class="pib-pdf-page rounded-xs transition-colors cursor-pointer">
        @include('core.partials._pib_peb_margin_ctrl', [
            'key' => 'lampiran',
            'label' => 'Daftar dokumen lampiran',
            'section' => 'summary',
            'side' => 'right',
            'margin' => 'right',
        ])
        <div id="pdf-page-docs" class="text-center mb-1.5">
            <div class="text-[11px] font-bold">LEMBAR LANJUTAN DOKUMEN DAN PEMENUHAN PERSYARATAN/FASILITAS</div>
            <div class="text-[13px] font-bold">PEMBERITAHUAN IMPOR BARANG (PIB) - BC 2.0</div>
        </div>

        <table class="pib-border-all mb-1.5">
            <tr>
                <td style="width: 16%;" class="font-bold">Kantor Pabean</td><td style="width: 1%;">:</td><td style="width: 43%;">{{ $kantorPabean }}</td>
                <td style="width: 15%; text-align: center;" class="pib-border-l pib-border-r font-bold">{{ $kodeKantor }}</td>
                <td style="width: 25%; text-align: right;">Halaman ke-{{ $totalPages }} dari {{ $totalPages }}</td>
            </tr>
            <tr class="pib-border-t">
                <td class="font-bold">Nomor Pengajuan</td><td>:</td><td class="font-bold font-mono">{{ $nomorAju }}</td>
                <td class="pib-border-l font-bold">Tanggal Pengajuan</td><td style="text-align: right;">: {{ $tglAju }}</td>
            </tr>
        </table>

        <table class="pib-border-all">
            <thead>
                <tr style="background: #f5f5f5;">
                    <th style="width: 6%; text-align: center;" class="pib-border-r pib-border-b">No</th>
                    <th style="width: 13%; text-align: center;" class="pib-border-r pib-border-b">Kode Dok.</th>
                    <th style="width: 37%;" class="pib-border-r pib-border-b">Nama Dokumen</th>
                    <th style="width: 32%;" class="pib-border-r pib-border-b">Nomor dan Tanggal Dokumen</th>
                    <th style="width: 12%; text-align: center;" class="pib-border-b">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($sheetAttachmentRows as $sAtt)
                    <tr class="pib-border-b">
                        <td class="text-center pib-border-r">{{ $sAtt['no'] }}</td>
                        <td class="text-center font-bold pib-border-r">{{ $sAtt['kode'] }}</td>
                        <td class="pib-border-r">{{ $sAtt['nama'] }}</td>
                        <td class="pib-border-r font-bold">No. {{ $sAtt['nomor'] }}<br><span class="font-normal text-[11px]">Tgl. {{ $sAtt['tanggal'] }}</span></td>
                        <td class="text-center font-bold">{{ $sAtt['status'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-5 text-right text-[11px] pr-6">
            JAKARTA, {{ $tglAju }}<br>
            Importir/PPJK<br><br>
            <strong>{{ $signName }}</strong>
        </div>
    </div>
@else
    {{-- ======================================================================= --}}
    {{-- HALAMAN 1: PEMBERITAHUAN EKSPOR BARANG (PEB) - BC 3.0                   --}}
    {{-- ======================================================================= --}}
    <div id="pdf-page-1" class="pib-pdf-page rounded-xs">
        <div class="text-center border-b-2 border-black pb-2 mb-2">
            <div class="text-[12.5px] font-bold uppercase">KEMENTERIAN KEUANGAN REPUBLIK INDONESIA</div>
            <div class="text-[11px] font-bold">DIREKTORAT JENDERAL BEA DAN CUKAI</div>
            <div class="text-[11px] font-bold">PEMBERITAHUAN EKSPOR BARANG (PEB) - BC 3.0</div>
        </div>

        <div id="pdf-sec-kantor_jenis"
             @click="selectChecklist('kantor_jenis', 'header', 'right', '', 'Kantor pabean & nomor aju PEB')"
             :class="sectionHighlight('kantor_jenis')"
             class="relative mb-2 transition-colors cursor-pointer">
            @include('core.partials._pib_peb_margin_ctrl', [
                'key' => 'kantor_jenis',
                'label' => 'Kantor pabean & nomor aju PEB',
                'section' => 'header',
                'side' => 'right',
                'margin' => 'right',
            ])
            <table class="pib-border-all">
                <tr>
                    <td style="width: 55%;" class="pib-border-r">
                        <span class="font-bold">NOMOR PENGAJUAN (NOMOR AJU):</span><br>
                        <span class="font-mono font-bold tracking-wider px-2 py-0.5 mt-1 border border-dashed border-neutral-500 inline-block">{{ $nomorAju }}</span>
                    </td>
                    <td style="width: 45%;">
                        <span class="font-bold">KANTOR PABEAN PEMUATAN:</span><br>
                        {{ $kodeKantor }} - {{ $kantorPabean }}<br>
                        <strong>No. Pendaftaran NPE:</strong> {{ $nomorDaftar }} &nbsp;|&nbsp; <strong>Tgl NPE:</strong> {{ $tglDaftar }}
                    </td>
                </tr>
            </table>
        </div>

        <!-- A. Eksportir, PPJK & Pembeli -->
        <div class="bg-slate-200 font-bold text-[11px] px-2 py-1 border border-black border-b-0">
            A. IDENTITAS EKSPORTIR, PPJK &amp; PEMBELI
        </div>
        <div class="grid grid-cols-3 border border-black mb-2">
            <div id="pdf-sec-eksportir"
                 @click="selectChecklist('eksportir', 'parties', 'left', '', 'Eksportir (1)')"
                 :class="sectionHighlight('eksportir')"
                 class="relative p-1.5 border-r border-black transition-colors cursor-pointer">
                @include('core.partials._pib_peb_margin_ctrl', [
                    'key' => 'eksportir',
                    'label' => 'Eksportir (1)',
                    'section' => 'parties',
                    'side' => 'left',
                    'margin' => 'left',
                ])
                <strong>1. EKSPORTIR:</strong><br>
                <strong>Nama:</strong> {{ $client?->nama_perusahaan ?? $client?->name ?? '-' }}<br>
                <strong>NPWP:</strong> {{ $client?->npwp ?? '-' }}<br>
                <strong>NIB:</strong> {{ $client?->nib ?? '-' }}<br>
                <strong>Alamat:</strong> {{ $client?->alamat ?? $client?->address ?? '-' }}
            </div>
            <div id="pdf-sec-ppjk"
                 @click="selectChecklist('ppjk', 'parties', 'left', '', 'PPJK ekspor (2)')"
                 :class="sectionHighlight('ppjk')"
                 class="relative p-1.5 border-r border-black transition-colors cursor-pointer">
                <strong>2. PPJK EKSPOR:</strong><br>
                <strong>Nama:</strong> {{ config('ceisa.company.name', 'PT AGUNG TRANS SOLUSINDO') }}<br>
                <strong>NPWP:</strong> {{ config('ceisa.company.npwp', '-') }}<br>
                <strong>Alamat:</strong> {{ config('ceisa.company.address', '-') }}
            </div>
            <div id="pdf-sec-pembeli"
                 @click="selectChecklist('pembeli', 'parties', 'right', '', 'Pembeli luar negeri (3)')"
                 :class="sectionHighlight('pembeli')"
                 class="relative p-1.5 transition-colors cursor-pointer">
                @include('core.partials._pib_peb_margin_ctrl', [
                    'key' => 'pembeli',
                    'label' => 'Pembeli luar negeri (3)',
                    'section' => 'parties',
                    'side' => 'right',
                    'margin' => 'right',
                ])
                <strong>3. PEMBELI / BUYER LUAR NEGERI:</strong><br>
                <strong>Nama:</strong> {{ $buyerName }}<br>
                <strong>Negara:</strong> {{ $buyerCountry }}<br>
                <strong>Alamat:</strong> {{ $buyerAddress }}
            </div>
        </div>

        <!-- B. Pengangkutan & Pelabuhan -->
        <div id="pdf-sec-pengangkutan"
             @click="selectChecklist('pengangkutan', 'transport', 'right', '', 'Sarana pengangkut & pelabuhan (4–5)')"
             :class="sectionHighlight('pengangkutan')"
             class="relative mb-2 transition-colors cursor-pointer">
            @include('core.partials._pib_peb_margin_ctrl', [
                'key' => 'pengangkutan',
                'label' => 'Sarana pengangkut & pelabuhan (4–5)',
                'section' => 'transport',
                'side' => 'right',
                'margin' => 'right',
            ])
            <div class="bg-slate-200 font-bold text-[11px] px-2 py-1 border border-black border-b-0">
                B. PENGANGKUTAN &amp; PELABUHAN EKSPOR
            </div>
            <table class="pib-border-all">
                <tr>
                    <td style="width: 50%;" class="pib-border-r">
                        <strong>4. Sarana Pengangkut:</strong><br>
                        Kapal / Pesawat: {{ $vesselName }}<br>
                        Voyage / Flight: {{ $voyageNo }} | No. B/L/AWB: {{ $blNo }}<br>
                        Bendera: {{ $vesselFlag }}
                    </td>
                    <td style="width: 50%;">
                        <strong>5. Pelabuhan:</strong><br>
                        Muat: {{ $polCode }}<br>
                        Bongkar / Tujuan: {{ $podCode }}<br>
                        TPS / Gudang: {{ $tpsLocation }}
                    </td>
                </tr>
            </table>
        </div>

        <!-- C. Dokumen Pelengkap -->
        <div id="pdf-sec-lampiran"
             @click="selectChecklist('lampiran', 'summary', 'right', '', 'Daftar dokumen lampiran')"
             :class="sectionHighlight('lampiran')"
             class="relative mb-2 transition-colors cursor-pointer">
            @include('core.partials._pib_peb_margin_ctrl', [
                'key' => 'lampiran',
                'label' => 'Daftar dokumen lampiran',
                'section' => 'summary',
                'side' => 'right',
                'margin' => 'right',
            ])
            <div class="bg-slate-200 font-bold text-[11px] px-2 py-1 border border-black border-b-0">
                C. DOKUMEN PELENGKAP PABEAN &amp; PERIZINAN EKSPOR
            </div>
            <table class="pib-table-items">
                <thead>
                    <tr>
                        <th style="width: 8%;" class="text-center">Seri</th>
                        <th style="width: 14%;">Kode Dok.</th>
                        <th style="width: 36%;">Jenis / Nama Dokumen</th>
                        <th style="width: 24%;">Nomor Dokumen</th>
                        <th style="width: 18%;">Tanggal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($sheetAttachmentRows as $sAtt)
                        <tr>
                            <td class="text-center">{{ $sAtt['no'] }}</td>
                            <td class="font-bold">{{ $sAtt['kode'] }}</td>
                            <td>{{ $sAtt['nama'] }}</td>
                            <td class="font-bold">{{ $sAtt['nomor'] }}</td>
                            <td>{{ $sAtt['tanggal'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- D. Data Nilai Ekspor -->
        <div id="pdf-sec-nilai"
             @click="selectChecklist('nilai', 'valuation', 'right', '', 'Valuta, kurs & nilai FOB (D)')"
             :class="sectionHighlight('nilai')"
             class="relative mb-2 transition-colors cursor-pointer">
            @include('core.partials._pib_peb_margin_ctrl', [
                'key' => 'nilai',
                'label' => 'Valuta, kurs & nilai FOB (D)',
                'section' => 'valuation',
                'side' => 'right',
                'margin' => 'right',
            ])
            <div class="bg-slate-200 font-bold text-[11px] px-2 py-1 border border-black border-b-0">
                D. DATA NILAI TRANSAKSI EKSPOR (DEVISA HASIL EKSPOR)
            </div>
            <table class="pib-border-all">
                <tr>
                    <td style="width: 25%;" class="pib-border-r"><strong>Valuta:</strong> {{ $valuta }}</td>
                    <td style="width: 25%;" class="pib-border-r"><strong>Nilai FOB Devisa:</strong> {{ number_format($totalCifValuta, 2) }}</td>
                    <td style="width: 25%;" class="pib-border-r"><strong>Kurs (NDPBM/KMK):</strong> Rp {{ number_format($kursNdbm, 0, ',', '.') }}</td>
                    <td style="width: 25%;"><strong>Nilai FOB (IDR):</strong> Rp {{ number_format($totalCifIdr, 0, ',', '.') }}</td>
                </tr>
            </table>
        </div>

        <!-- E. Rincian Barang Ekspor -->
        <div class="bg-slate-200 font-bold text-[11px] px-2 py-1 border border-black border-b-0">E. RINCIAN BARANG EKSPOR &amp; POS TARIF BTKI</div>
        <table class="pib-table-items mb-2">
            <thead>
                <tr>
                    <th style="width: 5%;" class="text-center">No</th>
                    <th style="width: 18%;">Pos Tarif / HS Code</th>
                    <th style="width: 37%;">Uraian Barang Ekspor</th>
                    <th style="width: 18%;" class="text-right">Jumlah / Netto (Kg)</th>
                    <th style="width: 22%;" class="text-right">Nilai FOB ({{ $valuta }})</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $idx => $item)
                    @php
                        $pebItemKey = 'item_' . $item->id;
                        $pebItemTitle = 'Barang ' . ($idx + 1) . ' - ' . Str::limit($item->uraian_barang ?? $item->item_name ?? '', 28);
                    @endphp
                    <tr id="pdf-sec-{{ $pebItemKey }}"
                        @click="selectChecklist('{{ $pebItemKey }}', 'items', 'right', '{{ $item->id }}', '{{ addslashes($pebItemTitle) }}')"
                        :class="sectionHighlight('{{ $pebItemKey }}')"
                        class="transition-colors cursor-pointer">
                        <td class="text-center font-bold">{{ $idx + 1 }}</td>
                        <td><div class="font-bold">{{ $item->kode_hs ?? $item->hs_code ?? '-' }}</div></td>
                        <td>
                            <strong>{{ $item->uraian_barang ?? $item->item_name ?? '-' }}</strong><br>
                            <span class="text-[11px] text-neutral-700">{{ $item->spesifikasi_lain ?? $item->description ?? '' }}</span>
                        </td>
                        <td class="text-right">
                            {{ number_format((float) ($item->jumlah_kemasan ?? $item->quantity ?? 0), 0) }} {{ $item->jenis_kemasan ?? $item->package_unit ?? 'PKG' }}<br>
                            <span class="text-[11px]">{{ number_format((float) ($item->berat_netto ?? $item->net_weight ?? 0), 2) }} kg</span>
                        </td>
                        <td style="padding: 0;" class="text-right">
                            <div class="relative p-1">
                                @include('core.partials._pib_peb_margin_ctrl', [
                                    'key' => $pebItemKey,
                                    'label' => $pebItemTitle,
                                    'section' => 'items',
                                    'side' => 'right',
                                    'itemId' => $item->id,
                                    'margin' => 'right',
                                ])
                                <div class="font-bold">{{ number_format((float) ($item->nilai_fob ?? $item->cif_amount ?? 0), 2) }}</div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center py-4 text-neutral-500">Belum ada rincian barang ekspor.</td></tr>
                @endforelse
            </tbody>
        </table>

        <!-- F. Pungutan Ekspor & Tanda Tangan -->
        <div id="pdf-sec-pungutan"
             @click="selectChecklist('pungutan', 'summary', 'left', '', 'Pungutan & pernyataan (F)')"
             :class="sectionHighlight('pungutan')"
             class="relative transition-colors cursor-pointer">
            @include('core.partials._pib_peb_margin_ctrl', [
                'key' => 'pungutan',
                'label' => 'Pungutan & pernyataan (F)',
                'section' => 'summary',
                'side' => 'left',
                'margin' => 'left',
            ])
            <table class="pib-border-all">
                <tr>
                    <td style="width: 50%;" class="pib-border-r">
                        <strong>F. PUNGUTAN EKSPOR &amp; PERNYATAAN:</strong><br>
                        - Bea Keluar (BK): Rp {{ number_format($bkBayar, 0, ',', '.') }}<br>
                        - Total Pungutan: <strong>Rp {{ number_format($totalBayar, 0, ',', '.') }}</strong><br>
                        <p class="text-[11px] mt-2">Dengan ini menyatakan bahwa seluruh keterangan dalam PEB ini adalah benar dan sah.</p>
                    </td>
                    <td style="width: 50%; text-align: center;">
                        Jakarta, {{ $tglAju }}<br>
                        <strong>PPJK Kuasa Eksportir,</strong><br>
                        <strong>{{ config('ceisa.company.name', 'PT AGUNG TRANS SOLUSINDO') }}</strong><br><br>
                        ( <u>{{ $signName }}</u> )
                    </td>
                </tr>
            </table>
        </div>
    </div>
@endif
</div>
