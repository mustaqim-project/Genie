<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08] space-y-5 text-xs">
    <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
        <h3 class="font-bold text-base text-slate-900 dark:text-white">Pernyataan</h3>
        <button type="button" @click="syncPernyataan()" :disabled="isReadOnly"
                class="px-3.5 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-50 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 font-semibold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50">
            <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-[#0284c7]"></i>
            <span>Sync Pernyataan</span>
        </button>
    </div>

    <div class="p-4 sm:p-5 rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] text-slate-700 dark:text-slate-200 space-y-2 leading-relaxed">
        <p class="font-semibold">Dengan ini saya menyatakan:</p>
        <ol class="list-decimal list-inside space-y-1.5">
            <li>bertanggung jawab atas kebenaran hal-hal yang diberitahukan dalam dokumen ini dan keabsahan dokumen pelengkap pabean yang menjadi dasar pembuatan dokumen ini; dan</li>
            <li>apabila dalam jangka waktu paling lambat 1 (satu) hari setelah tanggal pemberitahuan kesiapan barang, saya tidak hadir untuk menyaksikan pemeriksaan fisik, maka saya menguasakan penyaksian kepada pengusaha TPS dengan resiko dan biaya menjadi tanggung jawab saya.</li>
        </ol>
    </div>

    <div class="pt-4 border-t border-black/[0.06] dark:border-white/[0.06] space-y-4">
        <h4 class="font-bold text-sm text-slate-900 dark:text-white">Informasi Penandatanganan</h4>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
                <label for="bc20_ttd_nama" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama</label>
                <input id="bc20_ttd_nama" type="text" x-model="w.pernyataan.nama_ttd" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-semibold">
            </div>
            <div>
                <label for="bc20_ttd_tgl" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Tanggal</label>
                <input id="bc20_ttd_tgl" type="date" x-model="w.pernyataan.tanggal_ttd" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white tabular-nums">
            </div>
            <div>
                <label for="bc20_ttd_kota" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Tempat</label>
                <input id="bc20_ttd_kota" type="text" x-model="w.pernyataan.kota_ttd" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-semibold">
            </div>
            <div>
                <label for="bc20_ttd_jabatan" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Jabatan</label>
                <input id="bc20_ttd_jabatan" type="text" x-model="w.pernyataan.jabatan_ttd" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-semibold">
            </div>
        </div>
    </div>

    <!-- Audit Kepatuhan & Pre-Check CEISA 4.0 -->
    <div class="pt-4 border-t border-black/[0.06] dark:border-white/[0.06] space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
            <div>
                <h4 class="font-bold text-sm text-slate-900 dark:text-white flex items-center gap-2">
                    <span>Audit Kepatuhan &amp; Rekonsiliasi CEISA 4.0</span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-bold tabular-nums"
                          :class="(compliance?.errors?.length || 0) === 0 ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300'"
                          x-text="(compliance?.score ?? 100) + '% Siap'"></span>
                </h4>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Validasi silang otomatis seluruh Tahap 1 s.d. 9 sebelum dikirim ke gateway DJBC.</p>
            </div>
            <button type="button" @click="runComplianceCheck()" :disabled="complianceChecking"
                    class="px-3.5 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white font-semibold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50">
                <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
                <span x-text="complianceChecking ? 'Mengaudit...' : 'Jalankan Audit Kepatuhan'"></span>
            </button>
        </div>

        <template x-if="compliance?.errors && compliance.errors.length > 0">
            <div class="space-y-2">
                <div class="text-[11px] font-bold text-rose-700 dark:text-rose-300 tracking-normal">Temuan Wajib Diperbaiki (Pemblokir CEISA)</div>
                <template x-for="(err, eIdx) in compliance.errors" :key="eIdx">
                    <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-900/50 flex items-center justify-between gap-2 text-rose-800 dark:text-rose-200">
                        <span x-text="err.message"></span>
                        <button type="button" @click="goToStep(err.stage)"
                                class="px-2.5 py-1 rounded-lg bg-rose-600 text-white text-[11px] font-bold shrink-0 cursor-pointer hover:bg-rose-700"
                                x-text="'Perbaiki Tahap ' + err.stage"></button>
                    </div>
                </template>
            </div>
        </template>

        <template x-if="compliance?.warnings && compliance.warnings.length > 0">
            <div class="space-y-2">
                <div class="text-[11px] font-bold text-amber-700 dark:text-amber-300 tracking-normal">Catatan Audit &amp; Peringatan</div>
                <template x-for="(warn, wIdx) in compliance.warnings" :key="wIdx">
                    <div class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900/50 flex items-center justify-between gap-2 text-amber-800 dark:text-amber-200">
                        <span x-text="warn.message"></span>
                        <button type="button" @click="goToStep(warn.stage)"
                                class="px-2.5 py-1 rounded-lg bg-amber-600 text-white text-[11px] font-bold shrink-0 cursor-pointer hover:bg-amber-700"
                                x-text="'Cek Tahap ' + warn.stage"></button>
                    </div>
                </template>
            </div>
        </template>

        <template x-if="(!compliance?.errors || compliance.errors.length === 0) && (!compliance?.warnings || compliance.warnings.length === 0)">
            <div class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/40 text-emerald-800 dark:text-emerald-300 font-semibold flex items-center gap-2">
                <i data-lucide="check-circle-2" class="w-4 h-4 shrink-0"></i>
                <span>Seluruh persyaratan utama &amp; rekonsiliasi header-barang BC 2.0 telah lolos audit lokal. Klik Simpan &amp; Selesai untuk menyimpan.</span>
            </div>
        </template>
    </div>
</div>

