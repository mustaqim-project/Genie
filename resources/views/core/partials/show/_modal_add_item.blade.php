<!-- Modal 2: Tambah Item Kargo Manual -->
<div id="modal-add-item" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-add-item').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-4xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-xs space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Item Kargo Manifes Manual</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Tambahkan pos tarif BTKI 8 digit dan rincian kuantitas kargo.</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-add-item').classList.add('hidden')" class="btn-apple-plain p-1.5 rounded-lg text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="{{ route('core.document.items.store', $shipment->id) }}" method="POST" class="space-y-3.5">
            @csrf
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pos Tarif HS Code (BTKI) <span class="text-rose-500">*</span></label>
                <input type="text" name="kode_hs" id="modal_kode_hs" onchange="lookupHsModal(this.value)" required placeholder="Contoh: 8452.29.00 / 8471.30.20" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                <div id="modal_hs_lartas_badge" class="hidden mt-1.5 p-2 rounded-xl text-[11px]"></div>
            </div>

            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Uraian Komoditas Barang <span class="text-rose-500">*</span></label>
                <input type="text" name="uraian_barang" required placeholder="Nama spesifikasi komoditas barang lengkap" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>

            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Dasar Hukum &amp; Catatan Pos Tarif</label>
                <input type="text" name="hs_legal_basis" placeholder="BTKI 2022 Pos 8452" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah Kemasan</label>
                    <input type="number" step="any" name="jumlah_kemasan" value="50" min="1" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs tabular-nums focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Kemasan</label>
                    <input type="text" name="jenis_kemasan" value="CTN" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs uppercase focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berat Bruto (Kg)</label>
                    <input type="number" step="any" name="berat_bruto" value="100.00" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs tabular-nums focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berat Netto (Kg)</label>
                    <input type="number" step="any" name="berat_netto" value="95.00" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs tabular-nums focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nilai FOB/CIF ({{ $shipment->currency }})</label>
                    <input type="number" step="any" name="nilai_fob" value="1000.00" required class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs font-mono tabular-nums focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3 bg-black/[0.02] dark:bg-white/[0.03] p-3 rounded-2xl border border-black/[0.06] dark:border-white/[0.06]">
                <div>
                    <label class="block font-medium text-slate-600 dark:text-slate-400 mb-1 text-[11px]">Bea Masuk (%)</label>
                    <input type="number" step="any" name="tarif_bm_persen" value="5.0" class="w-full px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
                <div>
                    <label class="block font-medium text-slate-600 dark:text-slate-400 mb-1 text-[11px]">PPN (%)</label>
                    <input type="number" step="any" name="tarif_ppn_persen" value="11.0" class="w-full px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
                <div>
                    <label class="block font-medium text-slate-600 dark:text-slate-400 mb-1 text-[11px]">PPh 22 (%)</label>
                    <input type="number" step="any" name="tarif_pph_persen" value="2.5" class="w-full px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white text-xs tabular-nums">
                </div>
            </div>

            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.06] flex items-center justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-add-item').classList.add('hidden')" class="btn-apple-gray px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-apple-filled px-5 py-2 text-xs">Simpan Item</button>
            </div>
        </form>
    </div>
</div>
