<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08] shadow-xs space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
        <div>
            <h3 class="font-bold text-base text-slate-900 dark:text-white">Pungutan</h3>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Rincian kalkulasi Bea Masuk & Pajak Dalam Rangka Impor (PDRI) dari seluruh seri barang.</p>
        </div>
        <button type="button" @click="recalculatePungutan(true)"
                class="px-3.5 py-2 rounded-xl border border-[#0284c7]/30 text-[#0284c7] hover:bg-[#0284c7]/10 font-semibold text-xs inline-flex items-center gap-1.5 cursor-pointer">
            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
            <span>Generate Pungutan</span>
        </button>
    </div>

    <!-- Dasar Pengenaan Pajak & Ringkasan Fiskal -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06]">
            <span class="block text-[11px] font-semibold text-slate-500 uppercase">Total CIF (<span x-text="w.transaksi.kode_valuta"></span>)</span>
            <span class="font-mono font-bold text-sm text-slate-900 dark:text-white tabular-nums" x-text="w.transaksi.kode_valuta + ' ' + formatDecimal(computedCifValuta())"></span>
        </div>
        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06]">
            <span class="block text-[11px] font-semibold text-slate-500 uppercase">Nilai Pabean (IDR)</span>
            <span class="font-mono font-bold text-sm text-slate-900 dark:text-white tabular-nums" x-text="'Rp ' + formatInt(computedCifRupiah())"></span>
        </div>
        <div class="p-3.5 rounded-xl bg-sky-50/70 dark:bg-sky-950/30 border border-sky-200/80 dark:border-sky-800/50">
            <span class="block text-[11px] font-bold text-[#0284c7] uppercase">Total Dibayar (MPN G3)</span>
            <span class="font-mono font-semibold text-sm text-[#0284c7] tabular-nums" x-text="'Rp ' + formatInt(pungutan.TOTAL?.dibayar || 0)"></span>
        </div>
        <div class="p-3.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200/80 dark:border-emerald-800/50">
            <span class="block text-[11px] font-bold text-emerald-700 dark:text-emerald-400 uppercase">Total Fasilitas / Bebas</span>
            <span class="font-mono font-bold text-sm text-emerald-700 dark:text-emerald-300 tabular-nums" x-text="'Rp ' + formatInt(totalPungutanFasilitas())"></span>
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
        <table class="w-full text-xs text-right">
            <thead class="bg-slate-50 dark:bg-white/[0.03] text-slate-600 dark:text-slate-300 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                <tr>
                    <th class="px-4 py-3 text-left">Jenis Pungutan</th>
                    <th class="px-4 py-3">Dibayar</th>
                    <th class="px-4 py-3">Ditanggung Pemerintah</th>
                    <th class="px-4 py-3">Ditunda</th>
                    <th class="px-4 py-3">Tidak Dipungut</th>
                    <th class="px-4 py-3">Dibebaskan</th>
                    <th class="px-4 py-3">Sudah Dilunasi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] font-mono tabular-nums">
                <template x-for="rowKey in ['PPH', 'PPN', 'BM', 'TOTAL']" :key="rowKey">
                    <tr :class="rowKey === 'TOTAL' ? 'bg-slate-50/80 dark:bg-white/[0.04] font-bold' : 'hover:bg-slate-50/40 dark:hover:bg-white/[0.02]'">
                        <td class="px-4 py-3.5 text-left font-sans font-bold text-slate-800 dark:text-white" x-text="rowKey"></td>
                        <td class="px-4 py-3.5 text-[#0284c7] font-semibold" x-text="formatInt(pungutan[rowKey]?.dibayar || 0)"></td>
                        <td class="px-4 py-3.5 text-slate-600 dark:text-slate-300" x-text="formatInt(pungutan[rowKey]?.ditanggung_pemerintah || 0)"></td>
                        <td class="px-4 py-3.5 text-slate-600 dark:text-slate-300" x-text="formatInt(pungutan[rowKey]?.ditunda || 0)"></td>
                        <td class="px-4 py-3.5 text-slate-600 dark:text-slate-300" x-text="formatInt(pungutan[rowKey]?.tidak_dipungut || 0)"></td>
                        <td class="px-4 py-3.5 text-slate-600 dark:text-slate-300" x-text="formatInt(pungutan[rowKey]?.dibebaskan || 0)"></td>
                        <td class="px-4 py-3.5 text-slate-600 dark:text-slate-300" x-text="formatInt(pungutan[rowKey]?.sudah_dilunasi || 0)"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</div>

