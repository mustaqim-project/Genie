<div class="space-y-4 text-xs">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- Card 1: Valuta, Kurs KMK & Nilai FOB -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.08] space-y-3">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.06]">
                <h3 class="font-bold text-sm text-slate-900 dark:text-white">Nilai Ekspor (FOB)</h3>
                <button type="button" @click="fetchActiveKurs(true)" :disabled="kursLoading || isReadOnly"
                        class="px-2.5 py-1 rounded-lg bg-[#0284c7]/10 hover:bg-[#0284c7]/20 text-[#0284c7] font-bold text-[11px] inline-flex items-center gap-1 cursor-pointer disabled:opacity-50">
                    <i data-lucide="refresh-cw" class="w-3 h-3" :class="kursLoading ? 'animate-spin' : ''"></i>
                    <span x-text="kursLoading ? 'Sync...' : 'Sync Kurs KMK'"></span>
                </button>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label for="bc30_trx_valuta" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Valuta <span class="text-rose-500">*</span></label>
                    <select id="bc30_trx_valuta" x-model="w.transaksi.kode_valuta" :disabled="isReadOnly" @change="fetchActiveKurs(true)" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-bold">
                        @foreach(($refOptions['valuta'] ?? ['USD' => 'USD', 'EUR' => 'EUR', 'SGD' => 'SGD', 'JPY' => 'JPY', 'CNY' => 'CNY', 'IDR' => 'IDR']) as $code => $label)
                            <option value="{{ $code }}">{{ $code }}</option>
                        @endforeach
                        <template x-for="[code] in extraOptions('valuta', @js(array_keys($refOptions['valuta'] ?? [])))" :key="'v30-' + code">
                            <option :value="code" x-text="code"></option>
                        </template>
                        <template x-if="w.transaksi.kode_valuta && !(refOptions.valuta || {})[w.transaksi.kode_valuta]">
                            <option :value="w.transaksi.kode_valuta" x-text="w.transaksi.kode_valuta"></option>
                        </template>
                    </select>
                </div>
                <div>
                    <label for="bc30_trx_kurs" class="inline-flex items-center gap-1 font-semibold text-slate-600 dark:text-slate-300 mb-1">
                        <i data-lucide="lock" class="w-3 h-3 text-slate-400"></i>
                        <span>NDPBM (Kurs KMK) <span class="text-rose-500">*</span></span>
                    </label>
                    <input id="bc30_trx_kurs" type="number" step="any" x-model.number="w.transaksi.ndbm_kurs" readonly tabindex="-1"
                           title="Terkunci - gunakan tombol Sync Kurs KMK atau ubah Valuta untuk sinkronisasi kurs resmi"
                           class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-100/90 dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 font-mono tabular-nums cursor-not-allowed select-none">
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Terkunci · hanya diperbarui via Sync Kurs KMK</div>
                </div>
            </div>

            <div>
                <label for="bc30_trx_incoterm" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Cara Penyerahan (Incoterm) <span class="text-rose-500">*</span></label>
                <select id="bc30_trx_incoterm" x-model="w.transaksi.kode_incoterm" :disabled="isReadOnly" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-semibold">
                    @foreach(($refOptions['incoterm'] ?? ['FOB', 'CFR', 'CIF', 'EXW', 'FCA', 'CIP', 'DAP', 'DDP']) as $inc)
                        <option value="{{ $inc }}">{{ $inc }}</option>
                    @endforeach
                    <template x-for="[code] in extraOptions('incoterm', @js(array_values($refOptions['incoterm'] ?? [])))" :key="'i30-' + code">
                        <option :value="code" x-text="code"></option>
                    </template>
                    <template x-if="w.transaksi.kode_incoterm && !@js(array_values($refOptions['incoterm'] ?? [])).includes(w.transaksi.kode_incoterm) && !(refOptions.incoterm || []).includes?.(w.transaksi.kode_incoterm)">
                        <option :value="w.transaksi.kode_incoterm" x-text="w.transaksi.kode_incoterm"></option>
                    </template>
                </select>
            </div>

            <div>
                <label for="bc30_trx_fob" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Total Nilai FOB (<span x-text="w.transaksi.kode_valuta"></span>) <span class="text-rose-500">*</span></label>
                <input id="bc30_trx_fob" type="number" step="any" x-model.number="w.transaksi.fob" :disabled="isReadOnly" @input="recalculatePungutan()" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono font-bold tabular-nums">
            </div>

            <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04] border border-black/[0.06] dark:border-white/10">
                <span class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400">Nilai Ekspor IDR (FOB &times; NDPBM)</span>
                <div class="font-mono font-bold text-base text-[#0284c7] tabular-nums mt-0.5" x-text="'Rp ' + formatInt(computedFobRupiah())"></div>
            </div>
        </div>

        <!-- Card 2: Komponen Nilai Tambahan -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.08] space-y-3">
            <div class="pb-2 border-b border-black/[0.06] dark:border-white/[0.06]">
                <h3 class="font-bold text-sm text-slate-900 dark:text-white">Komponen Nilai Tambahan</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Diisi bila menggunakan Incoterm CFR/CIF atau jasa maklon.</p>
            </div>

            <div>
                <label for="bc30_trx_freight" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Freight (Biaya Tambang)</label>
                <input id="bc30_trx_freight" type="number" step="any" x-model.number="w.transaksi.freight" :disabled="isReadOnly" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono tabular-nums">
            </div>

            <div>
                <label for="bc30_trx_asuransi" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Asuransi Ekspor</label>
                <input id="bc30_trx_asuransi" type="number" step="any" x-model.number="w.transaksi.asuransi" :disabled="isReadOnly" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono tabular-nums">
            </div>

            <div>
                <label for="bc30_trx_maklon" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nilai Maklon (Jasa Pengerjaan)</label>
                <input id="bc30_trx_maklon" type="number" step="any" x-model.number="w.transaksi.nilai_maklon" :disabled="isReadOnly" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono tabular-nums">
            </div>
        </div>

        <!-- Card 3: Bank Devisa Hasil Ekspor (DHE) -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.08] space-y-3">
            <div class="pb-2 border-b border-black/[0.06] dark:border-white/[0.06]">
                <h3 class="font-bold text-sm text-slate-900 dark:text-white">Bank Devisa (DHE) <span class="text-rose-500">*</span></h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Bank penerima Devisa Hasil Ekspor wajib sesuai PP DHE SDA/Non-SDA.</p>
            </div>

            <div class="flex flex-wrap gap-1.5 text-[11px]">
                <button type="button" :disabled="isReadOnly" @click="w.transaksi.bank_kode='BMRI'; w.transaksi.bank_nama='PT BANK MANDIRI (PERSERO) TBK'" class="px-2 py-1 rounded-lg bg-slate-100 dark:bg-white/10 hover:bg-slate-200 font-mono font-bold cursor-pointer">BMRI</button>
                <button type="button" :disabled="isReadOnly" @click="w.transaksi.bank_kode='BBCA'; w.transaksi.bank_nama='PT BANK CENTRAL ASIA TBK'" class="px-2 py-1 rounded-lg bg-slate-100 dark:bg-white/10 hover:bg-slate-200 font-mono font-bold cursor-pointer">BBCA</button>
                <button type="button" :disabled="isReadOnly" @click="w.transaksi.bank_kode='BBNI'; w.transaksi.bank_nama='PT BANK NEGARA INDONESIA (PERSERO) TBK'" class="px-2 py-1 rounded-lg bg-slate-100 dark:bg-white/10 hover:bg-slate-200 font-mono font-bold cursor-pointer">BBNI</button>
                <button type="button" :disabled="isReadOnly" @click="w.transaksi.bank_kode='BBRI'; w.transaksi.bank_nama='PT BANK RAKYAT INDONESIA (PERSERO) TBK'" class="px-2 py-1 rounded-lg bg-slate-100 dark:bg-white/10 hover:bg-slate-200 font-mono font-bold cursor-pointer">BBRI</button>
            </div>

            <div>
                <label for="bc30_trx_bank_kode" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Kode Bank DHE <span class="text-rose-500">*</span></label>
                <input id="bc30_trx_bank_kode" type="text" x-model="w.transaksi.bank_kode"
                       @input="w.transaksi.bank_kode = ($event.target.value || '').toUpperCase()"
                       :disabled="isReadOnly" placeholder="BMRI / BBCA / BBNI"
                       class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-mono font-bold">
            </div>

            <div>
                <label for="bc30_trx_bank_nama" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Bank Devisa</label>
                <input id="bc30_trx_bank_nama" type="text" x-model="w.transaksi.bank_nama" :disabled="isReadOnly" placeholder="PT BANK MANDIRI (PERSERO) TBK" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-semibold">
            </div>
        </div>
    </div>

    <!-- Bar Rekonsiliasi Header vs Barang -->
    <div class="p-3.5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-3 text-[11px]">
        <div class="flex flex-wrap items-center gap-3 font-mono">
            <span>Total FOB Barang: <strong class="text-slate-900 dark:text-white" x-text="(w.transaksi.kode_valuta || 'USD') + ' ' + formatNumber(totalBarangFob())"></strong></span>
            <span class="text-slate-300 dark:text-slate-700">|</span>
            <span>FOB Header: <strong class="text-[#0284c7]" x-text="(w.transaksi.kode_valuta || 'USD') + ' ' + formatNumber(w.transaksi.fob || 0)"></strong></span>
        </div>
        <button type="button"
                x-show="!isReadOnly && totalBarangFob() > 0 && Math.abs(totalBarangFob() - Number(w.transaksi.fob || 0)) > 0.01"
                @click="applyHeaderFobFromBarang()"
                class="px-3 py-1.5 rounded-xl bg-amber-100 dark:bg-amber-950/60 hover:bg-amber-200 dark:hover:bg-amber-900/60 text-amber-900 dark:text-amber-300 font-bold cursor-pointer">
            Samakan FOB Header dari Total Barang
        </button>
    </div>
</div>
