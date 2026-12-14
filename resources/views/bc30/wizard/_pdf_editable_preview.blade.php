<div class="space-y-3">
    <!-- Top Sticky Bar for Editable PDF Preview (PEB / BC 3.0) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl px-4 py-3 border border-black/[0.08] dark:border-white/[0.1] flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <span class="px-2.5 py-1 rounded-lg text-[11px] font-semibold"
                  :class="isReadOnly ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'"
                  x-text="isReadOnly ? 'Preview PDF BC 3.0 (PEB) - Mode Read-Only' : 'Preview PDF BC 3.0 (PEB) - Edit Langsung'"></span>
            <span class="text-[11px] text-slate-500 dark:text-slate-400 hidden sm:inline">Perubahan di lembar formulir ini langsung tersinkron ke Wizard 9 Tahap.</span>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" @click="saveDraftAjax()" :disabled="saving || isReadOnly" x-show="!isReadOnly"
                    class="px-3 py-1.5 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] disabled:opacity-50 text-white text-[11px] font-semibold inline-flex items-center gap-1.5 cursor-pointer">
                <i data-lucide="save" class="w-3.5 h-3.5"></i>
                <span x-text="saving ? 'Menyimpan...' : 'Simpan Perubahan'"></span>
            </button>
            <button type="button" @click="recalculatePungutan(); showToast('Kalkulasi FOB & Bea Keluar diperbarui.');"
                    class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-50 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 text-[11px] font-semibold inline-flex items-center gap-1.5 cursor-pointer">
                <i data-lucide="calculator" class="w-3.5 h-3.5 text-emerald-600"></i>
                <span>Hitung Ulang</span>
            </button>
            <a href="{{ route('pdf.peb', $shipment?->id ?? $bc30->id) }}" target="_blank"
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

    <style>
        .peb-pdf-sheet table { width: 100%; border-collapse: collapse; }
        .peb-pdf-sheet td, .peb-pdf-sheet th { border: 1px solid #000; padding: 3px 5px; vertical-align: top; font-size: 10.5px; line-height: 1.25; }
        .peb-pdf-sheet .band { background: #f1f5f9; font-weight: 700; font-size: 10px; text-transform: uppercase; letter-spacing: 0.02em; }
        .peb-pdf-sheet .lbl { font-size: 9.5px; color: #334155; font-weight: 600; display: block; margin-bottom: 1px; }
        .peb-pdf-sheet .pdf-input {
            width: 100%; background: rgba(224, 242, 254, 0.45); border: 0; border-bottom: 1px dashed #64748b;
            padding: 1px 3px; font-size: 10.5px; color: #000; border-radius: 2px;
        }
        .peb-pdf-sheet .pdf-input:hover { background: rgba(224, 242, 254, 0.8); }
        .peb-pdf-sheet .pdf-input:focus { background: #fff; outline: 1px solid #0284c7; border-bottom-color: #0284c7; }
        .peb-pdf-sheet .pdf-input:disabled { background: transparent; border-bottom-color: transparent; color: #0f172a; }
    </style>

    <div class="peb-pdf-sheet bg-white text-black border border-slate-300 dark:border-white/20 rounded-xl overflow-x-auto p-4 sm:p-6">
        <div class="min-w-[680px] space-y-2.5">
            <!-- Header Official DJBC PEB -->
            <div class="flex items-start justify-between border border-black p-2.5 bg-slate-50/70">
                <div class="text-[10px] font-bold leading-tight">
                    <div>KEMENTERIAN KEUANGAN REPUBLIK INDONESIA</div>
                    <div>DIREKTORAT JENDERAL BEA DAN CUKAI</div>
                </div>
                <div class="text-center flex-1 px-2">
                    <div class="text-sm font-semibold tracking-wide uppercase">PEMBERITAHUAN EKSPOR BARANG (PEB)</div>
                    <div class="text-[10px] text-slate-600 font-mono">Nomor Pengajuan: <strong>{{ $bc30->nomor_aju }}</strong></div>
                </div>
                <div class="text-right font-semibold text-sm font-mono border border-black px-2 py-0.5 bg-white">
                    BC 3.0
                </div>
            </div>

            <!-- Skema PEB Terdeteksi (Auto-Deteksi OCR & Editable Staff) -->
            <div class="border border-sky-300 bg-sky-50/70 px-2.5 py-1.5 text-[10px] flex flex-wrap items-center justify-between gap-2">
                <div class="font-bold text-sky-900">
                    Skema PEB Aktif (Editable Staff):
                    <span class="font-normal text-sky-800"
                          x-text="({'1':'Ekspor Biasa','2':'Terikat (KITE/KB)','3':'Re-Ekspor','4':'Komoditas Khusus'}[w.header.kode_jenis_ekspor] || 'Ekspor Biasa') + ' • Kategori: ' + ({'1':'Umum','2':'Curah/BK','3':'Migas','4':'Perikanan/Pertanian'}[w.header.kode_kategori_ekspor] || 'Umum') + (w.header.flag_curah === '1' ? ' • Curah' : '') + (w.header.flag_migas === '1' ? ' • Migas' : '') + (w.header.flag_barkir === 'Y' ? ' • Barang Kiriman' : '')"></span>
                </div>
                <div class="text-[9.5px] text-sky-700 font-medium" x-show="w.header.detected_schema_label" x-text="w.header.detected_schema_label"></div>
            </div>

            <!-- Baris Header Kantor & Jenis Ekspor -->
            <table>
                <tr>
                    <td style="width: 32%;">
                        <span class="lbl">Kantor Pabean Pemuatan</span>
                        <select x-model="w.header.kode_kantor" :disabled="isReadOnly" class="pdf-input font-semibold">
                            @foreach($kantorList as $code => $name)
                                <option value="{{ $code }}">{{ $code }} - {{ strtoupper($name) }}</option>
                            @endforeach
                            <template x-if="w.header.kode_kantor && !@js(array_map('strval', array_keys($kantorList))).includes(String(w.header.kode_kantor))">
                                <option :value="w.header.kode_kantor" x-text="w.header.kode_kantor"></option>
                            </template>
                        </select>
                    </td>
                    <td style="width: 17%;">
                        <span class="lbl">Jenis Ekspor</span>
                        <select x-model="w.header.kode_jenis_ekspor" :disabled="isReadOnly" class="pdf-input">
                            @foreach($refOptions['jenis_ekspor'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td style="width: 17%;">
                        <span class="lbl">Kategori Ekspor</span>
                        <select x-model="w.header.kode_kategori_ekspor" :disabled="isReadOnly" class="pdf-input">
                            @foreach($refOptions['kategori_ekspor'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td style="width: 17%;">
                        <span class="lbl">Cara Dagang</span>
                        <select x-model="w.header.kode_cara_dagang" :disabled="isReadOnly" class="pdf-input">
                            @foreach($refOptions['cara_dagang'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td style="width: 17%;">
                        <span class="lbl">Cara Bayar</span>
                        <select x-model="w.header.kode_cara_bayar" :disabled="isReadOnly" class="pdf-input">
                            @foreach($refOptions['cara_bayar'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                </tr>
                <tr>
                    <td colspan="5" style="padding: 2px 5px; background: #f8fafc;">
                        <div class="grid grid-cols-3 gap-2">
                            <div>
                                <span class="lbl">Flag Curah</span>
                                <select x-model="w.header.flag_curah" :disabled="isReadOnly" aria-label="Flag Curah Preview" class="pdf-input">
                                    <option value="2">2 - Tidak (Non-Curah)</option>
                                    <option value="1">1 - Ya (Curah / Bulk)</option>
                                </select>
                            </div>
                            <div>
                                <span class="lbl">Flag Migas</span>
                                <select x-model="w.header.flag_migas" :disabled="isReadOnly" aria-label="Flag Migas Preview" class="pdf-input">
                                    <option value="2">2 - Tidak (Non-Migas)</option>
                                    <option value="1">1 - Ya (Minyak &amp; Gas)</option>
                                </select>
                            </div>
                            <div>
                                <span class="lbl">Flag Barang Kiriman</span>
                                <select x-model="w.header.flag_barkir" :disabled="isReadOnly" aria-label="Flag Barang Kiriman Preview" class="pdf-input">
                                    <option value="T">T - Tidak (Ekspor Reguler)</option>
                                    <option value="Y">Y - Ya (Barang Kiriman)</option>
                                </select>
                            </div>
                        </div>
                    </td>
                </tr>
            </table>

            <!-- A. IDENTITAS EKSPORTIR, PEMILIK, PPJK & BUYER -->
            <table>
                <tr>
                    <td colspan="2" class="band">A. IDENTITAS EKSPORTIR, PEMILIK, PPJK &amp; PENERIMA / PEMBELI</td>
                </tr>
                <tr>
                    <td style="width: 50%;" class="space-y-1">
                        <div class="font-bold text-[10px]">1. EKSPORTIR</div>
                        <div class="grid grid-cols-2 gap-1.5">
                            <div>
                                <span class="lbl">NPWP / Identitas</span>
                                <input type="text" x-model="w.entitas.eksportir_npwp" :disabled="isReadOnly" class="pdf-input font-mono">
                            </div>
                            <div>
                                <span class="lbl">NIB</span>
                                <input type="text" x-model="w.entitas.eksportir_nib" :disabled="isReadOnly" class="pdf-input font-mono">
                            </div>
                        </div>
                        <div>
                            <span class="lbl">Nama Eksportir</span>
                            <input type="text" x-model="w.entitas.eksportir_nama" :disabled="isReadOnly" class="pdf-input font-semibold uppercase">
                        </div>
                        <div>
                            <span class="lbl">Alamat Eksportir</span>
                            <input type="text" x-model="w.entitas.eksportir_alamat" :disabled="isReadOnly" class="pdf-input">
                        </div>
                    </td>
                    <td style="width: 50%;" class="space-y-1">
                        <div class="font-bold text-[10px]">2. PENERIMA / BUYER LUAR NEGERI</div>
                        <div class="grid grid-cols-12 gap-1.5">
                            <div class="col-span-9">
                                <span class="lbl">Nama Buyer</span>
                                <input type="text" x-model="w.entitas.buyer_nama" :disabled="isReadOnly" class="pdf-input font-semibold uppercase">
                            </div>
                            <div class="col-span-3">
                                <span class="lbl">Negara (ISO)</span>
                                <input type="text" x-model="w.entitas.buyer_negara" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="2">
                            </div>
                        </div>
                        <div>
                            <span class="lbl">Alamat Buyer</span>
                            <input type="text" x-model="w.entitas.buyer_alamat" :disabled="isReadOnly" class="pdf-input">
                        </div>
                    </td>
                </tr>
                <tr>
                    <td class="space-y-1">
                        <div class="font-bold text-[10px]">3. PEMILIK BARANG</div>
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
                    </td>
                    <td class="space-y-1">
                        <div class="font-bold text-[10px]">4. PPJK (JIKA DIKUASAKAN)</div>
                        <div class="grid grid-cols-2 gap-1.5">
                            <div>
                                <span class="lbl">NPWP PPJK</span>
                                <input type="text" x-model="w.entitas.ppjk_npwp" :disabled="isReadOnly" class="pdf-input font-mono">
                            </div>
                            <div>
                                <span class="lbl">Nama PPJK</span>
                                <input type="text" x-model="w.entitas.ppjk_nama" :disabled="isReadOnly" class="pdf-input uppercase">
                            </div>
                        </div>
                        <div>
                            <span class="lbl">Alamat PPJK</span>
                            <input type="text" x-model="w.entitas.ppjk_alamat" :disabled="isReadOnly" class="pdf-input">
                        </div>
                    </td>
                </tr>
            </table>

            <!-- B. PENGANGKUTAN, PELABUHAN & KESIAPAN BARANG -->
            <table>
                <tr>
                    <td colspan="4" class="band">B. PENGANGKUTAN, PELABUHAN &amp; KESIAPAN BARANG (PKB)</td>
                </tr>
                <tr>
                    <td style="width: 22%;">
                        <span class="lbl">Cara Pengangkutan</span>
                        <select x-model="w.pengangkut.cara_angkut" :disabled="isReadOnly" class="pdf-input">
                            @foreach($refOptions['cara_angkut'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td style="width: 34%;">
                        <span class="lbl">Nama Sarana Pengangkut</span>
                        <input type="text" x-model="w.pengangkut.nama_sarana_pengangkut" :disabled="isReadOnly" class="pdf-input font-bold uppercase">
                    </td>
                    <td style="width: 24%;">
                        <span class="lbl">Nomor Voyage / Flight</span>
                        <input type="text" x-model="w.pengangkut.voyage_no" :disabled="isReadOnly" class="pdf-input font-mono uppercase">
                    </td>
                    <td style="width: 20%;">
                        <div class="flex items-center justify-between gap-1">
                            <span class="lbl">Bendera (ISO-2)</span>
                            <button type="button" @click="detectCarrierLive()" :disabled="carrierDetecting || isReadOnly"
                                    class="text-[9px] font-bold text-emerald-600 hover:underline cursor-pointer disabled:opacity-40"
                                    x-text="carrierDetecting ? '...' : 'Deteksi'"></button>
                        </div>
                        <input type="text" x-model="w.pengangkut.bendera_sarana_pengangkut" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="2">
                    </td>
                </tr>
                <tr>
                    <td>
                        <span class="lbl">Tanggal Ekspor (ETD)</span>
                        <input type="date" x-model="w.pengangkut.tanggal_ekspor" :disabled="isReadOnly" class="pdf-input font-mono">
                    </td>
                    <td>
                        <span class="lbl">Pelabuhan Muat Asal</span>
                        <input type="text" x-model="w.header.pelabuhan_muat" :disabled="isReadOnly" class="pdf-input font-mono uppercase">
                    </td>
                    <td>
                        <span class="lbl">Pelabuhan Ekspor</span>
                        <input type="text" x-model="w.header.pelabuhan_ekspor" :disabled="isReadOnly" class="pdf-input font-mono uppercase">
                    </td>
                    <td>
                        <span class="lbl">Pelabuhan Tujuan LN</span>
                        <input type="text" x-model="w.header.pelabuhan_bongkar" :disabled="isReadOnly" class="pdf-input font-mono uppercase">
                    </td>
                </tr>
                <tr>
                    <td>
                        <span class="lbl">Kode TPS / CY Muat</span>
                        <input type="text" x-model="w.pengangkut.kode_tps" :disabled="isReadOnly" class="pdf-input font-mono uppercase">
                    </td>
                    <td>
                        <span class="lbl">Lokasi Siap Periksa (PKB)</span>
                        <input type="text" x-model="w.kesiapan.lokasi_siap_periksa" :disabled="isReadOnly" class="pdf-input">
                    </td>
                    <td>
                        <span class="lbl">Tanggal Periksa (PKB)</span>
                        <input type="date" x-model="w.kesiapan.tanggal_periksa" :disabled="isReadOnly" class="pdf-input font-mono">
                    </td>
                    <td>
                        <span class="lbl">PIC / Telp PKB</span>
                        <div class="grid grid-cols-2 gap-1">
                            <input type="text" x-model="w.kesiapan.pic_pembuat" :disabled="isReadOnly" placeholder="PIC" class="pdf-input">
                            <input type="text" x-model="w.kesiapan.telepon_pembuat" :disabled="isReadOnly" placeholder="Telp" class="pdf-input font-mono">
                        </div>
                    </td>
                </tr>
            </table>

            <!-- C. DOKUMEN PELENGKAP & TRANSAKSI EKSPOR / DHE -->
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-2.5">
                <div class="xl:col-span-6">
                    <table>
                        <tr>
                            <td colspan="4" class="band">
                                <div class="flex items-center justify-between">
                                    <span>C. DOKUMEN PELENGKAP EKSPOR</span>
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
                        <datalist id="ceisa-doc-codes-30">
                            @foreach(($refOptions['kode_dokumen'] ?? \App\Models\CeisaReference::dokumenOptions()) as $dCode => $dLabel)
                                <option value="{{ $dCode }}">{{ $dLabel }}</option>
                            @endforeach
                        </datalist>
                        <template x-for="(d, idx) in w.dokumen" :key="'pdfdoc30-' + idx">
                            <tr>
                                <td><input type="text" x-model="d.kodeDokumen" list="ceisa-doc-codes-30" :disabled="isReadOnly" class="pdf-input font-mono text-center" maxlength="5"></td>
                                <td>
                                    <input type="text" x-model="d.nomorDokumen" :disabled="isReadOnly" class="pdf-input font-mono">
                                    <div class="text-[8.5px] text-slate-500 truncate px-0.5" x-text="d.namaDokumen || getDocTypeLabel(d.kodeDokumen)"></div>
                                </td>
                                <td><input type="date" x-model="d.tanggalDokumen" :disabled="isReadOnly" class="pdf-input font-mono"></td>
                                <td x-show="!isReadOnly" class="text-center">
                                    <button type="button" @click="removeDoc(idx)" aria-label="Hapus Dokumen" class="text-rose-600 font-bold cursor-pointer">&times;</button>
                                </td>
                            </tr>
                        </template>
                    </table>
                </div>

                <div class="xl:col-span-6">
                    <table>
                        <tr>
                            <td colspan="4" class="band">D. DATA TRANSAKSI EKSPOR &amp; BANK DEVISA (DHE)</td>
                        </tr>
                        <tr>
                            <td style="width: 22%;">
                                <span class="lbl">Valuta</span>
                                <input type="text" x-model="w.transaksi.kode_valuta" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="3">
                            </td>
                            <td style="width: 30%;">
                                <span class="lbl">Kurs NDPBM (Rp)</span>
                                <input type="number" step="any" x-model.number="w.transaksi.ndbm_kurs" @input="recalculatePungutan()" :disabled="isReadOnly" class="pdf-input font-mono text-right">
                            </td>
                            <td style="width: 22%;">
                                <span class="lbl">Incoterm</span>
                                <input type="text" x-model="w.transaksi.kode_incoterm" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="3">
                            </td>
                            <td style="width: 26%;">
                                <span class="lbl">Nilai FOB Ekspor</span>
                                <input type="number" step="any" x-model.number="w.transaksi.fob" @input="recalculatePungutan()" :disabled="isReadOnly" class="pdf-input font-mono text-right font-bold">
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="lbl">Freight</span>
                                <input type="number" step="any" x-model.number="w.transaksi.freight" :disabled="isReadOnly" class="pdf-input font-mono text-right">
                            </td>
                            <td>
                                <span class="lbl">Asuransi</span>
                                <input type="number" step="any" x-model.number="w.transaksi.asuransi" :disabled="isReadOnly" class="pdf-input font-mono text-right">
                            </td>
                            <td>
                                <span class="lbl">Kode Bank DHE</span>
                                <input type="text" x-model="w.transaksi.bank_kode" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center">
                            </td>
                            <td>
                                <span class="lbl">Nama Bank Devisa</span>
                                <input type="text" x-model="w.transaksi.bank_nama" :disabled="isReadOnly" class="pdf-input">
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="lbl">Berat Bruto (Kg)</span>
                                <input type="number" step="any" x-model.number="w.kemasan.bruto" :disabled="isReadOnly" class="pdf-input font-mono text-right">
                            </td>
                            <td>
                                <span class="lbl">Berat Netto (Kg)</span>
                                <input type="number" step="any" x-model.number="w.kemasan.netto" :disabled="isReadOnly" class="pdf-input font-mono text-right">
                            </td>
                            <td>
                                <span class="lbl">Nilai Jasa Maklon</span>
                                <input type="number" step="any" x-model.number="w.transaksi.nilai_maklon" :disabled="isReadOnly" placeholder="0" class="pdf-input font-mono text-right">
                            </td>
                            <td class="bg-slate-50">
                                <span class="lbl">Total FOB (IDR) / Estimasi BK</span>
                                <div class="font-mono font-bold text-[10px]">
                                    <span>Rp <span x-text="formatInt(computedFobRupiah())"></span></span>
                                    <span class="text-slate-500 block">(BK: Rp <span x-text="formatInt(computedTotalBk())"></span>)</span>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Kemasan & Peti Kemas PEB -->
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-2.5">
                <div class="xl:col-span-6">
                    <table>
                        <tr>
                            <td colspan="4" class="band">
                                <div class="flex items-center justify-between">
                                    <span>KEMASAN EKSPOR</span>
                                    <button type="button" x-show="!isReadOnly" @click="addKemasanRow()" class="text-[9.5px] font-bold text-[#0284c7] hover:underline cursor-pointer">+ Tambah</button>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th style="width: 24%;">Jumlah</th>
                            <th style="width: 24%;">Jenis</th>
                            <th>Merek Kemasan</th>
                            <th x-show="!isReadOnly" style="width: 28px;"></th>
                        </tr>
                        <template x-for="(k, kIdx) in (w.kemasan?.rows || [])" :key="'pdfkem30-' + kIdx">
                            <tr>
                                <td><input type="number" step="any" x-model.number="k.jumlah" :disabled="isReadOnly" class="pdf-input font-mono text-right"></td>
                                <td><input type="text" x-model="k.jenis" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center" maxlength="3"></td>
                                <td><input type="text" x-model="k.merk" :disabled="isReadOnly" class="pdf-input"></td>
                                <td x-show="!isReadOnly" class="text-center">
                                    <button type="button" @click="removeKemasanRow(kIdx)" aria-label="Hapus Kemasan" class="text-rose-600 font-bold cursor-pointer">&times;</button>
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
                                    <span>PETI KEMAS / KONTAINER (<span x-text="(w.kemasan?.kontainer_rows || []).length"></span>)</span>
                                    <button type="button" x-show="!isReadOnly" @click="addKontainerRow()" class="text-[9.5px] font-bold text-[#0284c7] hover:underline cursor-pointer">+ Tambah</button>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th>Nomor Kontainer</th>
                            <th style="width: 24%;">Ukuran</th>
                            <th style="width: 24%;">Jenis</th>
                            <th x-show="!isReadOnly" style="width: 28px;"></th>
                        </tr>
                        <template x-for="(c, cIdx) in (w.kemasan?.kontainer_rows || [])" :key="'pdfkon30-' + cIdx">
                            <tr>
                                <td><input type="text" x-model="c.nomor" :disabled="isReadOnly" class="pdf-input font-mono uppercase"></td>
                                <td><input type="text" x-model="c.ukuran" :disabled="isReadOnly" class="pdf-input font-mono text-center"></td>
                                <td><input type="text" x-model="c.jenis" :disabled="isReadOnly" class="pdf-input font-mono text-center"></td>
                                <td x-show="!isReadOnly" class="text-center">
                                    <button type="button" @click="removeKontainerRow(cIdx)" aria-label="Hapus Kontainer" class="text-rose-600 font-bold cursor-pointer">&times;</button>
                                </td>
                            </tr>
                        </template>
                        <template x-if="!w.kemasan?.kontainer_rows || w.kemasan.kontainer_rows.length === 0">
                            <tr>
                                <td colspan="4" class="text-center text-slate-400 italic py-2">Tidak ada kontainer (LCL / Curah).</td>
                            </tr>
                        </template>
                    </table>
                </div>
            </div>

            <!-- E. DATA BARANG EKSPOR -->
            <table>
                <tr>
                    <td colspan="9" class="band">
                        <div class="flex items-center justify-between">
                            <span>E. RINCIAN BARANG EKSPOR (<span x-text="(w.barang || []).length"></span> POS)</span>
                            <button type="button" x-show="!isReadOnly" @click="addQuickBarangRow()" class="text-[9.5px] font-bold text-[#0284c7] hover:underline cursor-pointer">+ Tambah Barang</button>
                        </div>
                    </td>
                </tr>
                <tr class="bg-slate-100 text-[9.5px]">
                    <th style="width: 30px;">No</th>
                    <th style="width: 90px;">Pos Tarif HS</th>
                    <th>Uraian Barang, Merek, Tipe</th>
                    <th style="width: 65px;">Qty</th>
                    <th style="width: 55px;">Sat</th>
                    <th style="width: 72px;">Netto (Kg)</th>
                    <th style="width: 88px;">Nilai FOB</th>
                    <th style="width: 55px;">BK %</th>
                    <th x-show="!isReadOnly" style="width: 28px;"></th>
                </tr>
                <template x-for="(item, idx) in (w.barang || [])" :key="'pdfbrg30-' + idx">
                    <tr>
                        <td class="text-center font-mono font-bold" x-text="idx + 1"></td>
                        <td><input type="text" x-model="item.hs_code" :disabled="isReadOnly" class="pdf-input font-mono"></td>
                        <td class="space-y-1">
                            <input type="text" x-model="item.uraian" :disabled="isReadOnly" placeholder="Uraian komoditas ekspor" class="pdf-input font-semibold">
                            <div class="grid grid-cols-3 gap-1">
                                <input type="text" x-model="item.merk" :disabled="isReadOnly" placeholder="Merek" class="pdf-input text-[9.5px]">
                                <input type="text" x-model="item.tipe" :disabled="isReadOnly" placeholder="Tipe" class="pdf-input text-[9.5px]">
                                <input type="text" x-model="item.spesifikasi" :disabled="isReadOnly" placeholder="Spesifikasi/Lot" class="pdf-input text-[9.5px]">
                            </div>
                            <template x-if="getLinkedDocsForBarang(item).length > 0">
                                <div class="text-[8.5px] font-mono text-sky-800 dark:text-sky-300 leading-tight pt-0.5">
                                    <strong>Lampiran Izin / Dok. Barang:</strong>
                                    <span x-text="getLinkedDocsForBarang(item).map(d => '[' + d.kode + '] ' + d.nomor).join(', ')"></span>
                                </div>
                            </template>
                        </td>
                        <td><input type="number" step="any" x-model.number="item.jumlah" :disabled="isReadOnly" class="pdf-input font-mono text-right"></td>
                        <td><input type="text" x-model="item.satuan" :disabled="isReadOnly" class="pdf-input font-mono uppercase text-center"></td>
                        <td><input type="number" step="any" x-model.number="item.netto" :disabled="isReadOnly" class="pdf-input font-mono text-right"></td>
                        <td><input type="number" step="any" x-model.number="item.fob" @input="recalculatePungutan()" :disabled="isReadOnly" class="pdf-input font-mono text-right"></td>
                        <td class="space-y-1">
                            <input type="number" step="any" x-model.number="item.tarif_bk" @input="recalculatePungutan()" :disabled="isReadOnly" aria-label="Tarif BK Preview" class="pdf-input font-mono text-right">
                            <input type="number" step="any" x-model.number="item.nilai_dana_sawit" @input="recalculatePungutan()" :disabled="isReadOnly" placeholder="Sawit" aria-label="Dana Sawit Preview" class="pdf-input font-mono text-right text-[8.5px]">
                            <select x-show="!isReadOnly" x-model="item.pernyataan_lartas" aria-label="Status Lartas Preview" class="pdf-input text-[8.5px] font-semibold bg-slate-50">
                                <option value="T">Non-Lartas</option>
                                <option value="Y">Wajib Lartas</option>
                            </select>
                        </td>
                        <td x-show="!isReadOnly" class="text-center">
                            <button type="button" @click="removeBarang(idx)" aria-label="Hapus Barang" class="text-rose-600 font-bold cursor-pointer">&times;</button>
                        </td>
                    </tr>
                </template>
            </table>

            <!-- F. PERNYATAAN -->
            <table>
                <tr>
                    <td colspan="4" class="band">F. TANDA TANGAN &amp; PERNYATAAN EKSPORTIR</td>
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
