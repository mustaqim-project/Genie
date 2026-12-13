<!-- Modal 4: Edit Item Manifes & Koreksi HS Code -->
<div id="modal-edit-item" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Koreksi dan Sunting Rincian Barang">
    <div onclick="document.getElementById('modal-edit-item').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-xs space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Koreksi &amp; Sunting Rincian Barang</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Edit uraian komoditas, pos tarif HS Code, dan nilai barang.</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-edit-item').classList.add('hidden')" aria-label="Tutup modal edit item" class="min-w-[44px] min-h-[44px] sm:min-w-[32px] sm:min-h-[32px] inline-flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="form-edit-item" method="POST" class="space-y-3.5">
            @csrf
            @method('PUT')
            <div>
                <label for="edit_item_kode_hs" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pos Tarif HS Code (BTKI) <span class="text-rose-500">*</span></label>
                <div class="flex flex-col sm:flex-row gap-2">
                    <input type="text" name="kode_hs" id="edit_item_kode_hs" onchange="lookupEditHsModal(this.value)" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    <button type="button" onclick="lookupEditHsModal(document.getElementById('edit_item_kode_hs').value)" class="btn-apple-gray !h-9 px-3.5 text-xs shrink-0">Cek Tarif &amp; Lartas</button>
                </div>
                <div id="edit_hs_lartas_badge" class="hidden mt-1.5 p-2 rounded-xl text-[11px]"></div>
            </div>

            <div>
                <label for="edit_item_uraian_barang" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Uraian Komoditas Barang <span class="text-rose-500">*</span></label>
                <input type="text" name="uraian_barang" id="edit_item_uraian_barang" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="edit_item_hs_legal_basis" class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Dasar Hukum &amp; Catatan Pos Tarif</label>
                    <input type="text" name="hs_legal_basis" id="edit_item_hs_legal_basis" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                </div>
                <div>
                    <label for="edit_item_negara_asal" class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Negara Asal (2-Letter ISO)</label>
                    <input type="text" name="negara_asal" id="edit_item_negara_asal" maxlength="2" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs uppercase">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="edit_item_jumlah_kemasan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah Kemasan</label>
                    <input type="number" step="any" name="jumlah_kemasan" id="edit_item_jumlah_kemasan" min="1" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
                <div>
                    <label for="edit_item_jenis_kemasan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Kemasan</label>
                    <input type="text" name="jenis_kemasan" id="edit_item_jenis_kemasan" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs uppercase">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="edit_item_berat_bruto" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berat Bruto (Kg)</label>
                    <input type="number" step="any" name="berat_bruto" id="edit_item_berat_bruto" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
                <div>
                    <label for="edit_item_berat_netto" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berat Netto (Kg)</label>
                    <input type="number" step="any" name="berat_netto" id="edit_item_berat_netto" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
                <div>
                    <label for="edit_item_nilai_fob" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nilai FOB/CIF ({{ $shipment->currency }})</label>
                    <input type="number" step="any" name="nilai_fob" id="edit_item_nilai_fob" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono tabular-nums">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-black/[0.02] dark:bg-white/[0.03] p-3 rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
                <div>
                    <label for="edit_item_tarif_bm_persen" class="block font-medium text-slate-600 dark:text-slate-400 mb-1 text-[11px]">Bea Masuk (%)</label>
                    <input type="number" step="any" name="tarif_bm_persen" id="edit_item_tarif_bm_persen" class="w-full px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
                <div>
                    <label for="edit_item_tarif_ppn_persen" class="block font-medium text-slate-600 dark:text-slate-400 mb-1 text-[11px]">PPN (%)</label>
                    <input type="number" step="any" name="tarif_ppn_persen" id="edit_item_tarif_ppn_persen" class="w-full px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
                <div>
                    <label for="edit_item_tarif_pph_persen" class="block font-medium text-slate-600 dark:text-slate-400 mb-1 text-[11px]">PPh 22 (%)</label>
                    <input type="number" step="any" name="tarif_pph_persen" id="edit_item_tarif_pph_persen" class="w-full px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
            </div>

            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-edit-item').classList.add('hidden')" class="btn-apple-gray !h-9 px-4 text-xs">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9 px-5 text-xs">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
<script>
if (!window.__genieModalEscBound_editItem) {
    window.__genieModalEscBound_editItem = true;
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var m = document.getElementById('modal-edit-item');
        if (m && !m.classList.contains('hidden')) m.classList.add('hidden');
    });
}
</script>
