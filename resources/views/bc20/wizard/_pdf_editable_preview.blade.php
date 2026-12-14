<div class="space-y-3">
    <!-- Top Sticky Bar for Editable PDF Preview -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl px-4 py-3 border border-black/[0.08] dark:border-white/[0.1] flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold tracking-wide"
                  :class="isReadOnly ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'"
                  x-text="isReadOnly ? 'Preview PDF BC 2.0 (PIB) - Mode Read-Only' : 'Preview PDF BC 2.0 (PIB) - Edit Langsung'"></span>
            <span class="text-[11px] text-slate-500 dark:text-slate-400 hidden sm:inline">Perubahan di lembar formulir ini langsung tersinkron ke Wizard 9 Tahap.</span>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" @click="saveDraftAjax()" :disabled="saving || isReadOnly" x-show="!isReadOnly"
                    class="px-3 py-1.5 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] disabled:opacity-50 text-white text-[11px] font-semibold inline-flex items-center gap-1.5 cursor-pointer">
                <i data-lucide="save" class="w-3.5 h-3.5"></i>
                <span x-text="saving ? 'Menyimpan...' : 'Simpan Perubahan'"></span>
            </button>
            <button type="button" @click="recalculatePungutan(true)"
                    class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-50 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 text-[11px] font-semibold inline-flex items-center gap-1.5 cursor-pointer">
                <i data-lucide="calculator" class="w-3.5 h-3.5 text-emerald-600"></i>
                <span>Hitung Pungutan</span>
            </button>
            <a href="{{ route('pdf.pib', $shipment?->id ?? $bc20->id) }}" target="_blank"
               class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-50 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 text-[11px] font-semibold inline-flex items-center gap-1.5" rel="noopener noreferrer">
                <i data-lucide="printer" class="w-3.5 h-3.5 text-rose-500"></i>
                <span>Cetak / PDF Resmi</span>
            </a>
            <button type="button" @click="toggleEditorMode('wizard')"
                    class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 text-slate-700 dark:text-slate-200 text-[11px] font-semibold inline-flex items-center gap-1.5 cursor-pointer">
                <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i>
                <span>Kembali ke Wizard</span>
            </button>
        </div>
    </div>

    <!-- Official A4 Paper Layout (Editable Directly) -->
    <style>
        .pib-pdf-sheet table { width: 100%; border-collapse: collapse; }
        .pib-pdf-sheet td, .pib-pdf-sheet th { border: 1px solid #000; padding: 3px 5px; vertical-align: top; font-size: 10.5px; line-height: 1.25; }
        .pib-pdf-sheet .band { background: #f1f5f9; font-weight: 700; font-size: 10px; text-transform: uppercase; letter-spacing: 0.02em; }
        .pib-pdf-sheet .lbl { font-size: 9.5px; color: #334155; font-weight: 600; display: block; margin-bottom: 1px; }
        .pib-pdf-sheet .pdf-input {
            width: 100%; background: rgba(224, 242, 254, 0.45); border: 0; border-bottom: 1px dashed #64748b;
            padding: 1px 3px; font-size: 10.5px; color: #000; border-radius: 2px;
        }
        .pib-pdf-sheet .pdf-input:hover { background: rgba(224, 242, 254, 0.8); }
        .pib-pdf-sheet .pdf-input:focus { background: #fff; outline: 1px solid #0284c7; border-bottom-color: #0284c7; }
        .pib-pdf-sheet .pdf-input:disabled { background: transparent; border-bottom-color: transparent; color: #0f172a; }
    </style>

    <div class="pib-pdf-sheet bg-white text-black border border-slate-300 dark:border-white/20 rounded-xl overflow-x-auto p-4 sm:p-6">
        <div class="min-w-[680px] space-y-2.5">
            <!-- Header Official DJBC -->
            <div class="flex items-start justify-between border border-black p-2.5 bg-slate-50/70">
                <div class="text-[10px] font-bold leading-tight">
                    <div>KEMENTERIAN KEUANGAN REPUBLIK INDONESIA</div>
                    <div>DIREKTORAT JENDERAL BEA DAN CUKAI</div>
                </div>
                <div class="text-center flex-1 px-2">
                    <div class="text-sm font-semibold tracking-wide uppercase">PEMBERITAHUAN IMPOR BARANG (PIB)</div>
                    <div class="text-[10px] text-slate-600 font-mono tabular-nums">Nomor Pengajuan: <strong>{{ $bc20->nomor_aju }}</strong></div>
                </div>
                <div class="text-right font-semibold text-sm font-mono border border-black px-2 py-0.5 bg-white text-black">
                    BC 2.0
                </div>
            </div>

            <!-- Skema Terdeteksi (Auto-Deteksi OCR & Editable Staff) -->
            <div class="border border-sky-300 bg-sky-50/70 px-2.5 py-1.5 text-[10px] flex flex-wrap items-center justify-between gap-2">
                <div class="font-bold text-sky-900">
                    Skema PIB Aktif (Editable Staff):
                    <span class="font-normal text-sky-800"
                          x-text="({'1':'Biasa','2':'Berkala'}[w.header.kode_jenis_prosedur] || 'Biasa') + ' • ' + ({'1':'Untuk Dipakai','2':'Impor Sementara','5':'Pelayanan Segera','6':'Vooruitslag','9':'Gabungan'}[w.header.kode_jenis_impor] || 'Untuk Dipakai') + ' • ' + ({'11':'BC 1.1','12':'BC 1.2','14':'BC 1.4'}[w.pengangkut.kode_tutup_pu || '11']) + ' • Nilai ' + (w.transaksi.kode_jenis_nilai || 'NTR')"></span>
                </div>
                <div class="text-[9.5px] text-sky-700 font-medium" x-show="w.header.detected_schema_label" x-text="w.header.detected_schema_label"></div>
            </div>

            <!-- Baris Header Kantor & Jenis -->
            <table>
                <tr>
                    <td style="width: 34%;">
                        <span class="lbl">Kantor Pabean</span>
                        <select x-model="w.header.kode_kantor" :disabled="isReadOnly" class="pdf-input font-semibold">
                            @foreach($kantorList as $code => $name)
                                <option value="{{ $code }}">{{ $code }} - {{ strtoupper($name) }}</option>
                            @endforeach
                            <template x-if="w.header.kode_kantor && !@js(array_map('strval', array_keys($kantorList))).includes(String(w.header.kode_kantor))">
                                <option :value="w.header.kode_kantor" x-text="w.header.kode_kantor"></option>
                            </template>
                        </select>
                    </td>
                    <td style="width: 22%;">
                        <span class="lbl">A. Jenis PIB</span>
                        <select x-model="w.header.kode_jenis_prosedur" :disabled="isReadOnly" class="pdf-input">
                            @foreach($refOptions['pib_jenis'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td style="width: 22%;">
                        <span class="lbl">B. Jenis Impor</span>
                        <select x-model="w.header.kode_jenis_impor" :disabled="isReadOnly" class="pdf-input">
                            @foreach($refOptions['jenis_impor'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td style="width: 22%;">
                        <span class="lbl">C. Cara Pembayaran</span>
                        <select x-model="w.header.kode_cara_bayar" :disabled="isReadOnly" class="pdf-input">
                            @foreach($refOptions['cara_bayar'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                </tr>
            </table>

            <!-- D. DATA PEMBERITAHUAN: Entitas -->
            <table>
                <tr>
                    <td colspan="2" class="band">D. DATA PEMBERITAHUAN - ENTITAS KEPABEANAN</td>
                </tr>
                <tr>
                    <td style="width: 50%;" class="space-y-1">
                        <div class="font-bold text-[10px]">1. PENGIRIM / SUPPLIER LUAR NEGERI</div>
                        <div class="grid grid-cols-12 gap-1.5">
                            <div class="col-span-9">
                                <span class="lbl">Nama Pengirim</span>
                                <input type="text" x-model="w.entitas.supplier_nama" :disabled="isReadOnly" class="pdf-input font-semibold uppercase">
                            </div>
                            <div class="col-span-3">
                                <span class="lbl">Negara (ISO)</span>
                                <input type="text" x-model="w.entitas.supplier_negara" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="2">
                            </div>
                        </div>
                        <div>
                            <span class="lbl">Alamat Pengirim</span>
                            <input type="text" x-model="w.entitas.supplier_alamat" :disabled="isReadOnly" class="pdf-input">
                        </div>
                    </td>
                    <td style="width: 50%;" class="space-y-1">
                        <div class="font-bold text-[10px]">2. PENJUAL / SELLER</div>
                        <div class="grid grid-cols-12 gap-1.5">
                            <div class="col-span-9">
                                <span class="lbl">Nama Penjual</span>
                                <input type="text" x-model="w.entitas.seller_nama" :disabled="isReadOnly" class="pdf-input font-semibold uppercase">
                            </div>
                            <div class="col-span-3">
                                <span class="lbl">Negara (ISO)</span>
                                <input type="text" x-model="w.entitas.seller_negara" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="2">
                            </div>
                        </div>
                        <div>
                            <span class="lbl">Alamat Penjual</span>
                            <input type="text" x-model="w.entitas.seller_alamat" :disabled="isReadOnly" class="pdf-input">
                        </div>
                    </td>
                </tr>
                <tr>
                    <td class="space-y-1">
                        <div class="font-bold text-[10px]">3. IMPORTIR</div>
                        <div class="grid grid-cols-2 gap-1.5">
                            <div>
                                <span class="lbl">NPWP / Identitas</span>
                                <input type="text" x-model="w.entitas.importir_npwp" :disabled="isReadOnly" class="pdf-input font-mono">
                            </div>
                            <div>
                                <span class="lbl">NIB</span>
                                <input type="text" x-model="w.entitas.importir_nib" :disabled="isReadOnly" class="pdf-input font-mono">
                            </div>
                        </div>
                        <div>
                            <span class="lbl">Nama Importir</span>
                            <input type="text" x-model="w.entitas.importir_nama" :disabled="isReadOnly" class="pdf-input font-semibold uppercase">
                        </div>
                        <div>
                            <span class="lbl">Alamat Importir</span>
                            <input type="text" x-model="w.entitas.importir_alamat" :disabled="isReadOnly" class="pdf-input">
                        </div>
                    </td>
                    <td class="space-y-1">
                        <div class="font-bold text-[10px]">4. PEMILIK BARANG &amp; 5. PPJK</div>
                        <div class="grid grid-cols-2 gap-1.5">
                            <div>
                                <span class="lbl">NPWP Pemilik</span>
                                <input type="text" x-model="w.entitas.pemilik_npwp" :disabled="isReadOnly" class="pdf-input font-mono">
                            </div>
                            <div>
                                <span class="lbl">Nama Pemilik</span>
                                <input type="text" x-model="w.entitas.pemilik_nama" :disabled="isReadOnly" class="pdf-input uppercase">
                            </div>
                        </div>
                        <div>
                            <span class="lbl">Alamat Pemilik</span>
                            <input type="text" x-model="w.entitas.pemilik_alamat" :disabled="isReadOnly" class="pdf-input">
                        </div>
                        <div class="grid grid-cols-2 gap-1.5 pt-1 border-t border-slate-200">
                            <div>
                                <span class="lbl">NPWP PPJK</span>
                                <input type="text" x-model="w.entitas.ppjk_npwp" :disabled="isReadOnly" class="pdf-input font-mono">
                            </div>
                            <div>
                                <span class="lbl">Nama PPJK</span>
                                <input type="text" x-model="w.entitas.ppjk_nama" :disabled="isReadOnly" class="pdf-input uppercase">
                            </div>
                        </div>
                    </td>
                </tr>
            </table>

            <!-- Pengangkutan, BC 1.1 & Pelabuhan -->
            <table>
                <tr>
                    <td colspan="4" class="band">PENGANGKUTAN, MANIFEST BC 1.1 &amp; PELABUHAN</td>
                </tr>
                <tr>
                    <td style="width: 22%;">
                        <span class="lbl">Cara Pengangkutan</span>
                        <select x-model="w.pengangkut.cara_angkut" :disabled="isReadOnly" class="pdf-input">
                            <option value="1">1 - LAUT</option>
                            <option value="2">2 - KERETA API</option>
                            <option value="3">3 - DARAT</option>
                            <option value="4">4 - UDARA</option>
                            <option value="5">5 - POS</option>
                            <option value="9">9 - LAINNYA</option>
                        </select>
                    </td>
                    <td style="width: 34%;">
                        <span class="lbl">Nama Sarana Pengangkut</span>
                        <input type="text" x-model="w.pengangkut.nama_sarana_pengangkut" :disabled="isReadOnly" class="pdf-input font-bold uppercase">
                    </td>
                    <td style="width: 24%;">
                        <span class="lbl">No. Voy / Flight / Pol</span>
                        <input type="text" x-model="w.pengangkut.nomor_voyage" :disabled="isReadOnly" class="pdf-input font-mono uppercase">
                    </td>
                    <td style="width: 20%;">
                        <span class="lbl">Bendera Kapal (ISO-2)</span>
                        <input type="text" x-model="w.pengangkut.bendera_kapal" :disabled="isReadOnly" class="pdf-input font-mono uppercase" maxlength="2">
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="flex items-center justify-between gap-1">
                            <span class="lbl">Perkiraan Tanggal Tiba</span>
                            <button type="button" @click="detectCarrierLive()" :disabled="carrierDetecting || isReadOnly"
                                    class="text-[9px] font-bold text-[#0284c7] hover:underline cursor-pointer disabled:opacity-40"
                                    x-text="carrierDetecting ? '...' : 'Sync Live'"></button>
                        </div>
                        <input type="date" x-model="w.pengangkut.tanggal_tiba" :disabled="isReadOnly" class="pdf-input font-mono">
                    </td>
                    <td>
                        <span class="lbl">Pelabuhan Muat (POL)</span>
                        <select x-model="w.pengangkut.pelabuhan_muat" :disabled="isReadOnly" class="pdf-input">
                            <option value="">-- Pilih POL --</option>
                            @foreach($refOptions['pelabuhan'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td>
                        <span class="lbl">Pelabuhan Transit</span>
                        <select x-model="w.pengangkut.pelabuhan_transit" :disabled="isReadOnly" class="pdf-input">
                            <option value="">-- Tanpa Transit --</option>
                            @foreach($refOptions['pelabuhan'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td>
                        <span class="lbl">Pelabuhan Tujuan (POD)</span>
                        <select x-model="w.pengangkut.pelabuhan_bongkar" @change="w.header.pelabuhan_bongkar = w.pengangkut.pelabuhan_bongkar" :disabled="isReadOnly" class="pdf-input">
                            @foreach($refOptions['pelabuhan'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                </tr>
                <tr>
                    <td>
                        <span class="lbl">18. Tutup PU / Nomor BC</span>
                        <div class="flex gap-1">
                            <select x-model="w.pengangkut.kode_tutup_pu" @change="w.header.kode_tutup_pu = w.pengangkut.kode_tutup_pu" :disabled="isReadOnly" aria-label="Jenis Tutup PU" class="pdf-input font-mono w-20">
                                <option value="11">BC 1.1</option>
                                <option value="12">BC 1.2</option>
                                <option value="14">BC 1.4</option>
                            </select>
                            <input type="text" x-model="w.pengangkut.nomor_bc11" :disabled="isReadOnly" placeholder="No. Manifes" class="pdf-input font-mono flex-1">
                        </div>
                    </td>
                    <td>
                        <span class="lbl">Tanggal BC 1.1</span>
                        <input type="date" x-model="w.pengangkut.tanggal_bc11" :disabled="isReadOnly" class="pdf-input font-mono">
                    </td>
                    <td>
                        <span class="lbl">Pos / Subpos / Subsubpos</span>
                        <div class="flex gap-1">
                            <input type="text" x-model="w.pengangkut.pos_bc11" :disabled="isReadOnly" placeholder="0001" class="pdf-input font-mono">
                            <input type="text" x-model="w.pengangkut.subpos_bc11" :disabled="isReadOnly" placeholder="0000" class="pdf-input font-mono">
                        </div>
                    </td>
                    <td>
                        <span class="lbl">Kode TPS</span>
                        <input type="text" x-model="w.pengangkut.kode_tps" :disabled="isReadOnly" class="pdf-input font-mono uppercase">
                    </td>
                </tr>
            </table>

            <!-- Dokumen Pelengkap & Transaksi -->
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-2.5">
                <div class="xl:col-span-6">
                    <table>
                        <tr>
                            <td colspan="4" class="band">
                                <div class="flex items-center justify-between">
                                    <span>DOKUMEN PELENGKAP PABEAN</span>
                                    <button type="button" x-show="!isReadOnly" @click="addQuickDokumenRow()" class="text-[9.5px] font-bold text-[#0284c7] hover:underline cursor-pointer">+ Tambah</button>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th style="width: 24%;">Kode</th>
                            <th>Nomor Dokumen</th>
                            <th style="width: 28%;">Tanggal</th>
                            <th x-show="!isReadOnly" style="width: 28px;"></th>
                        </tr>
                        <datalist id="ceisa-doc-codes-20">
                            @foreach(($refOptions['kode_dokumen'] ?? \App\Models\CeisaReference::dokumenOptions()) as $dCode => $dLabel)
                                <option value="{{ $dCode }}">{{ $dLabel }}</option>
                            @endforeach
                        </datalist>
                        <template x-for="(d, idx) in w.dokumen" :key="'pdfdoc20-' + idx">
                            <tr>
                                <td>
                                    <input type="text" x-model="d.kodeDokumen" list="ceisa-doc-codes-20" :disabled="isReadOnly" class="pdf-input font-mono text-center" maxlength="5">
                                </td>
                                <td>
                                    <input type="text" x-model="d.nomorDokumen" :disabled="isReadOnly" class="pdf-input font-mono">
                                    <div class="text-[8.5px] text-slate-500 truncate px-0.5" x-text="d.namaDokumen || getDocTypeLabel(d.kodeDokumen)"></div>
                                </td>
                                <td>
                                    <input type="date" x-model="d.tanggalDokumen" :disabled="isReadOnly" class="pdf-input font-mono">
                                </td>
                                <td x-show="!isReadOnly" class="text-center">
                                    <button type="button" @click="removeDocRow(idx)" class="text-rose-600 font-bold cursor-pointer" title="Hapus">&times;</button>
                                </td>
                            </tr>
                        </template>
                    </table>
                </div>

                <div class="xl:col-span-6">
                    <table>
                        <tr>
                            <td colspan="4" class="band">DATA NILAI PABEAN, VALUTA &amp; BERAT</td>
                        </tr>
                        <tr>
                            <td style="width: 25%;">
                                <span class="lbl">Valuta</span>
                                <input type="text" x-model="w.transaksi.kode_valuta" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="3">
                            </td>
                            <td style="width: 35%;">
                                <span class="lbl">Kurs NDPBM (Rp)</span>
                                <input type="number" step="any" x-model.number="w.transaksi.ndbm_kurs" @input="recalculatePungutan(false)" :disabled="isReadOnly" class="pdf-input font-mono text-right">
                            </td>
                            <td style="width: 20%;">
                                <span class="lbl">Incoterm</span>
                                <input type="text" x-model="w.transaksi.kode_incoterm" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="3">
                            </td>
                            <td style="width: 20%;">
                                <span class="lbl">Asuransi</span>
                                <input type="text" x-model="w.transaksi.kode_asuransi" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="2">
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="lbl">Nilai FOB</span>
                                <input type="number" step="any" x-model.number="w.transaksi.fob" @input="recalculatePungutan(false)" :disabled="isReadOnly" class="pdf-input font-mono text-right">
                            </td>
                            <td>
                                <span class="lbl">Freight</span>
                                <input type="number" step="any" x-model.number="w.transaksi.freight" @input="recalculatePungutan(false)" :disabled="isReadOnly" class="pdf-input font-mono text-right">
                            </td>
                            <td>
                                <span class="lbl">Biaya Asuransi</span>
                                <input type="number" step="any" x-model.number="w.transaksi.asuransi" @input="recalculatePungutan(false)" :disabled="isReadOnly" class="pdf-input font-mono text-right">
                            </td>
                            <td>
                                <span class="lbl">Biaya Tambahan / VD</span>
                                <div class="flex gap-1">
                                    <select x-model="w.header.flag_vd" :disabled="isReadOnly" aria-label="Voluntary Declaration" class="pdf-input font-mono w-14 text-center">
                                        <option value="T">Non-VD</option>
                                        <option value="Y">VD (Y)</option>
                                    </select>
                                    <input type="number" step="any" x-model.number="w.transaksi.vd" :disabled="isReadOnly" placeholder="VD" class="pdf-input font-mono text-right flex-1">
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="lbl">Berat Kotor (Kg)</span>
                                <input type="number" step="any" x-model.number="w.transaksi.bruto" :disabled="isReadOnly" class="pdf-input font-mono text-right">
                            </td>
                            <td>
                                <span class="lbl">Berat Bersih (Kg)</span>
                                <input type="number" step="any" x-model.number="w.transaksi.netto" :disabled="isReadOnly" class="pdf-input font-mono text-right">
                            </td>
                            <td>
                                <span class="lbl">16. Jenis Nilai</span>
                                <select x-model="w.transaksi.kode_jenis_nilai" @change="w.header.kode_jenis_nilai = w.transaksi.kode_jenis_nilai" :disabled="isReadOnly" aria-label="Jenis Nilai Transaksi" class="pdf-input font-mono">
                                    @foreach($refOptions['jenis_transaksi'] as $code => $label)
                                        <option value="{{ $code }}">{{ $code }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="bg-slate-50">
                                <span class="lbl">Nilai Pabean (CIF) / IDR</span>
                                <div class="font-mono font-bold text-[10px]">
                                    <span x-text="(w.transaksi.kode_valuta || 'USD') + ' ' + formatDecimal(computedCifValuta())"></span>
                                    <span class="text-slate-500 block">(&approx; Rp <span x-text="formatInt(computedCifRupiah())"></span>)</span>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Kemasan & Peti Kemas -->
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-2.5">
                <div class="xl:col-span-6">
                    <table>
                        <tr>
                            <td colspan="4" class="band">
                                <div class="flex items-center justify-between">
                                    <span>KEMASAN</span>
                                    <button type="button" x-show="!isReadOnly" @click="addKemasan()" class="text-[9.5px] font-bold text-[#0284c7] hover:underline cursor-pointer">+ Tambah</button>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th style="width: 24%;">Jumlah</th>
                            <th style="width: 24%;">Jenis</th>
                            <th>Merek Kemasan</th>
                            <th x-show="!isReadOnly" style="width: 28px;"></th>
                        </tr>
                        <template x-for="(k, kIdx) in w.kemasan" :key="'pdfkem20-' + kIdx">
                            <tr>
                                <td><input type="number" step="any" x-model.number="k.jumlahKemasan" :disabled="isReadOnly" class="pdf-input font-mono text-right"></td>
                                <td><input type="text" x-model="k.kodeJenisKemasan" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="3"></td>
                                <td><input type="text" x-model="k.merkKemasan" :disabled="isReadOnly" class="pdf-input"></td>
                                <td x-show="!isReadOnly" class="text-center">
                                    <button type="button" @click="removeKemasan(kIdx)" aria-label="Hapus Kemasan" class="text-rose-600 font-bold cursor-pointer">&times;</button>
                                </td>
                            </tr>
                        </template>
                    </table>
                </div>

                <div class="xl:col-span-6">
                    <table>
                        <tr>
                            <td colspan="4" class="band">
                                <div class="flex items-center justify-between">
                                    <span>PETI KEMAS / KONTAINER (<span x-text="w.kontainer.length"></span>)</span>
                                    <button type="button" x-show="!isReadOnly" @click="addKontainer()" class="text-[9.5px] font-bold text-[#0284c7] hover:underline cursor-pointer">+ Tambah</button>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th>Nomor Kontainer</th>
                            <th style="width: 24%;">Ukuran</th>
                            <th style="width: 24%;">Tipe</th>
                            <th x-show="!isReadOnly" style="width: 28px;"></th>
                        </tr>
                        <template x-for="(c, cIdx) in w.kontainer" :key="'pdfkon20-' + cIdx">
                            <tr>
                                <td><input type="text" x-model="c.nomorKontainer" :disabled="isReadOnly" class="pdf-input font-mono uppercase"></td>
                                <td><input type="text" x-model="c.kodeUkuranKontainer" :disabled="isReadOnly" class="pdf-input font-mono text-center"></td>
                                <td><input type="text" x-model="c.kodeTipeKontainer" :disabled="isReadOnly" class="pdf-input font-mono text-center"></td>
                                <td x-show="!isReadOnly" class="text-center">
                                    <button type="button" @click="removeKontainer(cIdx)" aria-label="Hapus Peti Kemas" class="text-rose-600 font-bold cursor-pointer">&times;</button>
                                </td>
                            </tr>
                        </template>
                        <template x-if="!w.kontainer || w.kontainer.length === 0">
                            <tr>
                                <td colspan="4" class="text-center text-slate-400 italic py-2">Tidak ada kontainer (LCL / Bulk).</td>
                            </tr>
                        </template>
                    </table>
                </div>
            </div>

            <!-- Rincian Barang Impor -->
            <table>
                <tr>
                    <td colspan="13" class="band">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span>RINCIAN BARANG IMPOR (<span x-text="w.barang.length"></span> POS)</span>
                            <div class="flex items-center gap-3" x-show="!isReadOnly">
                                <button type="button" @click="syncKolom33FromFormE(true)" class="text-[9.5px] font-bold text-emerald-700 hover:underline cursor-pointer">Sesuaikan Kolom 33 (Form E)</button>
                                <button type="button" @click="addQuickBarangRow()" class="text-[9.5px] font-bold text-[#0284c7] hover:underline cursor-pointer">+ Tambah Barang</button>
                            </div>
                        </div>
                    </td>
                </tr>
                <tr class="bg-slate-100 text-[9.5px]">
                    <th style="width: 28px;">No</th>
                    <th style="width: 82px;">Pos Tarif HS</th>
                    <th>32. Uraian Jenis Barang, Merek, Tipe</th>
                    <th style="width: 170px;">33. Keterangan (Form E / Fasilitas)</th>
                    <th style="width: 42px;">Asal</th>
                    <th style="width: 60px;">Qty</th>
                    <th style="width: 52px;">Sat</th>
                    <th style="width: 65px;">Netto (Kg)</th>
                    <th style="width: 82px;">CIF / FOB</th>
                    <th style="width: 48px;">BM%</th>
                    <th style="width: 48px;">PPN%</th>
                    <th style="width: 48px;">PPh%</th>
                    <th x-show="!isReadOnly" style="width: 28px;"></th>
                </tr>
                <template x-for="(item, idx) in w.barang" :key="'pdfbrg20-' + idx">
                    <tr>
                        <td class="text-center font-mono font-bold" x-text="idx + 1"></td>
                        <td><input type="text" x-model="item.hs_code" :disabled="isReadOnly" class="pdf-input font-mono"></td>
                        <td class="space-y-1">
                            <input type="text" x-model="item.uraian" :disabled="isReadOnly" placeholder="Uraian barang" class="pdf-input font-semibold">
                            <div class="grid grid-cols-3 gap-1">
                                <input type="text" x-model="item.merk" :disabled="isReadOnly" placeholder="Merek" class="pdf-input text-[9.5px]">
                                <input type="text" x-model="item.tipe" :disabled="isReadOnly" placeholder="Tipe" class="pdf-input text-[9.5px]">
                                <input type="text" x-model="item.spesifikasi" :disabled="isReadOnly" placeholder="Spesifikasi/Lot" class="pdf-input text-[9.5px]">
                            </div>
                        </td>
                        <td class="space-y-1">
                            <div x-show="!isReadOnly" class="flex items-center gap-1">
                                <select :value="getKolom33Preset(item)"
                                        @change="applyKolom33Preset(item, $event.target.value)"
                                        aria-label="Pilih Skema Kolom 33 Preview"
                                        class="pdf-input text-[8.5px] font-semibold bg-slate-50 flex-1">
                                    <template x-for="p in kolom33Presets" :key="'prev-col33-' + idx + '-' + p.key">
                                        <option :value="p.key" x-text="p.label"></option>
                                    </template>
                                </select>
                                <button type="button"
                                        @click="refreshAutoKolom33(item, true)"
                                        class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[8.5px] font-bold cursor-pointer shrink-0">
                                    Auto
                                </button>
                            </div>
                            <textarea rows="2" x-model="item.keterangan_fasilitas" :disabled="isReadOnly" placeholder="- FORM E / ATIGA / LARTAS / Fasilitas" class="pdf-input font-mono text-[9px] leading-tight"></textarea>
                        </td>
                        <td><input type="text" x-model="item.negara_asal" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="2"></td>
                        <td><input type="number" step="any" x-model.number="item.jumlah" :disabled="isReadOnly" class="pdf-input font-mono text-right"></td>
                        <td><input type="text" x-model="item.satuan" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center"></td>
                        <td><input type="number" step="any" x-model.number="item.netto" :disabled="isReadOnly" class="pdf-input font-mono text-right"></td>
                        <td><input type="number" step="any" x-model.number="item.fob" @input="recalculatePungutan(false)" :disabled="isReadOnly" class="pdf-input font-mono text-right"></td>
                        <td class="space-y-1">
                            <input type="number" step="any" x-model.number="item.tarif_bm" @input="recalculatePungutan(false)" :disabled="isReadOnly" aria-label="Tarif BM Preview" class="pdf-input font-mono text-right">
                            <select x-show="!isReadOnly"
                                    x-model="item.kode_fasilitas_bm"
                                    @change="onBmFacilityChange(item); recalculatePungutan(false)"
                                    aria-label="Fasilitas BM Preview"
                                    class="pdf-input text-[8.5px] font-semibold bg-slate-50">
                                @foreach($refOptions['fasilitas_tarif'] as $fCode => $fLabel)
                                    <option value="{{ $fCode }}">{{ $fLabel }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="space-y-1">
                            <input type="number" step="any" x-model.number="item.tarif_ppn" @input="recalculatePungutan(false)" :disabled="isReadOnly" aria-label="Tarif PPN Preview" class="pdf-input font-mono text-right">
                            <select x-show="!isReadOnly"
                                    x-model="item.kode_fasilitas_ppn"
                                    @change="recalculatePungutan(false)"
                                    aria-label="Fasilitas PPN Preview"
                                    class="pdf-input text-[8.5px] font-semibold bg-slate-50">
                                @foreach($refOptions['fasilitas_tarif'] as $fCode => $fLabel)
                                    <option value="{{ $fCode }}">{{ $fLabel }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="space-y-1">
                            <input type="number" step="any" x-model.number="item.tarif_pph" @input="recalculatePungutan(false)" :disabled="isReadOnly" aria-label="Tarif PPh Preview" class="pdf-input font-mono text-right">
                            <select x-show="!isReadOnly"
                                    x-model="item.kode_fasilitas_pph"
                                    @change="recalculatePungutan(false)"
                                    aria-label="Fasilitas PPh Preview"
                                    class="pdf-input text-[8.5px] font-semibold bg-slate-50">
                                @foreach($refOptions['fasilitas_tarif'] as $fCode => $fLabel)
                                    <option value="{{ $fCode }}">{{ $fLabel }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td x-show="!isReadOnly" class="text-center">
                            <button type="button" @click="removeBarang(idx)" class="text-rose-600 font-bold cursor-pointer" title="Hapus baris">&times;</button>
                        </td>
                    </tr>
                </template>
            </table>

            <!-- Data Pungutan & Pernyataan -->
            <table>
                <tr>
                    <td colspan="7" class="band">DATA PUNGUTAN (BM &amp; PDRI - RUPIAH)</td>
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
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.BM?.dibayar || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.BM?.ditanggung_pemerintah || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.BM?.ditunda || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.BM?.tidak_dipungut || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.BM?.dibebaskan || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.BM?.sudah_dilunasi || 0)"></td>
                </tr>
                <tr>
                    <td class="font-bold">PPN Impor</td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPN?.dibayar || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPN?.ditanggung_pemerintah || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPN?.ditunda || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPN?.tidak_dipungut || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPN?.dibebaskan || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPN?.sudah_dilunasi || 0)"></td>
                </tr>
                <tr>
                    <td class="font-bold">PPh Pasal 22</td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPH?.dibayar || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPH?.ditanggung_pemerintah || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPH?.ditunda || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPH?.tidak_dipungut || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPH?.dibebaskan || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.PPH?.sudah_dilunasi || 0)"></td>
                </tr>
                <tr class="bg-slate-100 font-bold">
                    <td>TOTAL PUNGUTAN</td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.TOTAL?.dibayar || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.TOTAL?.ditanggung_pemerintah || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.TOTAL?.ditunda || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.TOTAL?.tidak_dipungut || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.TOTAL?.dibebaskan || 0)"></td>
                    <td class="text-right font-mono" x-text="formatInt(pungutan?.TOTAL?.sudah_dilunasi || 0)"></td>
                </tr>
            </table>

            <!-- E. PERNYATAAN -->
            <table>
                <tr>
                    <td colspan="4" class="band">E. PERNYATAAN &amp; PENGESAHAN PEMBERITAHU</td>
                </tr>
                <tr>
                    <td style="width: 25%;">
                        <span class="lbl">Kota</span>
                        <input type="text" x-model="w.pernyataan.kota_ttd" :disabled="isReadOnly" class="pdf-input uppercase">
                    </td>
                    <td style="width: 20%;">
                        <span class="lbl">Tanggal TTD</span>
                        <input type="date" x-model="w.pernyataan.tanggal_ttd" :disabled="isReadOnly" class="pdf-input font-mono">
                    </td>
                    <td style="width: 30%;">
                        <span class="lbl">Nama Penandatangan</span>
                        <input type="text" x-model="w.pernyataan.nama_ttd" :disabled="isReadOnly" class="pdf-input font-bold uppercase">
                    </td>
                    <td style="width: 25%;">
                        <span class="lbl">Jabatan</span>
                        <input type="text" x-model="w.pernyataan.jabatan_ttd" :disabled="isReadOnly" class="pdf-input uppercase">
                    </td>
                </tr>
            </table>
        </div>
    </div>
</div>
