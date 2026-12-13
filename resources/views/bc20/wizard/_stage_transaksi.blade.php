<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 text-xs">
    <!-- Card 1: Harga -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.08] space-y-3">
        <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.06]">
            <h3 class="font-bold text-sm text-slate-900 dark:text-white">Harga</h3>
            <span class="px-2 py-0.5 rounded-lg bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60 text-[11px] font-semibold">
                &#9888; Pastikan valuta sesuai
            </span>
        </div>

        <div class="grid grid-cols-2 gap-2">
            <div>
                <label for="bc20_trx_valuta" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Valuta <span class="text-rose-500">*</span></label>
                <select id="bc20_trx_valuta" x-model="w.transaksi.kode_valuta" @change="fetchActiveKurs()" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-bold">
                    @foreach($refOptions['valuta'] as $code => $label)
                        <option value="{{ $code }}">{{ $code }}</option>
                    @endforeach
                    <template x-for="[code, label] in extraOptions('valuta', @js(array_keys($refOptions['valuta'] ?? [])))" :key="'val-' + code">
                        <option :value="code" x-text="code"></option>
                    </template>
                    <template x-if="w.transaksi.kode_valuta && !(refOptions.valuta || {})[w.transaksi.kode_valuta]">
                        <option :value="w.transaksi.kode_valuta" x-text="w.transaksi.kode_valuta"></option>
                    </template>
                </select>
            </div>
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label for="bc20_trx_kurs" class="inline-flex items-center gap-1 font-semibold text-slate-600 dark:text-slate-300">
                        <i data-lucide="lock" class="w-3 h-3 text-slate-400"></i>
                        <span>NDPBM (Kurs) <span class="text-rose-500">*</span></span>
                    </label>
                    <button type="button" @click="fetchActiveKurs(true, true)" :disabled="kursLoading || isReadOnly"
                            class="text-[11px] font-bold text-[#0284c7] hover:underline inline-flex items-center gap-1 cursor-pointer disabled:opacity-50"
                            title="Sinkronkan Kurs KMK resmi (terkunci dari edit manual untuk mencegah human error)">
                        <span x-text="kursLoading ? 'Memuat...' : '↻ Sync KMK'"></span>
                    </button>
                </div>
                <input id="bc20_trx_kurs" type="number" step="any" x-model.number="w.transaksi.ndbm_kurs" readonly tabindex="-1"
                       title="Terkunci - gunakan tombol Sync KMK atau ubah Valuta untuk sinkronisasi kurs resmi"
                       class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-100/90 dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 font-mono tabular-nums cursor-not-allowed select-none">
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate" x-show="kmkInfo?.nomor_kmk" x-text="(kmkInfo?.nomor_kmk || '') + (kmkInfo?.periode ? ' (' + kmkInfo.periode + ')' : '')"></div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Terkunci · hanya diperbarui via Sync KMK</div>
            </div>
        </div>

        <div>
            <label for="bc20_trx_jenis_nilai" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Jenis Transaksi <span class="text-rose-500">*</span></label>
            <select id="bc20_trx_jenis_nilai" x-model="w.transaksi.kode_jenis_nilai" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                @foreach($refOptions['jenis_transaksi'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="bc20_trx_incoterm" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Incoterm <span class="text-rose-500">*</span></label>
            <select id="bc20_trx_incoterm" x-model="w.transaksi.kode_incoterm" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-semibold">
                @foreach($refOptions['incoterm'] as $inc)
                    <option value="{{ $inc }}">{{ $inc }}</option>
                @endforeach
                <template x-for="[code] in extraOptions('incoterm', @js(array_values($refOptions['incoterm'] ?? [])))" :key="'inc-' + code">
                    <option :value="code" x-text="code"></option>
                </template>
                <template x-if="w.transaksi.kode_incoterm && !@js(array_values($refOptions['incoterm'] ?? [])).includes(w.transaksi.kode_incoterm) && !(refOptions.incoterm || []).includes?.(w.transaksi.kode_incoterm)">
                    <option :value="w.transaksi.kode_incoterm" x-text="w.transaksi.kode_incoterm"></option>
                </template>
            </select>
        </div>

        <div>
            <div class="flex items-center justify-between mb-1">
                <label for="bc20_trx_fob" class="block font-semibold text-slate-600 dark:text-slate-300">Harga Barang (<span x-text="w.transaksi.kode_valuta"></span>) <span class="text-rose-500">*</span></label>
                <button type="button" x-show="totalBarangFob() > 0 && Math.abs(Number(w.transaksi.fob || 0) - totalBarangFob()) > 0.01"
                        @click="applyHeaderFobFromBarang()"
                        class="text-[11px] font-bold text-[#0284c7] hover:underline cursor-pointer">
                    Samakan Barang (<span x-text="formatDecimal(totalBarangFob())"></span>)
                </button>
            </div>
            <input id="bc20_trx_fob" type="number" step="any" x-model.number="w.transaksi.fob" @input="recalculatePungutan()" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono font-bold tabular-nums">
        </div>

        <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04] border border-black/[0.06] dark:border-white/10">
            <span class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400">Nilai Pabean dalam Rupiah (CIF &times; NDPBM)</span>
            <div class="font-mono font-bold text-base text-[#0284c7] tabular-nums mt-0.5" x-text="'Rp ' + formatInt(computedCifRupiah())"></div>
        </div>
    </div>

    <!-- Card 2: Harga Lainnya -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.08] space-y-3">
        <div class="pb-2 border-b border-black/[0.06] dark:border-white/[0.06]">
            <h3 class="font-bold text-sm text-slate-900 dark:text-white">Harga Lainnya</h3>
        </div>

        <div>
            <label for="bc20_trx_biaya_tambah" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1" x-text="'Biaya penambahan - ' + w.transaksi.kode_valuta"></label>
            <input id="bc20_trx_biaya_tambah" type="number" step="any" x-model.number="w.transaksi.biaya_tambahan" @input="recalculatePungutan()" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono tabular-nums">
        </div>

        <div>
            <label for="bc20_trx_biaya_kurang" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1" x-text="'Biaya pengurang - ' + w.transaksi.kode_valuta"></label>
            <input id="bc20_trx_biaya_kurang" type="number" step="any" x-model.number="w.transaksi.biaya_pengurang" @input="recalculatePungutan()" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono tabular-nums">
        </div>

        <div>
            <label for="bc20_trx_freight" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1" x-text="'Freight - ' + w.transaksi.kode_valuta"></label>
            <input id="bc20_trx_freight" type="number" step="any" x-model.number="w.transaksi.freight" @input="recalculatePungutan()" class="w-full px-2.5 py-2 rounded-xl border-l-4 border-l-rose-500 border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono tabular-nums">
        </div>

        <div @click="$refs.freightUploadInput.click()"
             class="p-3 rounded-xl border border-dashed border-slate-300 dark:border-white/20 bg-slate-50/70 dark:bg-white/[0.02] hover:border-[#0284c7] transition-colors cursor-pointer flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center shrink-0">
                <i data-lucide="file-up" class="w-4 h-4"></i>
            </div>
            <div class="min-w-0">
                <div class="font-bold text-slate-800 dark:text-white text-[11px]">Unggah screenshot atau PDF freight</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Klik untuk memilih gambar / PDF bukti biaya freight</div>
            </div>
            <input type="file" x-ref="freightUploadInput" class="hidden" accept=".pdf,.png,.jpg,.jpeg,.webp" @change="handleWizardDocUpload($event, 'freight')">
        </div>

        <button type="button" x-show="w.transaksi.freight_document_id" @click="previewByDocId(w.transaksi.freight_document_id)"
                class="w-full py-1.5 rounded-xl bg-[#0284c7]/10 text-[#0284c7] font-semibold text-[11px] cursor-pointer">
            Lihat Pratinjau Bukti Freight
        </button>

        <div class="grid grid-cols-2 gap-2">
            <div>
                <label for="bc20_trx_kode_asuransi" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Asuransi</label>
                <select id="bc20_trx_kode_asuransi" x-model="w.transaksi.kode_asuransi" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                    <option value="LN">LUAR NEGERI</option>
                    <option value="DN">DALAM NEGERI</option>
                </select>
            </div>
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label for="bc20_trx_asuransi" class="block font-semibold text-slate-600 dark:text-slate-300" x-text="'Asuransi - ' + w.transaksi.kode_valuta"></label>
                    <button type="button" x-show="w.transaksi.kode_asuransi === 'LN' && Number(w.transaksi.fob || 0) > 0"
                            @click="applyDefaultInsuranceHalfPercent()"
                            class="text-[11px] font-bold text-[#0284c7] hover:underline cursor-pointer"
                            title="Hitung estimasi asuransi 0,5% dari FOB jika tanpa polis DN">
                        Est. 0,5%
                    </button>
                </div>
                <input id="bc20_trx_asuransi" type="number" step="any" x-model.number="w.transaksi.asuransi" @input="recalculatePungutan()" class="w-full px-2.5 py-2 rounded-xl border-l-4 border-l-rose-500 border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono tabular-nums">
            </div>
        </div>

        <div>
            <label for="bc20_trx_vd" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Voluntary declaration</label>
            <input id="bc20_trx_vd" type="number" step="any" x-model.number="w.transaksi.vd" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono tabular-nums">
        </div>
    </div>

    <!-- Card 3: Berat -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.08] space-y-4">
        <div class="pb-2 border-b border-black/[0.06] dark:border-white/[0.06]">
            <h3 class="font-bold text-sm text-slate-900 dark:text-white">Berat</h3>
        </div>

        <div>
            <label for="bc20_trx_bruto" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Berat Kotor (KGM) <span class="text-rose-500">*</span></label>
            <input id="bc20_trx_bruto" type="number" step="any" x-model.number="w.transaksi.bruto" class="w-full px-3 py-3 rounded-xl border-l-4 border-l-emerald-500 border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono text-lg font-bold tabular-nums">
        </div>

        <div>
            <label for="bc20_trx_netto" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Berat Bersih (KGM) <span class="text-rose-500">*</span></label>
            <input id="bc20_trx_netto" type="number" step="any" x-model.number="w.transaksi.netto" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono font-bold tabular-nums">
            <button type="button" @click="w.transaksi.netto = w.transaksi.bruto"
                    class="mt-2 text-[11px] font-semibold text-[#0284c7] hover:underline cursor-pointer">
                Samakan ke berat kotor
            </button>
            <p x-show="Number(w.transaksi.bruto || 0) < Number(w.transaksi.netto || 0)" x-cloak class="text-[11px] font-bold text-rose-600 dark:text-rose-400 mt-1">
                ⚠ Berat Kotor (Bruto) wajib lebih besar atau sama dengan Berat Bersih (Netto)!
            </p>
            <p x-show="Number(w.transaksi.bruto || 0) >= Number(w.transaksi.netto || 0) && parseFloat(w.transaksi.netto) !== parseFloat(w.transaksi.bruto)" class="text-[11px] text-amber-600 dark:text-amber-400 mt-1">
                Berat bersih berbeda dari berat kotor. Gunakan tombol di atas jika ingin menyamakan.
            </p>
        </div>
    </div>
</div>

