<!-- Modal 3: Lengkapi / Perbarui Dokumen Tambahan & Izin Lartas -->
<div id="modal-fulfill-item-doc" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Lengkapi Dokumen Perizinan Lartas">
    <div onclick="document.getElementById('modal-fulfill-item-doc').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-xs space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Lengkapi Dokumen Perizinan Lartas</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Input nomor dokumen, tanggal terbit, dan unggah berkas izin resmi.</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-fulfill-item-doc').classList.add('hidden')" aria-label="Tutup modal lengkapi dokumen" class="min-w-[44px] min-h-[44px] sm:min-w-[32px] sm:min-h-[32px] inline-flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="form-fulfill-item-doc" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div class="bg-black/[0.02] dark:bg-white/[0.03] p-3.5 rounded-xl border border-black/[0.06] dark:border-white/[0.08] space-y-1.5 text-[11px]">
                <div class="flex items-center gap-2">
                    <span id="fulfill_doc_code_badge" class="font-mono font-bold text-amber-700 dark:text-amber-300 text-[11px]">861</span>
                    <strong id="fulfill_doc_name" class="text-slate-800 dark:text-white text-xs font-semibold">Laporan Surveyor (LS Kemendag)</strong>
                </div>
                <div class="text-slate-500 dark:text-slate-400 text-[11px]" id="fulfill_doc_instansi">Kementerian Perdagangan / Surveyor</div>
                <div class="pt-1.5 border-t border-black/[0.06] dark:border-white/[0.08] text-slate-600 dark:text-slate-300 flex justify-between gap-2">
                    <span>Pos Tarif: <strong id="fulfill_item_hs" class="font-mono text-[#0284c7] dark:text-[#0A84FF]">8504.40.90</strong></span>
                    <span id="fulfill_item_name" class="truncate max-w-[200px] text-right font-medium">Power Inverter</span>
                </div>
            </div>

            <div>
                <label for="fulfill_nomor_dokumen" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Dokumen / Surat Izin <span class="text-rose-500">*</span></label>
                <input type="text" name="nomor_dokumen" id="fulfill_nomor_dokumen" required placeholder="Contoh: LS-08912/KMD/X/2026 atau PI-98218-E" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>

            <div>
                <label for="fulfill_tanggal_dokumen" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Dokumen / Surat Izin <span class="text-rose-500">*</span></label>
                <input type="date" name="tanggal_dokumen" id="fulfill_tanggal_dokumen" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>

            <div>
                <label for="fulfill_doc_file" class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Unggah Berkas Fisik (PDF / Gambar) <span class="text-slate-400 font-normal">(Opsional)</span></label>
                <input id="fulfill_doc_file" type="file" name="document_file" class="text-xs text-slate-600 dark:text-slate-300 w-full file:mr-2 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-[11px] file:font-semibold file:bg-black/5 dark:file:bg-white/10 file:text-slate-700 dark:file:text-slate-200 hover:file:bg-black/10">
                <p id="fulfill_current_file" class="text-[11px] text-[#0284c7] dark:text-[#0A84FF] mt-1 hidden"></p>
            </div>

            <div>
                <label for="fulfill_catatan" class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Catatan Tambahan / Keterangan</label>
                <input type="text" name="catatan" id="fulfill_catatan" placeholder="Masa berlaku s.d 31 Des 2026" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>

            @can('document.verify')
            <div>
                <label for="fulfill_status" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Status Verifikasi Dokumen</label>
                <select name="status" id="fulfill_status" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-semibold">
                    <option value="UPLOADED">UPLOADED (Menunggu Verifikasi)</option>
                    <option value="VERIFIED">VERIFIED (Disetujui Sah)</option>
                    <option value="MISSING">MISSING (Belum Lengkap)</option>
                </select>
            </div>
            @endcan

            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-fulfill-item-doc').classList.add('hidden')" class="btn-apple-gray !h-9 px-4 text-xs">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9 px-5 text-xs">Simpan Dokumen</button>
            </div>
        </form>
    </div>
</div>
<script>
if (!window.__genieModalEscBound_fulfillItemDoc) {
    window.__genieModalEscBound_fulfillItemDoc = true;
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var m = document.getElementById('modal-fulfill-item-doc');
        if (m && !m.classList.contains('hidden')) m.classList.add('hidden');
    });
}
</script>
