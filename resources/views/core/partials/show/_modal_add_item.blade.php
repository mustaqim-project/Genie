<!-- Modal 2: Tambah Item Kargo Manual -->
<div id="modal-add-item" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Tambah Item Kargo Manifes Manual">
    <div onclick="document.getElementById('modal-add-item').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-xs space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Item Kargo Manifes Manual</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Tambahkan pos tarif BTKI 8 digit dan rincian kuantitas kargo.</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-add-item').classList.add('hidden')" aria-label="Tutup modal tambah item" class="min-w-[44px] min-h-[44px] sm:min-w-[32px] sm:min-h-[32px] inline-flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="{{ route('core.document.items.store', $shipment->id) }}" method="POST" class="space-y-3.5">
            @csrf
            <div>
                <label for="modal_kode_hs" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pos Tarif HS Code (BTKI) <span class="text-rose-500">*</span></label>
                <input type="text" name="kode_hs" id="modal_kode_hs" onchange="lookupHsModal(this.value)" required placeholder="Contoh: 8452.29.00 / 8471.30.20" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                <div id="modal_hs_lartas_badge" class="hidden mt-1.5 p-2 rounded-xl text-[11px]"></div>
            </div>

            <div>
                <label for="add_item_uraian" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Uraian Komoditas Barang <span class="text-rose-500">*</span></label>
                <input id="add_item_uraian" type="text" name="uraian_barang" required placeholder="Nama spesifikasi komoditas barang lengkap" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>

            <div>
                <label for="add_item_legal" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Dasar Hukum &amp; Catatan Pos Tarif</label>
                <input id="add_item_legal" type="text" name="hs_legal_basis" placeholder="BTKI 2022 Pos 8452" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="add_item_jml_kemasan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah Kemasan</label>
                    <input id="add_item_jml_kemasan" type="number" step="any" name="jumlah_kemasan" value="50" min="1" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>
                <div>
                    <label for="add_item_jns_kemasan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Kemasan</label>
                    <input id="add_item_jns_kemasan" type="text" name="jenis_kemasan" value="CTN" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs uppercase focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="add_item_bruto" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berat Bruto (Kg)</label>
                    <input id="add_item_bruto" type="number" step="any" name="berat_bruto" value="100.00" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>
                <div>
                    <label for="add_item_netto" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berat Netto (Kg)</label>
                    <input id="add_item_netto" type="number" step="any" name="berat_netto" value="95.00" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>
                <div>
                    <label for="add_item_fob" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nilai FOB/CIF ({{ $shipment->currency }})</label>
                    <input id="add_item_fob" type="number" step="any" name="nilai_fob" value="1000.00" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono tabular-nums focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-black/[0.02] dark:bg-white/[0.03] p-3 rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
                <div>
                    <label for="add_item_bm" class="block font-medium text-slate-600 dark:text-slate-400 mb-1 text-[11px]">Bea Masuk (%)</label>
                    <input id="add_item_bm" type="number" step="any" name="tarif_bm_persen" value="5.0" class="w-full px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
                <div>
                    <label for="add_item_ppn" class="block font-medium text-slate-600 dark:text-slate-400 mb-1 text-[11px]">PPN (%)</label>
                    <input id="add_item_ppn" type="number" step="any" name="tarif_ppn_persen" value="11.0" class="w-full px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
                <div>
                    <label for="add_item_pph" class="block font-medium text-slate-600 dark:text-slate-400 mb-1 text-[11px]">PPh 22 (%)</label>
                    <input id="add_item_pph" type="number" step="any" name="tarif_pph_persen" value="2.5" class="w-full px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
            </div>

            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-add-item').classList.add('hidden')" class="btn-apple-gray !h-9 px-4 text-xs">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9 px-5 text-xs">Simpan Item</button>
            </div>
        </form>
    </div>
</div>
<script>
if (!window.__genieModalEscBound_addItem) {
    window.__genieModalEscBound_addItem = true;
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var m = document.getElementById('modal-add-item');
        if (m && !m.classList.contains('hidden')) m.classList.add('hidden');
    });
}
</script>
