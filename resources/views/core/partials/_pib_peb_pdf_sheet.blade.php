@php
    $p = $previewData ?? (\App\Http\Controllers\DocumentReviewController::buildStructuredDraft($shipment)['previewData'] ?? []);
    $hdr = $p['header'] ?? [];
    $ent = $p['entitas'] ?? [];
    $pgk = $p['pengangkut'] ?? [];
    $ksp = $p['kesiapan'] ?? [];
    $trx = $p['transaksi'] ?? [];
    $dokRows = $p['dokumen'] ?? [];
    $kemRows = $p['kemasan'] ?? [];
    $konRows = $p['kontainer'] ?? [];
    $brgRows = $p['barang'] ?? [];
    $png = $p['pungutan'] ?? [];
    $ttd = $p['pernyataan'] ?? [];

    $nomorAju = $p['nomor_aju'] ?? ('DRAFT-' . $shipment->project_no);
    $nomorDaftar = $p['nomor_daftar'] ?? '-';
    $tanggalDaftar = $p['tanggal_daftar'] ?? '-';
    $skemaSummary = $p['skema_summary'] ?? '';
    $detectedSchemaLabel = $p['detected_schema_label'] ?? '';

    $fmtInt = static fn ($val): string => number_format((float) $val, 0, ',', '.');
    $fmtDec = static fn ($val, int $dec = 2): string => number_format((float) $val, $dec, ',', '.');
@endphp

<style>
    .review-ceisa-sheet {
        font-family: -apple-system, BlinkMacSystemFont, "Inter", Arial, Helvetica, sans-serif;
        color: #000;
        background: #fff;
    }
    .review-ceisa-sheet table {
        width: 100%;
        border-collapse: collapse;
        margin: 0;
    }
    .review-ceisa-sheet td,
    .review-ceisa-sheet th {
        border: 1px solid #000;
        padding: 4px 6px;
        vertical-align: top;
        font-size: 10.5px;
        line-height: 1.28;
        color: #000;
    }
    .review-ceisa-sheet th {
        text-align: left;
        font-weight: 700;
    }
    .review-ceisa-sheet .band {
        background: #f1f5f9;
        font-weight: 700;
        font-size: 10px;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        color: #0f172a;
    }
    .review-ceisa-sheet .lbl {
        font-size: 9.5px;
        color: #334155;
        font-weight: 600;
        display: block;
        margin-bottom: 1.5px;
    }
    .review-ceisa-sheet .pdf-val {
        display: block;
        width: 100%;
        padding: 1px 2px;
        font-size: 10.5px;
        color: #0f172a;
        word-break: break-word;
    }
    .review-ceisa-sheet .pdf-val-muted {
        color: #64748b;
        font-size: 9.5px;
    }
</style>

<div id="pdf-page-1" class="review-ceisa-sheet border border-slate-300 dark:border-white/20 rounded-xl p-4 sm:p-6">
    @if($docKind !== 'PEB')
        {{-- ======================================================================= --}}
        {{-- PREVIEW BC 2.0 (PIB) — 100% SELARAS DENGAN /bc-20/{id}/edit             --}}
        {{-- ======================================================================= --}}
        <div class="space-y-2.5">
            <!-- Header Official DJBC + Skema PIB Aktif + Baris Kantor & Jenis -->
            <div id="pdf-sec-kantor_jenis"
                 @click="selectChecklist('kantor_jenis', 'header', 'right', '', 'Header, Skema & Kantor Pabean')"
                 :class="sectionHighlight('kantor_jenis')"
                 class="transition-colors cursor-pointer space-y-2.5 rounded-xs">

                <div class="flex items-start justify-between border border-black p-2.5 bg-slate-50/70">
                    <div class="text-[10px] font-bold leading-tight">
                        <div>KEMENTERIAN KEUANGAN REPUBLIK INDONESIA</div>
                        <div>DIREKTORAT JENDERAL BEA DAN CUKAI</div>
                    </div>
                    <div class="text-center flex-1 px-2">
                        <div class="text-sm font-semibold tracking-wide uppercase">PEMBERITAHUAN IMPOR BARANG (PIB)</div>
                        <div class="text-[10px] text-slate-600 font-mono">
                            Nomor Pengajuan: <strong>{{ $nomorAju }}</strong>
                            @if($nomorDaftar !== '-')
                                &nbsp;|&nbsp; Nopen: <strong>{{ $nomorDaftar }}</strong> ({{ $tanggalDaftar }})
                            @endif
                        </div>
                    </div>
                    <div class="text-right font-semibold text-sm font-mono border border-black px-2 py-0.5 bg-white">
                        BC 2.0
                    </div>
                </div>

                <!-- Skema PIB Aktif -->
                <div class="border border-sky-300 bg-sky-50/70 px-2.5 py-1.5 text-[10px] flex flex-wrap items-center justify-between gap-2">
                    <div class="font-bold text-sky-900">
                        Skema PIB Aktif:
                        <span class="font-normal text-sky-800">{{ $skemaSummary }}</span>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        @if($detectedSchemaLabel !== '')
                            <div class="text-[9.5px] text-sky-700 font-medium">{{ $detectedSchemaLabel }}</div>
                        @endif
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'kantor_jenis',
                            'label' => 'Header, Skema & Kantor Pabean',
                            'section' => 'header',
                            'side' => 'right',
                        ])
                    </div>
                </div>

                <!-- Baris Header Kantor & Jenis -->
                <table>
                    <tr>
                        <td style="width: 34%;">
                            <span class="lbl">Kantor Pabean</span>
                            <span class="pdf-val font-semibold">{{ $hdr['kantor_label'] ?? '-' }}</span>
                        </td>
                        <td style="width: 22%;">
                            <span class="lbl">A. Jenis PIB</span>
                            <span class="pdf-val">{{ $hdr['jenis_pib_label'] ?? '1 - BIASA' }}</span>
                        </td>
                        <td style="width: 22%;">
                            <span class="lbl">B. Jenis Impor</span>
                            <span class="pdf-val">{{ $hdr['jenis_impor_label'] ?? '1 - UNTUK DIPAKAI' }}</span>
                        </td>
                        <td style="width: 22%;">
                            <span class="lbl">C. Cara Pembayaran</span>
                            <span class="pdf-val">{{ $hdr['cara_bayar_label'] ?? '1 - BIASA/TUNAI' }}</span>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- D. DATA PEMBERITAHUAN - ENTITAS KEPABEANAN -->
            <div class="space-y-0">
                <table>
                    <tr>
                        <td colspan="2" class="band">D. DATA PEMBERITAHUAN - ENTITAS KEPABEANAN</td>
                    </tr>
                    <tr id="pdf-sec-pengirim"
                        @click="selectChecklist('pengirim', 'parties', 'left', '', '1. Pengirim & 2. Penjual')"
                        :class="sectionHighlight('pengirim')"
                        class="transition-colors cursor-pointer">
                        <td style="width: 50%;">
                            <div class="space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="font-bold text-[10px]">1. PENGIRIM / SUPPLIER LUAR NEGERI</div>
                                    @include('core.partials._pib_peb_margin_ctrl', [
                                        'key' => 'pengirim',
                                        'label' => '1. Pengirim & 2. Penjual',
                                        'section' => 'parties',
                                        'side' => 'left',
                                    ])
                                </div>
                                <div class="grid grid-cols-12 gap-1.5">
                                    <div class="col-span-9">
                                        <span class="lbl">Nama Pengirim</span>
                                        <span class="pdf-val font-semibold uppercase">{{ $ent['supplier_nama'] ?? '-' }}</span>
                                    </div>
                                    <div class="col-span-3">
                                        <span class="lbl">Negara (ISO)</span>
                                        <span class="pdf-val font-mono uppercase text-center">{{ $ent['supplier_negara'] ?? '-' }}</span>
                                    </div>
                                </div>
                                <div>
                                    <span class="lbl">Alamat Pengirim</span>
                                    <span class="pdf-val">{{ $ent['supplier_alamat'] ?? '-' }}</span>
                                </div>
                            </div>
                        </td>
                        <td style="width: 50%;">
                            <div class="space-y-1">
                                <div class="font-bold text-[10px]">2. PENJUAL / SELLER</div>
                                <div class="grid grid-cols-12 gap-1.5">
                                    <div class="col-span-9">
                                        <span class="lbl">Nama Penjual</span>
                                        <span class="pdf-val font-semibold uppercase">{{ $ent['seller_nama'] ?? '-' }}</span>
                                    </div>
                                    <div class="col-span-3">
                                        <span class="lbl">Negara (ISO)</span>
                                        <span class="pdf-val font-mono uppercase text-center">{{ $ent['seller_negara'] ?? '-' }}</span>
                                    </div>
                                </div>
                                <div>
                                    <span class="lbl">Alamat Penjual</span>
                                    <span class="pdf-val">{{ $ent['seller_alamat'] ?? '-' }}</span>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <tr id="pdf-sec-importir"
                        @click="selectChecklist('importir', 'parties', 'left', '', '3. Importir, 4. Pemilik & 5. PPJK')"
                        :class="sectionHighlight('importir')"
                        class="transition-colors cursor-pointer">
                        <td>
                            <div class="space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="font-bold text-[10px]">3. IMPORTIR</div>
                                    @include('core.partials._pib_peb_margin_ctrl', [
                                        'key' => 'importir',
                                        'label' => '3. Importir, 4. Pemilik & 5. PPJK',
                                        'section' => 'parties',
                                        'side' => 'left',
                                    ])
                                </div>
                                <div class="grid grid-cols-2 gap-1.5">
                                    <div>
                                        <span class="lbl">NPWP / Identitas</span>
                                        <span class="pdf-val font-mono">{{ $ent['importir_npwp'] ?? '-' }}</span>
                                    </div>
                                    <div>
                                        <span class="lbl">NIB</span>
                                        <span class="pdf-val font-mono">{{ $ent['importir_nib'] ?? '-' }}</span>
                                    </div>
                                </div>
                                <div>
                                    <span class="lbl">Nama Importir</span>
                                    <span class="pdf-val font-semibold uppercase">{{ $ent['importir_nama'] ?? '-' }}</span>
                                </div>
                                <div>
                                    <span class="lbl">Alamat Importir</span>
                                    <span class="pdf-val">{{ $ent['importir_alamat'] ?? '-' }}</span>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="space-y-1">
                                <div class="font-bold text-[10px]">4. PEMILIK BARANG &amp; 5. PPJK</div>
                                <div class="grid grid-cols-2 gap-1.5">
                                    <div>
                                        <span class="lbl">NPWP Pemilik</span>
                                        <span class="pdf-val font-mono">{{ $ent['pemilik_npwp'] ?? '-' }}</span>
                                    </div>
                                    <div>
                                        <span class="lbl">Nama Pemilik</span>
                                        <span class="pdf-val uppercase">{{ $ent['pemilik_nama'] ?? '-' }}</span>
                                    </div>
                                </div>
                                <div>
                                    <span class="lbl">Alamat Pemilik</span>
                                    <span class="pdf-val">{{ $ent['pemilik_alamat'] ?? '-' }}</span>
                                </div>
                                <div class="grid grid-cols-2 gap-1.5 pt-1 border-t border-slate-200">
                                    <div>
                                        <span class="lbl">NPWP PPJK</span>
                                        <span class="pdf-val font-mono">{{ $ent['ppjk_npwp'] ?? '-' }}</span>
                                    </div>
                                    <div>
                                        <span class="lbl">Nama PPJK</span>
                                        <span class="pdf-val uppercase">{{ $ent['ppjk_nama'] ?? '-' }}</span>
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- PENGANGKUTAN, MANIFEST BC 1.1 & PELABUHAN -->
            <div id="pdf-sec-pengangkutan"
                 @click="selectChecklist('pengangkutan', 'transport', 'right', '', 'Pengangkutan, BC 1.1 & Pelabuhan')"
                 :class="sectionHighlight('pengangkutan')"
                 class="transition-colors cursor-pointer">
                <table>
                    <tr>
                        <td colspan="4" class="band">
                            <div class="flex items-center justify-between gap-2">
                                <span>PENGANGKUTAN, MANIFEST BC 1.1 &amp; PELABUHAN</span>
                                @include('core.partials._pib_peb_margin_ctrl', [
                                    'key' => 'pengangkutan',
                                    'label' => 'Pengangkutan, BC 1.1 & Pelabuhan',
                                    'section' => 'transport',
                                    'side' => 'right',
                                ])
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td style="width: 22%;">
                            <span class="lbl">Cara Pengangkutan</span>
                            <span class="pdf-val">{{ $pgk['cara_angkut_label'] ?? '1 - LAUT' }}</span>
                        </td>
                        <td style="width: 34%;">
                            <span class="lbl">Nama Sarana Pengangkut</span>
                            <span class="pdf-val font-bold uppercase">{{ $pgk['nama_sarana_pengangkut'] ?? '-' }}</span>
                        </td>
                        <td style="width: 24%;">
                            <span class="lbl">No. Voy / Flight / Pol</span>
                            <span class="pdf-val font-mono uppercase">{{ $pgk['nomor_voyage'] ?? '-' }}</span>
                        </td>
                        <td style="width: 20%;">
                            <span class="lbl">Bendera Kapal (ISO-2)</span>
                            <span class="pdf-val font-mono uppercase">{{ $pgk['bendera_kapal'] ?? '-' }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <span class="lbl">Perkiraan Tanggal Tiba</span>
                            <span class="pdf-val font-mono">{{ $pgk['tanggal_tiba'] ?? '-' }}</span>
                        </td>
                        <td>
                            <span class="lbl">Pelabuhan Muat (POL)</span>
                            <span class="pdf-val">{{ $pgk['pelabuhan_muat_label'] ?? '-' }}</span>
                        </td>
                        <td>
                            <span class="lbl">Pelabuhan Transit</span>
                            <span class="pdf-val">{{ $pgk['pelabuhan_transit_label'] ?? 'Tanpa Transit' }}</span>
                        </td>
                        <td>
                            <span class="lbl">Pelabuhan Tujuan (POD)</span>
                            <span class="pdf-val">{{ $pgk['pelabuhan_bongkar_label'] ?? '-' }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <span class="lbl">18. Tutup PU / Nomor BC</span>
                            <span class="pdf-val font-mono">{{ $pgk['tutup_pu_label'] ?? 'BC 1.1' }} · {{ $pgk['nomor_bc11'] ?? '-' }}</span>
                        </td>
                        <td>
                            <span class="lbl">Tanggal BC 1.1</span>
                            <span class="pdf-val font-mono">{{ $pgk['tanggal_bc11'] ?? '-' }}</span>
                        </td>
                        <td>
                            <span class="lbl">Pos / Subpos</span>
                            <span class="pdf-val font-mono">{{ $pgk['pos_bc11'] ?? '-' }} / {{ $pgk['subpos_bc11'] ?? '-' }}</span>
                        </td>
                        <td>
                            <span class="lbl">Kode TPS</span>
                            <span class="pdf-val font-mono uppercase">{{ $pgk['kode_tps'] ?? '-' }}</span>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- DOKUMEN PELENGKAP & DATA NILAI PABEAN (SIDE-BY-SIDE 2 KOLOM) -->
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-2.5">
                <div id="pdf-sec-dokumen_pelengkap"
                     @click="selectChecklist('dokumen_pelengkap', 'transport', 'left', '', 'Dokumen Pelengkap Pabean')"
                     :class="sectionHighlight('dokumen_pelengkap')"
                     class="xl:col-span-6 transition-colors cursor-pointer">
                    <table>
                        <tr>
                            <td colspan="3" class="band">
                                <div class="flex items-center justify-between gap-2">
                                    <span>DOKUMEN PELENGKAP PABEAN (LEMBAR LANJUTAN)</span>
                                    @include('core.partials._pib_peb_margin_ctrl', [
                                        'key' => 'dokumen_pelengkap',
                                        'label' => 'Dokumen Pelengkap Pabean',
                                        'section' => 'transport',
                                        'side' => 'left',
                                    ])
                                </div>
                            </td>
                        </tr>
                        <tr class="bg-slate-100 text-[9.5px]">
                            <th style="width: 18%;" class="text-center">Kode</th>
                            <th>Nomor &amp; Jenis Dokumen</th>
                            <th style="width: 26%;">Tanggal</th>
                        </tr>
                        @forelse($dokRows as $d)
                            <tr>
                                <td class="font-mono font-bold text-center">{{ $d['kode'] }}</td>
                                <td>
                                    <div class="font-mono font-semibold">{{ $d['nomor'] }}</div>
                                    <div class="text-[8.5px] text-slate-500">{{ $d['nama'] }}</div>
                                </td>
                                <td class="font-mono">{{ $d['tanggal'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="text-center text-slate-400 italic py-2">Belum ada dokumen pelengkap tercatat.</td>
                            </tr>
                        @endforelse
                    </table>
                </div>

                <div id="pdf-sec-nilai"
                     @click="selectChecklist('nilai', 'valuation', 'right', '', 'Nilai Pabean, Valuta & Berat')"
                     :class="sectionHighlight('nilai')"
                     class="xl:col-span-6 transition-colors cursor-pointer">
                    <table>
                        <tr>
                            <td colspan="4" class="band">
                                <div class="flex items-center justify-between gap-2">
                                    <span>DATA NILAI PABEAN, VALUTA &amp; BERAT</span>
                                    @include('core.partials._pib_peb_margin_ctrl', [
                                        'key' => 'nilai',
                                        'label' => 'Nilai Pabean, Valuta & Berat',
                                        'section' => 'valuation',
                                        'side' => 'right',
                                    ])
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td style="width: 22%;">
                                <span class="lbl">Valuta</span>
                                <span class="pdf-val font-mono font-bold text-center">{{ $trx['kode_valuta'] ?? 'USD' }}</span>
                            </td>
                            <td style="width: 34%;">
                                <span class="lbl">Kurs NDPBM (Rp)</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['ndbm_kurs'] ?? 0, 2) }}</span>
                            </td>
                            <td style="width: 22%;">
                                <span class="lbl">Incoterm</span>
                                <span class="pdf-val font-mono text-center">{{ $trx['kode_incoterm'] ?? 'FOB' }}</span>
                            </td>
                            <td style="width: 22%;">
                                <span class="lbl">Asuransi</span>
                                <span class="pdf-val font-mono text-center">{{ $trx['kode_asuransi'] ?? 'LN' }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="lbl">Nilai FOB</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['fob'] ?? 0, 2) }}</span>
                            </td>
                            <td>
                                <span class="lbl">Freight</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['freight'] ?? 0, 2) }}</span>
                            </td>
                            <td>
                                <span class="lbl">Biaya Asuransi</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['asuransi'] ?? 0, 2) }}</span>
                            </td>
                            <td>
                                <span class="lbl">VD / Tambahan</span>
                                <span class="pdf-val font-mono text-right">{{ ($hdr['flag_vd'] ?? 'T') === 'Y' ? 'VD: ' . $fmtDec($trx['vd'] ?? 0, 2) : 'Non-VD' }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="lbl">Berat Kotor (Kg)</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['bruto'] ?? 0, 2) }}</span>
                            </td>
                            <td>
                                <span class="lbl">Berat Bersih (Kg)</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['netto'] ?? 0, 2) }}</span>
                            </td>
                            <td>
                                <span class="lbl">16. Jenis Nilai</span>
                                <span class="pdf-val font-mono text-center">{{ $trx['kode_jenis_nilai'] ?? 'NTR' }}</span>
                            </td>
                            <td class="bg-slate-50">
                                <span class="lbl">Nilai Pabean (CIF) / IDR</span>
                                <div class="font-mono font-bold text-[10px]">
                                    <span>{{ $trx['kode_valuta'] ?? 'USD' }} {{ $fmtDec($trx['cif_valuta'] ?? 0, 2) }}</span>
                                    <span class="text-slate-600 block">(&approx; Rp {{ $fmtInt($trx['cif_idr'] ?? 0) }})</span>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- KEMASAN & PETI KEMAS (SIDE-BY-SIDE 2 KOLOM) -->
            <div id="pdf-sec-kemasan_berat"
                 @click="selectChecklist('kemasan_berat', 'transport', 'left', '', 'Kemasan & Peti Kemas')"
                 :class="sectionHighlight('kemasan_berat')"
                 class="transition-colors cursor-pointer">
                <div class="grid grid-cols-1 xl:grid-cols-12 gap-2.5">
                    <div class="xl:col-span-6">
                        <table>
                            <tr>
                                <td colspan="3" class="band">
                                    <div class="flex items-center justify-between gap-2">
                                        <span>KEMASAN</span>
                                        @include('core.partials._pib_peb_margin_ctrl', [
                                            'key' => 'kemasan_berat',
                                            'label' => 'Kemasan & Peti Kemas',
                                            'section' => 'transport',
                                            'side' => 'left',
                                        ])
                                    </div>
                                </td>
                            </tr>
                            <tr class="bg-slate-100 text-[9.5px]">
                                <th style="width: 24%;" class="text-right">Jumlah</th>
                                <th style="width: 24%;" class="text-center">Jenis</th>
                                <th>Merek Kemasan</th>
                            </tr>
                            @foreach($kemRows as $kRow)
                                <tr>
                                    <td class="font-mono text-right">{{ $fmtInt($kRow['jumlah'] ?? 0) }}</td>
                                    <td class="font-mono text-center font-semibold">{{ $kRow['jenis'] ?? 'CT' }}</td>
                                    <td>{{ $kRow['merk'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>

                    <div class="xl:col-span-6">
                        <table>
                            <tr>
                                <td colspan="3" class="band">PETI KEMAS / KONTAINER ({{ count($konRows) }})</td>
                            </tr>
                            <tr class="bg-slate-100 text-[9.5px]">
                                <th>Nomor Kontainer</th>
                                <th style="width: 24%;" class="text-center">Ukuran</th>
                                <th style="width: 24%;" class="text-center">Tipe</th>
                            </tr>
                            @forelse($konRows as $cRow)
                                <tr>
                                    <td class="font-mono font-semibold uppercase">{{ $cRow['nomor'] }}</td>
                                    <td class="font-mono text-center">{{ $cRow['ukuran'] }}</td>
                                    <td class="font-mono text-center">{{ $cRow['tipe'] }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-slate-400 italic py-2">Tidak ada kontainer (LCL / Bulk).</td>
                                </tr>
                            @endforelse
                        </table>
                    </div>
                </div>
            </div>

            <!-- RINCIAN BARANG IMPOR (12 KOLOM + KOLOM CEK INLINE) -->
            <div id="pdf-page-items-0">
                <table>
                    <tr>
                        <td colspan="13" class="band">RINCIAN BARANG IMPOR ({{ count($brgRows) }} POS)</td>
                    </tr>
                    <tr class="bg-slate-100 text-[9.5px]">
                        <th style="width: 26px;" class="text-center">No</th>
                        <th style="width: 74px;">Pos Tarif HS</th>
                        <th>32. Uraian Jenis Barang, Merek, Tipe</th>
                        <th style="width: 135px;">33. Keterangan (Form E / Fasilitas)</th>
                        <th style="width: 34px;" class="text-center">Asal</th>
                        <th style="width: 48px;" class="text-right">Qty</th>
                        <th style="width: 38px;" class="text-center">Sat</th>
                        <th style="width: 54px;" class="text-right">Netto (Kg)</th>
                        <th style="width: 68px;" class="text-right">CIF / FOB</th>
                        <th style="width: 50px;" class="text-right">BM%</th>
                        <th style="width: 50px;" class="text-right">PPN%</th>
                        <th style="width: 50px;" class="text-right">PPh%</th>
                        <th style="width: 60px;" class="text-center">Cek</th>
                    </tr>
                    @forelse($brgRows as $idx => $item)
                        @php
                            $itemKey = $item['checklist_key'];
                            $itemTitle = 'Barang ' . ($idx + 1) . ' - ' . Str::limit($item['uraian'], 28);
                        @endphp
                        <tr id="pdf-sec-{{ $itemKey }}"
                            @click="selectChecklist('{{ $itemKey }}', 'items', 'right', '{{ $item['shipment_item_id'] }}', '{{ addslashes($itemTitle) }}')"
                            :class="sectionHighlight('{{ $itemKey }}')"
                            class="transition-colors cursor-pointer">
                            <td class="text-center font-mono font-bold">{{ $idx + 1 }}</td>
                            <td class="font-mono font-semibold">{{ $item['hs_code'] }}</td>
                            <td>
                                <div class="font-semibold">{{ $item['uraian'] }}</div>
                                <div class="text-[9px] text-slate-600 mt-0.5">
                                    Merek: {{ $item['merk'] ?: '-' }} · Tipe: {{ $item['tipe'] ?: '-' }}
                                    @if(($item['spesifikasi'] ?? '') !== '' && $item['spesifikasi'] !== '-')
                                        · Spek: {{ $item['spesifikasi'] }}
                                    @endif
                                </div>
                                @if(!empty($item['linked_docs']))
                                    <div class="text-[8.5px] font-mono text-sky-800 mt-0.5 leading-tight">
                                        <strong>Lampiran Izin / Dok. Barang:</strong>
                                        @foreach($item['linked_docs'] as $idoc)
                                            [{{ $idoc['kode'] }}] {{ $idoc['nomor'] }}@if(!$loop->last), @endif
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="font-mono text-[9px] leading-tight whitespace-pre-line">{{ $item['keterangan_fasilitas'] ?: '-' }}</td>
                            <td class="font-mono uppercase text-center">{{ $item['negara_asal'] }}</td>
                            <td class="font-mono text-right">{{ $fmtDec($item['jumlah'], 2) }}</td>
                            <td class="font-mono uppercase text-center">{{ $item['satuan'] }}</td>
                            <td class="font-mono text-right">{{ $fmtDec($item['netto'], 2) }}</td>
                            <td class="font-mono text-right font-semibold">{{ $fmtDec($item['fob'], 2) }}</td>
                            <td class="font-mono text-right">
                                <div>{{ $fmtDec($item['tarif_bm'], 1) }}%</div>
                                <div class="text-[8.5px] text-slate-500">{{ $item['fasilitas_bm_label'] }}</div>
                            </td>
                            <td class="font-mono text-right">
                                <div>{{ $fmtDec($item['tarif_ppn'], 1) }}%</div>
                                <div class="text-[8.5px] text-slate-500">{{ $item['fasilitas_ppn_label'] }}</div>
                            </td>
                            <td class="font-mono text-right">
                                <div>{{ $fmtDec($item['tarif_pph'], 1) }}%</div>
                                <div class="text-[8.5px] text-slate-500">{{ $item['fasilitas_pph_label'] }}</div>
                            </td>
                            <td class="text-center align-middle" style="padding: 3px 4px;">
                                @include('core.partials._pib_peb_margin_ctrl', [
                                    'key' => $itemKey,
                                    'label' => $itemTitle,
                                    'section' => 'items',
                                    'side' => 'right',
                                    'itemId' => $item['shipment_item_id'],
                                ])
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="13" class="text-center text-slate-400 italic py-4">Data barang impor belum tersedia di sistem.</td>
                        </tr>
                    @endforelse
                </table>
            </div>

            <!-- DATA PUNGUTAN (BM & PDRI - RUPIAH, 6 BUCKET IDENTIK DENGAN /bc-20/{id}/edit) -->
            <div id="pdf-sec-pungutan"
                 @click="selectChecklist('pungutan', 'summary', 'left', '', 'Data Pungutan (BM & PDRI)')"
                 :class="sectionHighlight('pungutan')"
                 class="transition-colors cursor-pointer">
                <table>
                    <tr>
                        <td colspan="7" class="band">
                            <div class="flex items-center justify-between gap-2">
                                <span>DATA PUNGUTAN IMPOR (37–44) — BM &amp; PDRI (RUPIAH)</span>
                                @include('core.partials._pib_peb_margin_ctrl', [
                                    'key' => 'pungutan',
                                    'label' => 'Data Pungutan (BM & PDRI)',
                                    'section' => 'summary',
                                    'side' => 'left',
                                ])
                            </div>
                        </td>
                    </tr>
                    <tr class="bg-slate-100 text-[9.5px]">
                        <th>Jenis Pungutan</th>
                        <th class="text-right">Dibayar</th>
                        <th class="text-right">Ditanggung Pem.</th>
                        <th class="text-right">Ditunda</th>
                        <th class="text-right">Tidak Dipungut</th>
                        <th class="text-right">Dibebaskan</th>
                        <th class="text-right">Sudah Dilunasi</th>
                    </tr>
                    <tr>
                        <td class="font-bold">BM (Bea Masuk)</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['BM']['dibayar'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['BM']['ditanggung_pemerintah'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['BM']['ditunda'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['BM']['tidak_dipungut'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['BM']['dibebaskan'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['BM']['sudah_dilunasi'] ?? 0) }}</td>
                    </tr>
                    <tr>
                        <td class="font-bold">PPN Impor</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPN']['dibayar'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPN']['ditanggung_pemerintah'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPN']['ditunda'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPN']['tidak_dipungut'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPN']['dibebaskan'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPN']['sudah_dilunasi'] ?? 0) }}</td>
                    </tr>
                    <tr>
                        <td class="font-bold">PPh Pasal 22</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPH']['dibayar'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPH']['ditanggung_pemerintah'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPH']['ditunda'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPH']['tidak_dipungut'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPH']['dibebaskan'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['PPH']['sudah_dilunasi'] ?? 0) }}</td>
                    </tr>
                    <tr class="bg-slate-100 font-bold">
                        <td>TOTAL PUNGUTAN</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['TOTAL']['dibayar'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['TOTAL']['ditanggung_pemerintah'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['TOTAL']['ditunda'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['TOTAL']['tidak_dipungut'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['TOTAL']['dibebaskan'] ?? 0) }}</td>
                        <td class="text-right font-mono">{{ $fmtInt($png['TOTAL']['sudah_dilunasi'] ?? 0) }}</td>
                    </tr>
                </table>
            </div>

            <!-- E. PERNYATAAN & PENGESAHAN PEMBERITAHU -->
            <div id="pdf-sec-pernyataan"
                 @click="selectChecklist('pernyataan', 'summary', 'right', '', 'E. Pernyataan & Pengesahan')"
                 :class="sectionHighlight('pernyataan')"
                 class="transition-colors cursor-pointer">
                <table>
                    <tr>
                        <td colspan="4" class="band">
                            <div class="flex items-center justify-between gap-2">
                                <span>E. PERNYATAAN &amp; PENGESAHAN PEMBERITAHU</span>
                                @include('core.partials._pib_peb_margin_ctrl', [
                                    'key' => 'pernyataan',
                                    'label' => 'E. Pernyataan & Pengesahan',
                                    'section' => 'summary',
                                    'side' => 'right',
                                ])
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td style="width: 25%;">
                            <span class="lbl">Kota</span>
                            <span class="pdf-val uppercase">{{ $ttd['kota_ttd'] ?? 'JAKARTA' }}</span>
                        </td>
                        <td style="width: 20%;">
                            <span class="lbl">Tanggal TTD</span>
                            <span class="pdf-val font-mono">{{ $ttd['tanggal_ttd'] ?? '-' }}</span>
                        </td>
                        <td style="width: 30%;">
                            <span class="lbl">Nama Penandatangan</span>
                            <span class="pdf-val font-bold uppercase">{{ $ttd['nama_ttd'] ?? '-' }}</span>
                        </td>
                        <td style="width: 25%;">
                            <span class="lbl">Jabatan</span>
                            <span class="pdf-val uppercase">{{ $ttd['jabatan_ttd'] ?? '-' }}</span>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Anchor Lampiran (Sinkron dengan Checklist Lampiran) -->
            <div id="pdf-sec-lampiran"
                 @click="selectChecklist('lampiran', 'summary', 'right', '', 'Daftar dokumen lampiran')"
                 :class="sectionHighlight('lampiran')"
                 class="transition-colors cursor-pointer">
                <div class="flex justify-between items-center gap-2 text-[10px] text-slate-500 border-t border-slate-200 pt-2">
                    <span>Total Dokumen Lampiran Tercatat: <strong>{{ count($dokRows) }} dokumen</strong></span>
                    <div class="flex items-center gap-2">
                        <span>BC 2.0 - CEISA 4.0 DJBC</span>
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'lampiran',
                            'label' => 'Daftar dokumen lampiran',
                            'section' => 'summary',
                            'side' => 'right',
                        ])
                    </div>
                </div>
            </div>
        </div>
    @else
        {{-- ======================================================================= --}}
        {{-- PREVIEW BC 3.0 (PEB) — 100% SELARAS DENGAN /bc-30/{id}/edit             --}}
        {{-- ======================================================================= --}}
        <div class="space-y-2.5">
            <!-- Header Official DJBC PEB + Skema PEB Aktif + Jenis Ekspor & Flag -->
            <div id="pdf-sec-kantor_jenis"
                 @click="selectChecklist('kantor_jenis', 'header', 'right', '', 'Header, Skema & Jenis Ekspor')"
                 :class="sectionHighlight('kantor_jenis')"
                 class="transition-colors cursor-pointer space-y-2.5 rounded-xs">

                <div class="flex items-start justify-between border border-black p-2.5 bg-slate-50/70">
                    <div class="text-[10px] font-bold leading-tight">
                        <div>KEMENTERIAN KEUANGAN REPUBLIK INDONESIA</div>
                        <div>DIREKTORAT JENDERAL BEA DAN CUKAI</div>
                    </div>
                    <div class="text-center flex-1 px-2">
                        <div class="text-sm font-semibold tracking-wide uppercase">PEMBERITAHUAN EKSPOR BARANG (PEB) - BC 3.0</div>
                        <div class="text-[10px] text-slate-600 font-mono">
                            Nomor Pengajuan: <strong>{{ $nomorAju }}</strong>
                            @if($nomorDaftar !== '-')
                                &nbsp;|&nbsp; Nopen/NPE: <strong>{{ $nomorDaftar }}</strong> ({{ $tanggalDaftar }})
                            @endif
                        </div>
                    </div>
                    <div class="text-right font-semibold text-sm font-mono border border-black px-2 py-0.5 bg-white">
                        BC 3.0
                    </div>
                </div>

                <!-- Skema PEB Aktif -->
                <div class="border border-sky-300 bg-sky-50/70 px-2.5 py-1.5 text-[10px] flex flex-wrap items-center justify-between gap-2">
                    <div class="font-bold text-sky-900">
                        Skema PEB Aktif:
                        <span class="font-normal text-sky-800">{{ $skemaSummary }}</span>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        @if($detectedSchemaLabel !== '')
                            <div class="text-[9.5px] text-sky-700 font-medium">{{ $detectedSchemaLabel }}</div>
                        @endif
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'kantor_jenis',
                            'label' => 'Header, Skema & Jenis Ekspor',
                            'section' => 'header',
                            'side' => 'right',
                        ])
                    </div>
                </div>

                <!-- Baris Header Kantor & Jenis Ekspor + 3 Flag -->
                <table>
                    <tr>
                        <td style="width: 32%;">
                            <span class="lbl">Kantor Pabean Pemuatan</span>
                            <span class="pdf-val font-semibold">{{ $hdr['kantor_label'] ?? '-' }}</span>
                        </td>
                        <td style="width: 17%;">
                            <span class="lbl">Jenis Ekspor</span>
                            <span class="pdf-val">{{ $hdr['jenis_ekspor_label'] ?? '1 - Ekspor Biasa' }}</span>
                        </td>
                        <td style="width: 17%;">
                            <span class="lbl">Kategori Ekspor</span>
                            <span class="pdf-val">{{ $hdr['kategori_ekspor_label'] ?? '1 - Umum' }}</span>
                        </td>
                        <td style="width: 17%;">
                            <span class="lbl">Cara Dagang</span>
                            <span class="pdf-val">{{ $hdr['cara_dagang_label'] ?? '1 - Biasa / Normal' }}</span>
                        </td>
                        <td style="width: 17%;">
                            <span class="lbl">Cara Bayar</span>
                            <span class="pdf-val">{{ $hdr['cara_bayar_label'] ?? '-' }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="5" style="padding: 3px 6px; background: #f8fafc;">
                            <div class="grid grid-cols-3 gap-2">
                                <div>
                                    <span class="lbl">Flag Curah</span>
                                    <span class="pdf-val">{{ $hdr['flag_curah_label'] ?? '2 - Tidak (Non-Curah)' }}</span>
                                </div>
                                <div>
                                    <span class="lbl">Flag Migas</span>
                                    <span class="pdf-val">{{ $hdr['flag_migas_label'] ?? '2 - Tidak (Non-Migas)' }}</span>
                                </div>
                                <div>
                                    <span class="lbl">Flag Barang Kiriman</span>
                                    <span class="pdf-val">{{ $hdr['flag_barkir_label'] ?? 'T - Tidak (Ekspor Reguler)' }}</span>
                                </div>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- A. IDENTITAS EKSPORTIR, PEMILIK, PPJK & PENERIMA / PEMBELI -->
            <table>
                <tr>
                    <td colspan="2" class="band">A. IDENTITAS EKSPORTIR, PEMILIK, PPJK &amp; PENERIMA / PEMBELI</td>
                </tr>
                <tr>
                    <td id="pdf-sec-eksportir"
                        @click="selectChecklist('eksportir', 'parties', 'left', '', '1. Eksportir & 3. Pemilik')"
                        :class="sectionHighlight('eksportir')"
                        style="width: 50%;"
                        class="transition-colors cursor-pointer">
                        <div class="space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <div class="font-bold text-[10px]">1. EKSPORTIR</div>
                                @include('core.partials._pib_peb_margin_ctrl', [
                                    'key' => 'eksportir',
                                    'label' => '1. Eksportir & 3. Pemilik',
                                    'section' => 'parties',
                                    'side' => 'left',
                                ])
                            </div>
                            <div class="grid grid-cols-2 gap-1.5">
                                <div>
                                    <span class="lbl">NPWP / Identitas</span>
                                    <span class="pdf-val font-mono">{{ $ent['eksportir_npwp'] ?? '-' }}</span>
                                </div>
                                <div>
                                    <span class="lbl">NIB</span>
                                    <span class="pdf-val font-mono">{{ $ent['eksportir_nib'] ?? '-' }}</span>
                                </div>
                            </div>
                            <div>
                                <span class="lbl">Nama Eksportir</span>
                                <span class="pdf-val font-semibold uppercase">{{ $ent['eksportir_nama'] ?? '-' }}</span>
                            </div>
                            <div>
                                <span class="lbl">Alamat Eksportir</span>
                                <span class="pdf-val">{{ $ent['eksportir_alamat'] ?? '-' }}</span>
                            </div>
                        </div>
                    </td>
                    <td id="pdf-sec-pembeli"
                        @click="selectChecklist('pembeli', 'parties', 'right', '', '2. Penerima / Buyer & 4. PPJK')"
                        :class="sectionHighlight('pembeli')"
                        style="width: 50%;"
                        class="transition-colors cursor-pointer">
                        <div class="space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <div class="font-bold text-[10px]">2. PENERIMA / BUYER LUAR NEGERI</div>
                                @include('core.partials._pib_peb_margin_ctrl', [
                                    'key' => 'pembeli',
                                    'label' => '2. Penerima / Buyer & 4. PPJK',
                                    'section' => 'parties',
                                    'side' => 'right',
                                ])
                            </div>
                            <div class="grid grid-cols-12 gap-1.5">
                                <div class="col-span-9">
                                    <span class="lbl">Nama Buyer</span>
                                    <span class="pdf-val font-semibold uppercase">{{ $ent['buyer_nama'] ?? '-' }}</span>
                                </div>
                                <div class="col-span-3">
                                    <span class="lbl">Negara (ISO)</span>
                                    <span class="pdf-val font-mono uppercase text-center">{{ $ent['buyer_negara'] ?? '-' }}</span>
                                </div>
                            </div>
                            <div>
                                <span class="lbl">Alamat Buyer</span>
                                <span class="pdf-val">{{ $ent['buyer_alamat'] ?? '-' }}</span>
                            </div>
                        </div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="space-y-1">
                            <div class="font-bold text-[10px]">3. PEMILIK BARANG</div>
                            <div class="grid grid-cols-2 gap-1.5">
                                <div>
                                    <span class="lbl">NPWP Pemilik</span>
                                    <span class="pdf-val font-mono">{{ $ent['pemilik_npwp'] ?? '-' }}</span>
                                </div>
                                <div>
                                    <span class="lbl">Nama Pemilik</span>
                                    <span class="pdf-val uppercase">{{ $ent['pemilik_nama'] ?? '-' }}</span>
                                </div>
                            </div>
                            <div>
                                <span class="lbl">Alamat Pemilik</span>
                                <span class="pdf-val">{{ $ent['pemilik_alamat'] ?? '-' }}</span>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="space-y-1">
                            <div class="font-bold text-[10px]">4. PPJK (JIKA DIKUASAKAN)</div>
                            <div class="grid grid-cols-2 gap-1.5">
                                <div>
                                    <span class="lbl">NPWP PPJK</span>
                                    <span class="pdf-val font-mono">{{ $ent['ppjk_npwp'] ?? '-' }}</span>
                                </div>
                                <div>
                                    <span class="lbl">Nama PPJK</span>
                                    <span class="pdf-val uppercase">{{ $ent['ppjk_nama'] ?? '-' }}</span>
                                </div>
                            </div>
                            <div>
                                <span class="lbl">Alamat PPJK</span>
                                <span class="pdf-val">{{ $ent['ppjk_alamat'] ?? '-' }}</span>
                            </div>
                        </div>
                    </td>
                </tr>
            </table>

            <!-- B. PENGANGKUTAN, PELABUHAN & KESIAPAN BARANG (PKB) -->
            <div id="pdf-sec-pengangkutan"
                 @click="selectChecklist('pengangkutan', 'transport', 'right', '', 'B. Pengangkutan, Pelabuhan & PKB')"
                 :class="sectionHighlight('pengangkutan')"
                 class="transition-colors cursor-pointer">
                <table>
                    <tr>
                        <td colspan="4" class="band">
                            <div class="flex items-center justify-between gap-2">
                                <span>B. PENGANGKUTAN, PELABUHAN &amp; KESIAPAN BARANG (PKB)</span>
                                @include('core.partials._pib_peb_margin_ctrl', [
                                    'key' => 'pengangkutan',
                                    'label' => 'B. Pengangkutan, Pelabuhan & PKB',
                                    'section' => 'transport',
                                    'side' => 'right',
                                ])
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td style="width: 22%;">
                            <span class="lbl">Cara Pengangkutan</span>
                            <span class="pdf-val">{{ $pgk['cara_angkut_label'] ?? '1 - LAUT' }}</span>
                        </td>
                        <td style="width: 34%;">
                            <span class="lbl">Nama Sarana Pengangkut</span>
                            <span class="pdf-val font-bold uppercase">{{ $pgk['nama_sarana_pengangkut'] ?? '-' }}</span>
                        </td>
                        <td style="width: 24%;">
                            <span class="lbl">Nomor Voyage / Flight</span>
                            <span class="pdf-val font-mono uppercase">{{ $pgk['nomor_voyage'] ?? '-' }}</span>
                        </td>
                        <td style="width: 20%;">
                            <span class="lbl">Bendera (ISO-2)</span>
                            <span class="pdf-val font-mono uppercase text-center">{{ $pgk['bendera_kapal'] ?? '-' }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <span class="lbl">Tanggal Ekspor (ETD)</span>
                            <span class="pdf-val font-mono">{{ $pgk['tanggal_ekspor'] ?? '-' }}</span>
                        </td>
                        <td>
                            <span class="lbl">Pelabuhan Muat Asal</span>
                            <span class="pdf-val font-mono uppercase">{{ $pgk['pelabuhan_muat_label'] ?? '-' }}</span>
                        </td>
                        <td>
                            <span class="lbl">Pelabuhan Ekspor</span>
                            <span class="pdf-val font-mono uppercase">{{ $pgk['pelabuhan_ekspor_label'] ?? '-' }}</span>
                        </td>
                        <td>
                            <span class="lbl">Pelabuhan Tujuan LN</span>
                            <span class="pdf-val font-mono uppercase">{{ $pgk['pelabuhan_bongkar_label'] ?? '-' }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <span class="lbl">Kode TPS / CY Muat</span>
                            <span class="pdf-val font-mono uppercase">{{ $pgk['kode_tps'] ?? '-' }}</span>
                        </td>
                        <td>
                            <span class="lbl">Lokasi Siap Periksa (PKB)</span>
                            <span class="pdf-val">{{ $ksp['lokasi_siap_periksa'] ?? '-' }}</span>
                        </td>
                        <td>
                            <span class="lbl">Tanggal Periksa (PKB)</span>
                            <span class="pdf-val font-mono">{{ $ksp['tanggal_periksa'] ?? '-' }}</span>
                        </td>
                        <td>
                            <span class="lbl">PIC / Telp PKB</span>
                            <span class="pdf-val">{{ $ksp['pic_pembuat'] ?? '-' }} · {{ $ksp['telepon_pembuat'] ?? '-' }}</span>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- C. DOKUMEN PELENGKAP EKSPOR & D. DATA TRANSAKSI EKSPOR / BANK DEVISA (DHE) -->
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-2.5">
                <div id="pdf-sec-dokumen_pelengkap"
                     @click="selectChecklist('dokumen_pelengkap', 'transport', 'left', '', 'C. Dokumen Pelengkap Ekspor')"
                     :class="sectionHighlight('dokumen_pelengkap')"
                     class="xl:col-span-6 transition-colors cursor-pointer">
                    <table>
                        <tr>
                            <td colspan="3" class="band">
                                <div class="flex items-center justify-between gap-2">
                                    <span>C. DOKUMEN PELENGKAP EKSPOR</span>
                                    @include('core.partials._pib_peb_margin_ctrl', [
                                        'key' => 'dokumen_pelengkap',
                                        'label' => 'C. Dokumen Pelengkap Ekspor',
                                        'section' => 'transport',
                                        'side' => 'left',
                                    ])
                                </div>
                            </td>
                        </tr>
                        <tr class="bg-slate-100 text-[9.5px]">
                            <th style="width: 18%;" class="text-center">Kode</th>
                            <th>Nomor &amp; Jenis Dokumen</th>
                            <th style="width: 26%;">Tanggal</th>
                        </tr>
                        @forelse($dokRows as $d)
                            <tr>
                                <td class="font-mono font-bold text-center">{{ $d['kode'] }}</td>
                                <td>
                                    <div class="font-mono font-semibold">{{ $d['nomor'] }}</div>
                                    <div class="text-[8.5px] text-slate-500">{{ $d['nama'] }}</div>
                                </td>
                                <td class="font-mono">{{ $d['tanggal'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="text-center text-slate-400 italic py-2">Belum ada dokumen pelengkap ekspor.</td>
                            </tr>
                        @endforelse
                    </table>
                </div>

                <div id="pdf-sec-nilai"
                     @click="selectChecklist('nilai', 'valuation', 'right', '', 'D. Transaksi Ekspor & Bank DHE')"
                     :class="sectionHighlight('nilai')"
                     class="xl:col-span-6 transition-colors cursor-pointer">
                    <table>
                        <tr>
                            <td colspan="4" class="band">
                                <div class="flex items-center justify-between gap-2">
                                    <span>D. DATA TRANSAKSI EKSPOR &amp; BANK DEVISA (DHE)</span>
                                    @include('core.partials._pib_peb_margin_ctrl', [
                                        'key' => 'nilai',
                                        'label' => 'D. Transaksi Ekspor & Bank DHE',
                                        'section' => 'valuation',
                                        'side' => 'right',
                                    ])
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td style="width: 20%;">
                                <span class="lbl">Valuta</span>
                                <span class="pdf-val font-mono font-bold text-center">{{ $trx['kode_valuta'] ?? 'USD' }}</span>
                            </td>
                            <td style="width: 30%;">
                                <span class="lbl">Kurs NDPBM (Rp)</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['ndbm_kurs'] ?? 0, 2) }}</span>
                            </td>
                            <td style="width: 20%;">
                                <span class="lbl">Incoterm</span>
                                <span class="pdf-val font-mono text-center">{{ $trx['kode_incoterm'] ?? 'FOB' }}</span>
                            </td>
                            <td style="width: 30%;">
                                <span class="lbl">Nilai FOB Ekspor</span>
                                <span class="pdf-val font-mono font-bold text-right">{{ $fmtDec($trx['fob'] ?? 0, 2) }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="lbl">Freight</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['freight'] ?? 0, 2) }}</span>
                            </td>
                            <td>
                                <span class="lbl">Asuransi</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['asuransi'] ?? 0, 2) }}</span>
                            </td>
                            <td>
                                <span class="lbl">Kode Bank DHE</span>
                                <span class="pdf-val font-mono text-center">{{ $trx['bank_kode'] ?? '-' }}</span>
                            </td>
                            <td>
                                <span class="lbl">Nama Bank Devisa</span>
                                <span class="pdf-val">{{ $trx['bank_nama'] ?? '-' }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="lbl">Berat Bruto (Kg)</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['bruto'] ?? 0, 2) }}</span>
                            </td>
                            <td>
                                <span class="lbl">Berat Netto (Kg)</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['netto'] ?? 0, 2) }}</span>
                            </td>
                            <td>
                                <span class="lbl">Nilai Jasa Maklon</span>
                                <span class="pdf-val font-mono text-right">{{ $fmtDec($trx['nilai_maklon'] ?? 0, 2) }}</span>
                            </td>
                            <td class="bg-slate-50">
                                <span class="lbl">Total FOB (IDR) / Estimasi BK</span>
                                <div class="font-mono font-bold text-[10px]">
                                    <span>Rp {{ $fmtInt($trx['fob_idr'] ?? 0) }}</span>
                                    <span class="text-slate-600 block">Bea Keluar (BK): Rp {{ $fmtInt($trx['total_bk'] ?? 0) }}</span>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- KEMASAN EKSPOR & PETI KEMAS / KONTAINER -->
            <div id="pdf-sec-kemasan_berat"
                 @click="selectChecklist('kemasan_berat', 'transport', 'left', '', 'Kemasan & Peti Kemas')"
                 :class="sectionHighlight('kemasan_berat')"
                 class="transition-colors cursor-pointer">
                <div class="grid grid-cols-1 xl:grid-cols-12 gap-2.5">
                    <div class="xl:col-span-6">
                        <table>
                            <tr>
                                <td colspan="3" class="band">
                                    <div class="flex items-center justify-between gap-2">
                                        <span>KEMASAN EKSPOR</span>
                                        @include('core.partials._pib_peb_margin_ctrl', [
                                            'key' => 'kemasan_berat',
                                            'label' => 'Kemasan & Peti Kemas',
                                            'section' => 'transport',
                                            'side' => 'left',
                                        ])
                                    </div>
                                </td>
                            </tr>
                            <tr class="bg-slate-100 text-[9.5px]">
                                <th style="width: 24%;" class="text-right">Jumlah</th>
                                <th style="width: 24%;" class="text-center">Jenis</th>
                                <th>Merek Kemasan</th>
                            </tr>
                            @foreach($kemRows as $kRow)
                                <tr>
                                    <td class="font-mono text-right">{{ $fmtInt($kRow['jumlah'] ?? 0) }}</td>
                                    <td class="font-mono text-center font-semibold">{{ $kRow['jenis'] ?? 'PK' }}</td>
                                    <td>{{ $kRow['merk'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>

                    <div class="xl:col-span-6">
                        <table>
                            <tr>
                                <td colspan="3" class="band">PETI KEMAS / KONTAINER ({{ count($konRows) }})</td>
                            </tr>
                            <tr class="bg-slate-100 text-[9.5px]">
                                <th>Nomor Kontainer</th>
                                <th style="width: 24%;" class="text-center">Ukuran</th>
                                <th style="width: 24%;" class="text-center">Jenis</th>
                            </tr>
                            @forelse($konRows as $cRow)
                                <tr>
                                    <td class="font-mono font-semibold uppercase">{{ $cRow['nomor'] }}</td>
                                    <td class="font-mono text-center">{{ $cRow['ukuran'] }}</td>
                                    <td class="font-mono text-center">{{ $cRow['jenis'] }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-slate-400 italic py-2">Tidak ada kontainer (LCL / Curah).</td>
                                </tr>
                            @endforelse
                        </table>
                    </div>
                </div>
            </div>

            <!-- E. RINCIAN BARANG EKSPOR (8 KOLOM + KOLOM CEK INLINE) -->
            <div id="pdf-page-items-0">
                <table>
                    <tr>
                        <td colspan="9" class="band">E. RINCIAN BARANG EKSPOR ({{ count($brgRows) }} POS)</td>
                    </tr>
                    <tr class="bg-slate-100 text-[9.5px]">
                        <th style="width: 28px;" class="text-center">No</th>
                        <th style="width: 84px;">Pos Tarif HS</th>
                        <th>Uraian Barang, Merek, Tipe</th>
                        <th style="width: 58px;" class="text-right">Qty</th>
                        <th style="width: 44px;" class="text-center">Sat</th>
                        <th style="width: 64px;" class="text-right">Netto (Kg)</th>
                        <th style="width: 82px;" class="text-right">Nilai FOB ({{ $trx['kode_valuta'] ?? 'USD' }})</th>
                        <th style="width: 82px;" class="text-right">BK % / Lartas</th>
                        <th style="width: 60px;" class="text-center">Cek</th>
                    </tr>
                    @forelse($brgRows as $idx => $item)
                        @php
                            $pebItemKey = $item['checklist_key'];
                            $pebItemTitle = 'Barang ' . ($idx + 1) . ' - ' . Str::limit($item['uraian'], 28);
                        @endphp
                        <tr id="pdf-sec-{{ $pebItemKey }}"
                            @click="selectChecklist('{{ $pebItemKey }}', 'items', 'right', '{{ $item['shipment_item_id'] }}', '{{ addslashes($pebItemTitle) }}')"
                            :class="sectionHighlight('{{ $pebItemKey }}')"
                            class="transition-colors cursor-pointer">
                            <td class="text-center font-mono font-bold">{{ $idx + 1 }}</td>
                            <td class="font-mono font-semibold">{{ $item['hs_code'] }}</td>
                            <td>
                                <div class="font-semibold">{{ $item['uraian'] }}</div>
                                <div class="text-[9px] text-slate-600 mt-0.5">
                                    Merek: {{ $item['merk'] ?: '-' }} · Tipe: {{ $item['tipe'] ?: '-' }}
                                    @if(($item['spesifikasi'] ?? '') !== '' && $item['spesifikasi'] !== '-')
                                        · Spek: {{ $item['spesifikasi'] }}
                                    @endif
                                </div>
                                @if(!empty($item['linked_docs']))
                                    <div class="text-[8.5px] font-mono text-sky-800 mt-0.5 leading-tight">
                                        <strong>Lampiran Izin / Dok. Barang:</strong>
                                        @foreach($item['linked_docs'] as $idoc)
                                            [{{ $idoc['kode'] }}] {{ $idoc['nomor'] }}@if(!$loop->last), @endif
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="font-mono text-right">{{ $fmtDec($item['jumlah'], 2) }}</td>
                            <td class="font-mono uppercase text-center">{{ $item['satuan'] }}</td>
                            <td class="font-mono text-right">{{ $fmtDec($item['netto'], 2) }}</td>
                            <td class="font-mono text-right font-semibold">{{ $fmtDec($item['fob'], 2) }}</td>
                            <td class="font-mono text-right">
                                <div>BK {{ $fmtDec($item['tarif_bk'], 1) }}%</div>
                                @if((float) ($item['nilai_dana_sawit'] ?? 0) > 0)
                                    <div class="text-[8.5px] text-slate-600">Sawit: {{ $fmtDec($item['nilai_dana_sawit'], 2) }}</div>
                                @endif
                                <div class="text-[8.5px] {{ ($item['pernyataan_lartas'] ?? 'T') === 'Y' ? 'text-amber-700 font-bold' : 'text-slate-500' }}">
                                    {{ ($item['pernyataan_lartas'] ?? 'T') === 'Y' ? 'Wajib Lartas' : 'Non-Lartas' }}
                                </div>
                            </td>
                            <td class="text-center align-middle" style="padding: 3px 4px;">
                                @include('core.partials._pib_peb_margin_ctrl', [
                                    'key' => $pebItemKey,
                                    'label' => $pebItemTitle,
                                    'section' => 'items',
                                    'side' => 'right',
                                    'itemId' => $item['shipment_item_id'],
                                ])
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-slate-400 italic py-4">Belum ada rincian barang ekspor.</td>
                        </tr>
                    @endforelse
                </table>
            </div>

            <!-- F. TANDA TANGAN & PERNYATAAN EKSPORTIR -->
            <div id="pdf-sec-pungutan"
                 @click="selectChecklist('pungutan', 'summary', 'left', '', 'F. Pernyataan & Bea Keluar')"
                 :class="sectionHighlight('pungutan')"
                 class="transition-colors cursor-pointer">
                <table>
                    <tr>
                        <td colspan="4" class="band">
                            <div class="flex items-center justify-between gap-2">
                                <span>F. TANDA TANGAN &amp; PERNYATAAN EKSPORTIR</span>
                                @include('core.partials._pib_peb_margin_ctrl', [
                                    'key' => 'pungutan',
                                    'label' => 'F. Pernyataan & Bea Keluar',
                                    'section' => 'summary',
                                    'side' => 'left',
                                ])
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td style="width: 25%;">
                            <span class="lbl">Kota</span>
                            <span class="pdf-val uppercase">{{ $ttd['kota_ttd'] ?? 'JAKARTA' }}</span>
                        </td>
                        <td style="width: 20%;">
                            <span class="lbl">Tanggal TTD</span>
                            <span class="pdf-val font-mono">{{ $ttd['tanggal_ttd'] ?? '-' }}</span>
                        </td>
                        <td style="width: 30%;">
                            <span class="lbl">Nama Penandatangan</span>
                            <span class="pdf-val font-bold uppercase">{{ $ttd['nama_ttd'] ?? '-' }}</span>
                        </td>
                        <td style="width: 25%;">
                            <span class="lbl">Jabatan</span>
                            <span class="pdf-val uppercase">{{ $ttd['jabatan_ttd'] ?? '-' }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="4" class="bg-slate-50 text-[10px]">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span>Dengan ini menyatakan bahwa seluruh keterangan dalam PEB (BC 3.0) ini adalah benar dan sah.</span>
                                <span class="font-mono font-bold">
                                    Bea Keluar (BK): Rp {{ $fmtInt($trx['total_bk'] ?? 0) }}
                                    @if((float) ($trx['total_dana_sawit'] ?? 0) > 0)
                                        · Pungutan Sawit: {{ $fmtDec($trx['total_dana_sawit'], 2) }}
                                    @endif
                                </span>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Anchor Lampiran -->
            <div id="pdf-sec-lampiran"
                 @click="selectChecklist('lampiran', 'summary', 'right', '', 'Daftar dokumen lampiran')"
                 :class="sectionHighlight('lampiran')"
                 class="transition-colors cursor-pointer">
                <div class="flex justify-between items-center gap-2 text-[10px] text-slate-500 border-t border-slate-200 pt-2">
                    <span>Total Dokumen Pelengkap Ekspor: <strong>{{ count($dokRows) }} dokumen</strong></span>
                    <div class="flex items-center gap-2">
                        <span>BC 3.0 - CEISA 4.0 DJBC</span>
                        @include('core.partials._pib_peb_margin_ctrl', [
                            'key' => 'lampiran',
                            'label' => 'Daftar dokumen lampiran',
                            'section' => 'summary',
                            'side' => 'right',
                        ])
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
