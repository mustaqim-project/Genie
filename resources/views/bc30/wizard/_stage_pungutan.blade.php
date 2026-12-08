<div class="space-y-4 text-xs">
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08] shadow-xs space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
            <div>
                <h3 class="font-bold text-sm text-slate-900 dark:text-white">Pungutan Ekspor (Bea Keluar &amp; Dana Sawit BPDPKS)</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Kalkulasi kewajiban fiskal pabean ekspor berdasarkan tarif BTKI &amp; PMK Bea Keluar.</p>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 font-bold font-mono text-[11px]">
                EXPORT DUTY MATRIX
            </span>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="p-4 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/10 space-y-1">
                <span class="text-[11px] text-slate-500 dark:text-slate-400 font-semibold">Total Nilai FOB IDR</span>
                <div class="text-base font-mono font-bold text-slate-900 dark:text-white tabular-nums" x-text="'Rp ' + formatInt(computedFobRupiah())"></div>
            </div>

            <div class="p-4 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/10 space-y-1">
                <span class="text-[11px] text-slate-500 dark:text-slate-400 font-semibold">Estimasi Bea Keluar (BK)</span>
                <div class="text-base font-mono font-bold text-amber-600 dark:text-amber-400 tabular-nums" x-text="'Rp ' + formatInt(computedTotalBk())"></div>
            </div>

            <div class="p-4 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/10 space-y-1">
                <span class="text-[11px] text-slate-500 dark:text-slate-400 font-semibold">Dana Sawit / BPDPKS</span>
                <div class="text-base font-mono font-bold text-slate-900 dark:text-white tabular-nums" x-text="'Rp ' + formatInt(computedTotalDanaSawit())"></div>
            </div>

            <div class="p-4 rounded-xl bg-emerald-50/80 dark:bg-emerald-950/30 border border-emerald-200/80 dark:border-emerald-800/50 space-y-1">
                <span class="text-[11px] text-emerald-800 dark:text-emerald-300 font-semibold">Total Pungutan Negara</span>
                <div class="text-lg font-mono font-bold text-emerald-700 dark:text-emerald-400 tabular-nums" x-text="'Rp ' + formatInt(computedTotalPungutan())"></div>
            </div>
        </div>

        <!-- Per-item Pungutan Breakdown -->
        <div class="overflow-x-auto rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-white/[0.03] text-slate-500 dark:text-slate-400 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-3 py-2">Seri</th>
                        <th class="px-3 py-2">HS Code</th>
                        <th class="px-3 py-2">Komoditas</th>
                        <th class="px-3 py-2 text-right">FOB IDR</th>
                        <th class="px-3 py-2 text-center">Tarif BK</th>
                        <th class="px-3 py-2 text-right">Nominal BK</th>
                        <th class="px-3 py-2 text-right">Dana Sawit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    <template x-for="(b, idx) in w.barang" :key="idx">
                        <tr>
                            <td class="px-3 py-2 font-mono font-bold">#<span x-text="idx + 1"></span></td>
                            <td class="px-3 py-2 font-mono text-[#0284c7]" x-text="formatHsCode(b.hs_code)"></td>
                            <td class="px-3 py-2 font-medium text-slate-800 dark:text-white truncate max-w-[200px]" x-text="b.uraian || '-'"></td>
                            <td class="px-3 py-2 text-right font-mono tabular-nums" x-text="'Rp ' + formatInt((parseFloat(b.fob)||0) * (parseFloat(w.transaksi.ndbm_kurs)||0))"></td>
                            <td class="px-3 py-2 text-center font-mono" x-text="(b.tarif_bk || 0) + '%'"></td>
                            <td class="px-3 py-2 text-right font-mono font-bold tabular-nums" x-text="'Rp ' + formatInt(Math.round(((parseFloat(b.tarif_bk)||0)/100) * (parseFloat(b.fob)||0) * (parseFloat(w.transaksi.ndbm_kurs)||0)))"></td>
                            <td class="px-3 py-2 text-right font-mono tabular-nums" x-text="'Rp ' + formatInt(parseFloat(b.nilai_dana_sawit)||0)"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-white/[0.02] border border-black/[0.06] dark:border-white/[0.06] flex items-center justify-between text-[11px]">
            <span class="text-slate-500">Status Kewajiban Pembayaran Billing Ekspor:</span>
            <template x-if="computedTotalPungutan() === 0">
                <span class="px-2.5 py-0.5 rounded-full font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                    BEBAS PUNGUTAN EKSPOR (NIHIL)
                </span>
            </template>
            <template x-if="computedTotalPungutan() > 0">
                <span class="px-2.5 py-0.5 rounded-full font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                    WAJIB BILLING MPN G3 (SSEBC)
                </span>
            </template>
        </div>
    </div>
</div>
