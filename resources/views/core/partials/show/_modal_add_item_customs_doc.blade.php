<!-- Modal 6: Tambah Dokumen Khusus / Perizinan Lartas Baru -->
<div id="modal-add-item-customs-doc" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-add-item-customs-doc').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-xs space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Dokumen Khusus / Izin Lartas</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Hubungkan surat izin atau perizinan khusus instansi dengan item kargo.</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-add-item-customs-doc').classList.add('hidden')" class="btn-apple-plain p-1.5 rounded-lg text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="{{ route('core.document.item-document.store', $shipment->id) }}" method="POST" enctype="multipart/form-data" class="space-y-3.5">
            @csrf

            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pilih Item Barang Terkait <span class="text-rose-500">*</span></label>
                <select name="shipment_item_id" id="add_doc_item_id" required class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white text-xs font-semibold focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">-- Pilih Barang Manifes --</option>
                    @foreach($shipment->items as $it)
                        <option value="{{ $it->id }}">
                            [{{ $it->kode_hs }}] {{ Str::limit($it->uraian_barang, 45) }} ({{ number_format($it->jumlah_kemasan) }} {{ $it->jenis_kemasan }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis &amp; Kode Dokumen Pabean <span class="text-rose-500">*</span></label>
                <select id="preset_doc_selector" onchange="applyCustomsDocPreset(this.value)" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs font-medium mb-2">
                    <option value="">-- Pilih Rekomendasi Jenis Dokumen --</option>
                    <option value="861|Laporan Surveyor (LS Kemendag)|Kementerian Perdagangan / Surveyor">861 - Laporan Surveyor (LS Kemendag)</option>
                    <option value="860|Persetujuan Impor (PI Kemendag)|Kementerian Perdagangan">860 - Persetujuan Impor (PI Kemendag)</option>
                    <option value="810|Sertifikat Standar Nasional Indonesia (SNI)|BSN / LSPro">810 - Sertifikat Standar Nasional Indonesia (SNI)</option>
                    <option value="853|Sertifikat Alat Telekomunikasi (SDPPI)|Kementerian Kominfo">853 - Sertifikat Alat Telekomunikasi (SDPPI)</option>
                    <option value="880|Dokumen V-Legal (SVLK)|Kementerian Lingkungan Hidup dan Kehutanan">880 - Dokumen V-Legal Kayu / Kehutanan (KLHK)</option>
                    <option value="854|Sertifikat Karantina Tumbuhan (KT-9)|Badan Karantina Indonesia">854 - Karantina Tumbuhan / Fitosanitari (Barantan)</option>
                    <option value="852|Sertifikat Karantina Hewan (KH-12)|Badan Karantina Indonesia">852 - Karantina Hewan / Veteriner (Barantan)</option>
                    <option value="856|Sertifikat Karantina Ikan (KI-D12)|Badan Karantina Indonesia">856 - Karantina Ikan / Mutu (Barantan)</option>
                    <option value="999|Dokumen Khusus Lainnya (COA/MSDS/Form E)|Instansi Penerbit">999 - Dokumen Khusus Lainnya (COA / MSDS / Form E)</option>
                </select>
            </div>

            <div class="grid grid-cols-3 gap-2.5">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Dokumen <span class="text-rose-500">*</span></label>
                    <input type="text" name="kode_dokumen" id="add_doc_kode" required placeholder="861 / 999" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white font-mono text-xs">
                </div>
                <div class="col-span-2">
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Resmi Dokumen <span class="text-rose-500">*</span></label>
                    <input type="text" name="nama_dokumen" id="add_doc_nama" required placeholder="Contoh: Laporan Surveyor" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs">
                </div>
            </div>

            <div>
                <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Instansi Penerbit</label>
                <input type="text" name="instansi_penerbit" id="add_doc_instansi" placeholder="Kementerian Perdagangan / Sucofindo" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Nomor Dokumen / Izin</label>
                    <input type="text" name="nomor_dokumen" placeholder="Contoh: LS-90281/KMD/X/2026" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white font-mono text-xs">
                </div>
                <div>
                    <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Tanggal Dokumen</label>
                    <input type="date" name="tanggal_dokumen" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs">
                </div>
            </div>

            <div>
                <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Unggah Berkas Fisik (PDF / Gambar) <span class="text-slate-400 font-normal">(Opsional)</span></label>
                <input type="file" name="document_file" accept=".pdf,.png,.jpg,.jpeg,.xlsx,.xls"
                       class="text-xs text-slate-500 dark:text-slate-400 w-full file:mr-2 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7] file:text-white hover:file:bg-[#0062CC]">
            </div>

            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.06] flex items-center justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-add-item-customs-doc').classList.add('hidden')" class="btn-apple-gray px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-apple-filled px-5 py-2 text-xs">Simpan Dokumen</button>
            </div>
        </form>
    </div>
</div>
