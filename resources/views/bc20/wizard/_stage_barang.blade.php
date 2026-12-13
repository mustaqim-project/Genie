<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08] space-y-4 text-xs">
    <!-- Quick Warning & 1-Click Upload Dokumen Izin Lartas -->
    <div x-show="getRequiredLartasDocs().some(r => !r.isFulfilled)" x-cloak class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 space-y-2">
        <div class="flex items-center gap-2 text-amber-900 dark:text-amber-200 font-bold">
            <i data-lucide="shield-alert" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0"></i>
            <span>Terdapat barang Lartas yang membutuhkan dokumen perizinan K/L — klik untuk langsung upload (jenis dokumen terisi otomatis):</span>
        </div>
        <div class="flex flex-wrap gap-1.5">
            <template x-for="req in getRequiredLartasDocs().filter(r => !r.isFulfilled)" :key="'brg20-' + req.key">
                <button type="button" @click="openLartasUploadModal(req)" :disabled="isReadOnly"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white dark:bg-[#1C1C1E] hover:bg-sky-50 dark:hover:bg-sky-950/50 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-200 font-semibold text-[11px] cursor-pointer disabled:opacity-50 transition-colors">
                    <span class="font-mono font-bold text-[#0284c7]" x-text="req.kode_dokumen"></span>
                    <span x-text="req.nama_dokumen"></span>
                    <span class="text-[#0284c7] font-bold">+ Upload</span>
                </button>
            </template>
        </div>
    </div>

    <!-- Top Live BTKI Database Search Bar (Pencarian Cepat Pos Tarif) -->
    <div class="space-y-1.5 relative">
        <div class="flex items-center justify-between">
            <label for="bc20_btki_search_input" class="block font-bold text-slate-800 dark:text-slate-100 text-xs">Lihat Database Pos Tarif (BTKI 2022)</label>
            <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">11.574 Pos Tarif Resmi DJBC - Tekan untuk Autocomplete</span>
        </div>
        <div class="relative">
            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-3"></i>
            <input id="bc20_btki_search_input"
                   type="text"
                   x-model="btkiSearchInput"
                   @input.debounce.300ms="onBtkiSearchInput()"
                   placeholder="Cari berdasarkan uraian barang, kode HS, atau merek..."
                   class="w-full pl-9 pr-14 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs placeholder:text-slate-400 focus:ring-2 focus:ring-[#0284c7]/20 focus:border-[#0284c7]">
            <div class="absolute right-3 top-2.5 flex items-center gap-1.5">
                <button type="button" x-show="btkiSearchInput" @click="btkiSearchInput = ''; btkiSearchOpen = false"
                        aria-label="Hapus pencarian BTKI"
                        class="p-1 rounded-full text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer" title="Hapus pencarian">
                    <i data-lucide="x" class="w-3.5 h-3.5"></i>
                </button>
                <template x-if="btkiSearchLoading">
                    <i data-lucide="loader-2" class="w-4 h-4 animate-spin text-[#0284c7]"></i>
                </template>
            </div>
        </div>

        <!-- Quick Keyword Chips -->
        <div class="flex flex-wrap items-center gap-1.5 pt-0.5">
            <span class="text-[11px] text-slate-400 font-semibold">Pencarian Cepat:</span>
            <button type="button" @click="btkiSearchInput = '3824.40.00'; onBtkiSearchInput()"
                    class="px-2 py-0.5 rounded-md bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-[11px] font-mono text-slate-700 dark:text-slate-300 cursor-pointer transition-colors">
                3824.40.00 (PCE/Aditif Semen)
            </button>
            <button type="button" @click="btkiSearchInput = 'Aditif beton'; onBtkiSearchInput()"
                    class="px-2 py-0.5 rounded-md bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-[11px] text-slate-700 dark:text-slate-300 cursor-pointer transition-colors">
                Aditif Beton
            </button>
            <button type="button" @click="btkiSearchInput = 'Breaker'; onBtkiSearchInput()"
                    class="px-2 py-0.5 rounded-md bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-[11px] text-slate-700 dark:text-slate-300 cursor-pointer transition-colors">
                Hydraulic Breaker
            </button>
            <button type="button" @click="btkiSearchInput = 'Laptop'; onBtkiSearchInput()"
                    class="px-2 py-0.5 rounded-md bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-[11px] text-slate-700 dark:text-slate-300 cursor-pointer transition-colors">
                Laptop (8471.30.20)
            </button>
        </div>

        <!-- Autocomplete Results Dropdown -->
        <div x-show="btkiSearchOpen && btkiSearchResults.length > 0"
             @click.away="btkiSearchOpen = false"
             x-cloak
             class="absolute left-0 right-0 top-full mt-1 z-30 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/10 dark:border-white/15 shadow-lg max-h-72 overflow-y-auto divide-y divide-black/5 dark:divide-white/5">
            <div class="p-2.5 bg-slate-50 dark:bg-white/[0.04] text-[11px] font-bold text-slate-500 dark:text-slate-400 tracking-normal flex justify-between items-center">
                <span>Hasil Pencarian Database BTKI 2022</span>
                <span class="text-[#0284c7] tabular-nums" x-text="btkiSearchResults.length + ' Pos Ditemukan'"></span>
            </div>
            <template x-for="item in btkiSearchResults" :key="item.code">
                <div @click="selectBtkiSearchItem(item)"
                     class="p-3 hover:bg-slate-50 dark:hover:bg-white/[0.04] cursor-pointer flex items-start justify-between gap-3 text-xs transition-colors">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="font-mono font-bold text-[#0284c7]" x-text="item.code"></span>
                            <span class="px-1.5 py-0.5 rounded text-[11px] font-bold"
                                  :class="item.has_lartas ? 'bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300' : 'bg-emerald-100 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-300'"
                                  x-text="item.has_lartas ? 'LARTAS' : 'NON LARTAS'"></span>
                        </div>
                        <p class="text-[11px] text-slate-600 dark:text-slate-300 line-clamp-1 mt-0.5" x-text="item.description"></p>
                    </div>
                    <div class="text-right shrink-0 font-mono text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                        <div>BM: <strong class="text-slate-800 dark:text-white" x-text="(item.duty_bm || 0) + '%'"></strong></div>
                        <div>PPN: <strong x-text="(item.duty_ppn || 11) + '%'"></strong> <span class="mx-1">/</span> PPh: <strong x-text="(item.duty_pph || 2.5) + '%'"></strong></div>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- Toolbar -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
        <div class="flex flex-wrap items-center gap-2">
            <span class="px-2.5 py-1 rounded-lg bg-[#0284c7] text-white font-bold font-mono tabular-nums" x-text="'TOTAL: ' + w.barang.length"></span>
            <div class="relative">
                <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-2.5"></i>
                <input type="text" x-model="barangSearch" aria-label="Cari barang dalam daftar" placeholder="Cari berdasarkan uraian atau HS code..."
                       class="pl-8 pr-3 py-1.5 w-64 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs">
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Utilitas Barang Dropdown -->
            <x-action-menu label="Utilitas" size="sm" align="right" :width="256" title="Utilitas Barang">
                <button type="button" @click="autoRecommendAllHs()" :disabled="autoRecommendLoading" role="menuitem"
                        class="action-menu-item !text-amber-800 dark:!text-amber-300 disabled:opacity-50">
                    <i data-lucide="sparkles" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true"></i>
                    <span x-text="autoRecommendLoading ? 'Menganalisis Pos Tarif...' : 'Rekomendasi HS Cerdas (AI / BTKI)'"></span>
                </button>
                <button type="button" @click="csvImportModalOpen = true" role="menuitem"
                        class="action-menu-item !text-indigo-700 dark:!text-indigo-300">
                    <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                    <span>Paste Excel / CSV</span>
                </button>
                <button type="button" @click="syncAllHsRates()" :disabled="syncingRates" role="menuitem"
                        class="action-menu-item disabled:opacity-50">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-emerald-600 shrink-0" :class="syncingRates ? 'animate-spin' : ''" aria-hidden="true"></i>
                    <span x-text="syncingRates ? 'Menyinkronkan...' : 'Sync Tarif BTKI'"></span>
                </button>
            </x-action-menu>

            <button type="button" @click="syncKolom33FromFormE(true)"
                    class="px-3 py-1.5 rounded-xl border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/80 dark:bg-emerald-950/30 hover:bg-emerald-100 dark:hover:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 font-semibold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                    title="Sesuaikan otomatis isi Kolom 33 seluruh barang dengan dokumen Form E (861)">
                <i data-lucide="file-badge" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Sesuaikan Kolom 33 (Form E)</span>
            </button>
            <button type="button" @click="openNewBarangModal()"
                    class="px-3.5 py-1.5 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white font-semibold inline-flex items-center gap-1.5 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Tambah Barang</span>
            </button>
        </div>
    </div>

    <!-- Rekonsiliasi Real-Time: Total Barang vs Header Transaksi -->
    <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3 text-[11px]">
        <div class="flex flex-wrap items-center gap-3 font-mono tabular-nums">
            <div>
                <span class="text-slate-500 dark:text-slate-400">Total FOB Barang:</span>
                <strong class="text-slate-900 dark:text-white" x-text="(w.transaksi.kode_valuta || 'USD') + ' ' + formatDecimal(totalBarangFob())"></strong>
                <span class="text-slate-500 dark:text-slate-400">(Header: <span x-text="formatDecimal(w.transaksi.fob || 0)"></span>)</span>
            </div>
            <span class="text-slate-300 dark:text-slate-700">|</span>
            <div>
                <span class="text-slate-500 dark:text-slate-400">Total Netto:</span>
                <strong class="text-slate-900 dark:text-white" x-text="formatDecimal(totalBarangNetto()) + ' kg'"></strong>
                <span class="text-slate-500 dark:text-slate-400">(Header: <span x-text="formatDecimal(w.transaksi.netto || 0)"></span> kg)</span>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button"
                    x-show="totalBarangFob() > 0 && Math.abs(totalBarangFob() - Number(w.transaksi.fob || 0)) > 0.01"
                    @click="applyHeaderFobFromBarang()"
                    class="px-2.5 py-1 rounded-lg bg-amber-100 dark:bg-amber-950/60 hover:bg-amber-200 dark:hover:bg-amber-900/60 text-amber-900 dark:text-amber-300 font-bold cursor-pointer">
                Samakan FOB Header
            </button>
            <button type="button"
                    x-show="Number(w.transaksi.netto || 0) > 0 && Math.abs(totalBarangNetto() - Number(w.transaksi.netto || 0)) > 0.5"
                    @click="prorateNettoToBarang()"
                    class="px-2.5 py-1 rounded-lg bg-sky-100 dark:bg-sky-950/60 hover:bg-sky-200 dark:hover:bg-sky-900/60 text-sky-900 dark:text-sky-300 font-bold cursor-pointer">
                Proporsikan Netto dari Header
            </button>
        </div>
    </div>

    <!-- Table Barang -->
    <div class="table-responsive rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 dark:bg-white/[0.03] text-slate-500 dark:text-slate-400 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                <tr>
                    <th class="px-3 py-2.5 text-center">Seri</th>
                    <th class="px-3 py-2.5 text-center">Group</th>
                    <th class="px-3 py-2.5">HS</th>
                    <th class="px-3 py-2.5 text-center">Lartas</th>
                    <th class="px-3 py-2.5">Uraian</th>
                    <th class="px-3 py-2.5 min-w-[210px]">Fasilitas</th>
                    <th class="px-3 py-2.5 text-center">Spesifikasi Lain</th>
                    <th class="px-3 py-2.5 text-right">Total Nilai</th>
                    <th class="px-3 py-2.5 text-right">NW</th>
                    <th class="px-3 py-2.5 text-center">Satuan</th>
                    <th class="px-3 py-2.5 text-center">Kemasan</th>
                    <th class="px-3 py-2.5 text-center">Dok</th>
                    <th class="px-3 py-2.5 text-center">PPN</th>
                    <th class="px-3 py-2.5 text-center">PPH</th>
                    <th class="px-3 py-2.5 text-center">BM</th>
                    <th class="px-3 py-2.5 text-center sticky right-0 z-20 bg-slate-50 dark:bg-[#1C1C1E] border-l border-black/[0.06] dark:border-white/[0.08] table-freeze-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                <template x-for="(item, idx) in filteredBarang()" :key="item._uid || idx">
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                        <td class="px-3 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-white/10 font-mono font-bold" x-text="item.seri"></span>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-md bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] font-mono font-bold" x-text="item.group || 1"></span>
                        </td>
                        <td class="px-3 py-3 font-mono font-bold text-slate-800 dark:text-white">
                            <button type="button" @click="openInlineHsEditor(item._origIdx, $event)"
                                    class="inline-flex items-center gap-1.5 px-2 py-1 -mx-2 -my-1 rounded-lg hover:bg-sky-50 dark:hover:bg-sky-950/50 hover:text-[#0284c7] transition-colors cursor-pointer group"
                                    title="Klik untuk edit langsung atau cari daftar HS Code BTKI">
                                <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="item.hs_code ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                                <span x-text="item.hs_code || 'Pilih HS'"></span>
                                <i data-lucide="search" class="w-3 h-3 text-slate-400 group-hover:text-[#0284c7] shrink-0"></i>
                            </button>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <div class="flex flex-col items-center gap-1">
                                <select x-model="w.barang[item._origIdx].pernyataan_lartas"
                                        @change="refreshAutoKolom33(w.barang[item._origIdx])"
                                        aria-label="Status Persyaratan Lartas"
                                        :class="item.pernyataan_lartas === 'LARTAS' ? 'bg-amber-100 text-amber-800 border-amber-300 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-teal-50 text-teal-800 border-teal-200 dark:bg-teal-950/40 dark:text-teal-300 dark:border-teal-800'"
                                        class="px-2 py-1 rounded-md border text-[11px] font-bold cursor-pointer focus:outline-none focus:ring-1 focus:ring-[#0284c7]">
                                    <option value="NON">NON</option>
                                    <option value="LARTAS">LARTAS</option>
                                </select>
                                <template x-if="item.pernyataan_lartas === 'LARTAS' && !(item.barang_dokumen && item.barang_dokumen.length > 0)">
                                    <button type="button" @click="goToStep(3)"
                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800/60 text-[11px] font-semibold transition-colors whitespace-nowrap"
                                            title="Item terkena Lartas namun belum ada dokumen izin tertaut. Klik untuk melampirkan di Tahap 3 (Dokumen).">
                                        <span>Belum ada izin</span>
                                        <span>&rarr;</span>
                                    </button>
                                </template>
                            </div>
                        </td>
                        <td class="px-3 py-3">
                            <div class="font-semibold text-slate-900 dark:text-white uppercase" x-text="item.uraian"></div>
                            <div class="flex flex-wrap items-center gap-1 mt-1">
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-[11px] text-slate-600 dark:text-slate-300" x-text="item.merk || 'TANPA MEREK'"></span>
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-[11px] text-slate-600 dark:text-slate-300" x-text="item.tipe || 'TANPA TIPE'"></span>
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-[11px] font-mono text-slate-600 dark:text-slate-300" x-text="item.negara_asal || '-'"></span>

                                <!-- Quick Smart HS Recommendation Pill -->
                                <button type="button" @click="openHsRecommendationModal(item._origIdx)"
                                        class="px-1.5 py-0.5 rounded bg-amber-50 hover:bg-amber-100 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 text-[11px] font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors"
                                        title="Rekomendasikan HS Code BTKI 2022 berdasarkan nama barang ini">
                                    <i data-lucide="sparkles" class="w-2.5 h-2.5"></i>
                                    <span>Cek Rekomendasi HS</span>
                                </button>
                            </div>
                        </td>
                        <td class="px-3 py-3 min-w-[260px] space-y-1">
                            <div class="flex items-center gap-1">
                                <select :value="getKolom33Preset(w.barang[item._origIdx])"
                                        @change="applyKolom33Preset(w.barang[item._origIdx], $event.target.value)"
                                        aria-label="Pilih Skema Fasilitas Kolom 33"
                                        class="flex-1 px-2 py-1 rounded-md border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#1C1C1E] text-slate-700 dark:text-slate-200 text-[11px] font-semibold focus:outline-none focus:ring-1 focus:ring-[#0284c7]">
                                    <template x-for="p in kolom33Presets" :key="'tbl-col33-' + p.key">
                                        <option :value="p.key" x-text="p.label"></option>
                                    </template>
                                </select>
                                <button type="button"
                                        @click="refreshAutoKolom33(w.barang[item._origIdx], true)"
                                        title="Auto-Deteksi Fasilitas, Persyaratan & No. Urut"
                                        class="px-2 py-1 rounded-md bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-[11px] font-bold cursor-pointer shrink-0">
                                    Auto
                                </button>
                            </div>
                            <textarea rows="2"
                                      x-model="w.barang[item._origIdx].keterangan_fasilitas"
                                      placeholder="- Fasilitas & No. Urut / Persyaratan Lartas & No. Urut"
                                      aria-label="Keterangan Kolom 33 Form E / Fasilitas"
                                      class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-800 dark:text-slate-100 text-[11px] font-mono leading-snug focus:outline-none focus:ring-2 focus:ring-[#0284c7]/30 focus:border-[#0284c7]"></textarea>
                        </td>
                        <td class="px-3 py-3 text-center text-slate-500 font-mono text-[11px]" x-text="item.spesifikasi || '-'"></td>
                        <td class="px-3 py-3 text-right font-mono font-bold tabular-nums text-slate-900 dark:text-white" x-text="formatDecimal(item.fob)"></td>
                        <td class="px-3 py-3 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300" x-text="formatDecimal(item.netto) + ' kg'"></td>
                        <td class="px-3 py-3 text-center font-mono">
                            <div class="inline-flex items-center justify-center gap-1"
                                 :title="'Kode CEISA 4.0: ' + (item.satuan || 'PCE') + (getCiplUnitHint(item) ? ' • Padanan CIPL: ' + getCiplUnitHint(item) : '')">
                                <span class="font-bold tabular-nums" x-text="formatQty(item.jumlah)"></span>
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-[11px]" x-text="item.satuan"></span>
                            </div>
                            <div x-show="getCiplUnitHint(item)"
                                 class="text-[11px] text-slate-400 dark:text-slate-400 mt-0.5 tracking-tight"
                                 x-text="'CIPL: ' + getCiplUnitHint(item)"></div>
                        </td>
                        <td class="px-3 py-3 text-center font-mono">
                            <span class="font-bold tabular-nums" x-text="formatInt(item.jumlah_kemasan)"></span>
                            <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-[11px]" x-text="item.kemasan"></span>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-[11px] font-bold text-slate-700 dark:text-slate-200">
                                <span x-text="item.barang_dokumen ? item.barang_dokumen.length : 1"></span>
                                <i data-lucide="info" class="w-2.5 h-2.5 text-[#0284c7]"></i>
                            </span>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-md bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] font-mono font-bold text-[11px]" x-text="(item.tarif_ppn ?? 11) + '%'"></span>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-md bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] font-mono font-bold text-[11px]" x-text="(item.tarif_pph ?? 2.5) + '%'"></span>
                        </td>
                        <td class="px-3 py-3 text-center min-w-[120px]">
                            <div class="space-y-1">
                                <div class="inline-flex items-center gap-1">
                                    <input type="number" step="any" min="0"
                                           x-model.number="w.barang[item._origIdx].tarif_bm"
                                           @input="recalculatePungutan(false)"
                                           aria-label="Tarif BM (%)"
                                           class="w-16 px-2 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono font-bold text-[11px] text-right focus:outline-none focus:ring-2 focus:ring-[#0284c7]/30 focus:border-[#0284c7]">
                                    <span class="text-[11px] font-mono text-slate-500">%</span>
                                </div>
                                <select x-model="w.barang[item._origIdx].kode_fasilitas_bm"
                                        @change="onBmFacilityChange(w.barang[item._origIdx]); recalculatePungutan(false)"
                                        aria-label="Kode Fasilitas Tarif BM"
                                        class="w-full px-1.5 py-0.5 rounded-md border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 text-[11px] font-semibold">
                                    @foreach($refOptions['fasilitas_tarif'] as $fCode => $fLabel)
                                        <option value="{{ $fCode }}">{{ $fLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </td>
                        <td class="px-3 py-3 text-center whitespace-nowrap sticky right-0 z-10 bg-white dark:bg-[#1C1C1E] border-l border-black/[0.06] dark:border-white/[0.08] table-freeze-right">
                            <div class="flex items-center justify-center gap-1">
                                <button type="button" @click="openEditBarangModal(item._origIdx)" title="Edit barang" aria-label="Edit barang" class="p-1.5 rounded-lg text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-white/10 cursor-pointer">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                </button>
                                <button type="button" @click="openHsRecommendationModal(item._origIdx)" title="Rekomendasikan HS Code Cerdas" aria-label="Rekomendasikan HS Code Cerdas" class="p-1.5 rounded-lg text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-950/40 cursor-pointer">
                                    <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                                </button>
                                <button type="button" @click="duplicateBarang(item._origIdx)" title="Duplikat barang" aria-label="Duplikat barang" class="p-1.5 rounded-lg text-[#0284c7] hover:bg-[#0284c7]/10 cursor-pointer">
                                    <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                                </button>
                                <button type="button" @click="removeBarang(item._origIdx)" x-show="w.barang.length > 1" title="Hapus barang" aria-label="Hapus barang" class="p-1.5 rounded-lg text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30 cursor-pointer">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <!-- ============================================================== -->
    <!-- POPOVER EDIT & LIVE SEARCH HS CODE INLINE TABEL BARANG         -->
    <!-- ============================================================== -->
    <div x-show="inlineHsIndex !== null" x-cloak
         @click.outside="closeInlineHsEditor()"
         :style="inlineHsStyle"
         class="fixed z-[200] w-[340px] max-w-[92vw] rounded-2xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] shadow-2xl overflow-hidden text-xs">
        <div class="px-3 py-2 bg-slate-50 dark:bg-white/[0.04] border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-2">
            <span class="font-bold text-slate-800 dark:text-white" x-text="'Edit HS Seri #' + ((inlineHsIndex ?? 0) + 1)"></span>
            <button type="button" @click="closeInlineHsEditor()" aria-label="Tutup" class="text-slate-400 hover:text-slate-700 dark:hover:text-white font-bold cursor-pointer">✕</button>
        </div>
        <div class="p-2.5 space-y-2">
            <div class="flex gap-1.5">
                <input type="text" x-model="inlineHsQuery"
                       aria-label="Cari kode HS atau nama barang inline"
                       @input.debounce.200ms="fetchInlineHsList(false)"
                       @keydown.enter.prevent="commitInlineHsManual()"
                       @keydown.escape="closeInlineHsEditor()"
                       placeholder="Ketik 8-digit HS atau nama barang..."
                       class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                <button type="button" @click="fetchInlineHsList(true)"
                        class="px-2 py-1.5 rounded-xl bg-sky-50 dark:bg-sky-950/50 hover:bg-sky-100 text-[#0284c7] font-semibold shrink-0 cursor-pointer" title="Tampilkan list BTKI">List</button>
                <button type="button" @click="commitInlineHsManual()"
                        class="px-2.5 py-1.5 rounded-xl bg-[#0284c7] hover:bg-[#0369a1] text-white font-semibold shrink-0 cursor-pointer" title="Terapkan angka HS yang diketik">Simpan</button>
            </div>
            <div class="max-h-56 overflow-y-auto rounded-xl border border-slate-100 dark:border-white/[0.08] divide-y divide-slate-100 dark:divide-white/[0.06]">
                <template x-if="inlineHsLoading">
                    <div class="p-3 text-center text-slate-400">Mencari daftar HS Code BTKI...</div>
                </template>
                <template x-if="!inlineHsLoading && inlineHsResults.length === 0">
                    <div class="p-3 text-center text-[11px] text-slate-400">Ketik min. 2 karakter kode/uraian, atau klik <strong class="text-[#0284c7]">List</strong>.</div>
                </template>
                <template x-for="hsItem in inlineHsResults" :key="hsItem.code">
                    <button type="button" @click="selectInlineHsItem(hsItem)"
                            class="w-full text-left px-2.5 py-2 hover:bg-sky-50 dark:hover:bg-sky-950/40 transition-colors cursor-pointer">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono font-bold text-[#0284c7]" x-text="hsItem.clean_code || hsItem.code"></span>
                            <span class="px-1.5 py-0.5 rounded text-[11px] font-bold"
                                  :class="hsItem.has_lartas ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300'"
                                  x-text="hsItem.has_lartas ? 'LARTAS' : 'NON'"></span>
                        </div>
                        <div class="text-[11px] text-slate-700 dark:text-slate-200 line-clamp-2 mt-0.5" x-text="hsItem.description"></div>
                        <div class="text-[11px] font-mono text-slate-400 mt-0.5"
                             x-text="'BM ' + (hsItem.duty_bm ?? 0) + '% • PPN ' + (hsItem.duty_ppn ?? 11) + '% • PPh ' + (hsItem.duty_pph ?? 2.5) + '%'"></div>
                    </button>
                </template>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL REKOMENDASI HS CODE CERDAS INTERAKTIF (AI & BTKI 2022)   -->
    <!-- ============================================================== -->
    <div x-show="recommendModalOpen"
         x-cloak
         @keydown.escape.window="recommendModalOpen = false"
         role="dialog"
         aria-modal="true"
         aria-labelledby="bc20-recommend-modal-title"
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="recommendModalOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-4xl max-h-[96vh] sm:max-h-[90vh] bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/15 shadow-2xl flex flex-col overflow-hidden">
            <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
                <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
            </div>
            <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-amber-50 dark:bg-amber-950/50 text-amber-600 flex items-center justify-center shrink-0">
                        <i data-lucide="sparkles" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h4 id="bc20-recommend-modal-title" class="font-bold text-sm text-slate-900 dark:text-white truncate">Rekomendasi Pos Tarif (HS Code BTKI 2022)</h4>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Pencocokan Semantik AI &amp; Database Master DJBC (11.574 Pos Tarif Resmi)</p>
                    </div>
                </div>
                <button type="button" @click="recommendModalOpen = false" aria-label="Tutup" class="w-10 h-10 rounded-xl text-slate-400 hover:text-slate-800 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center shrink-0 cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 pb-24 sm:pb-6">

            <!-- Current Item Context -->
            <div class="p-3 rounded-2xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] space-y-2">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-semibold text-slate-600 dark:text-slate-300">Uraian Barang Produk:</span>
                    <span class="font-mono text-slate-500" x-text="activeRecommendIndex !== null ? 'Seri #' + (activeRecommendIndex + 1) : 'Form Barang'"></span>
                </div>
                <div class="flex items-center gap-2">
                    <input type="text" x-model="recommendSearchQuery" @keydown.enter="fetchHsRecommendations()"
                           aria-label="Kata kunci produk untuk rekomendasi HS Code"
                           placeholder="Ketik nama produk atau istilah teknis..."
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs font-semibold uppercase">
                    <button type="button" @click="fetchHsRecommendations()" :disabled="recommendLoading"
                            class="px-3.5 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white font-semibold text-xs shrink-0 cursor-pointer inline-flex items-center gap-1.5">
                        <i data-lucide="search" class="w-3.5 h-3.5"></i>
                        <span>Cari Ulang</span>
                    </button>
                </div>
            </div>

            <!-- Loading Spinner -->
            <div x-show="recommendLoading" class="py-8 text-center space-y-2">
                <div class="w-6 h-6 border-2 border-amber-600 border-t-transparent rounded-full animate-spin mx-auto"></div>
                <p class="text-xs text-slate-500">Mencocokkan spesifikasi produk dengan pos tarif BTKI 2022 &amp; regulasi Lartas...</p>
            </div>

            <!-- Candidate Cards List -->
            <div x-show="!recommendLoading" class="space-y-3 max-h-96 overflow-y-auto custom-scrollbar pr-1">
                <template x-for="(cand, cIdx) in recommendCandidates" :key="cand.clean_code || cIdx">
                    <div class="p-4 rounded-2xl border transition-colors"
                         :class="cIdx === 0 ? 'bg-amber-50/50 dark:bg-amber-950/20 border-amber-300 dark:border-amber-700/60 ring-1 ring-amber-300/50' : 'bg-white dark:bg-[#2C2C2E]/60 border-black/[0.06] dark:border-white/10'">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-base font-bold text-slate-900 dark:text-white" x-text="cand.hs_code"></span>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                                          :class="cIdx === 0 ? 'bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-200' : 'bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-300'"
                                          x-text="cand.confidence_label"></span>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                                          :class="cand.is_lartas ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'"
                                          x-text="cand.lartas_badge"></span>
                                </div>
                                <h5 class="text-xs font-semibold text-slate-800 dark:text-slate-100 mt-1.5" x-text="cand.description"></h5>
                            </div>
                            <div class="shrink-0">
                                <button type="button" @click="activeRecommendIndex !== null ? applyHsRecommendation(cand) : applyHsRecommendationToModal(cand)"
                                        class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs inline-flex items-center gap-1.5 cursor-pointer transition-colors">
                                    <i data-lucide="check" class="w-3.5 h-3.5"></i>
                                    <span>Gunakan Ini</span>
                                </button>
                            </div>
                        </div>

                        <!-- Rationale & Legal Basis -->
                        <div class="mt-2 text-[11px] text-slate-600 dark:text-slate-300 bg-white/70 dark:bg-black/20 p-2.5 rounded-xl border border-black/[0.04] dark:border-white/[0.04]">
                            <div class="font-semibold text-slate-700 dark:text-slate-200 flex items-center gap-1">
                                <i data-lucide="info" class="w-3 h-3 text-[#0284c7]"></i>
                                <span>Dasar Pertimbangan:</span>
                            </div>
                            <p class="mt-0.5" x-text="cand.rationale"></p>
                            <div class="mt-1 text-[11px] text-slate-400 font-mono truncate" x-text="cand.legal"></div>
                        </div>

                        <!-- Tariff Grid -->
                        <div class="grid grid-cols-4 gap-2 mt-2 pt-2 border-t border-black/[0.05] dark:border-white/[0.05] text-[11px] text-center font-mono">
                            <div class="p-1.5 rounded-lg bg-slate-100 dark:bg-white/[0.04]">
                                <div class="text-slate-500">Bea Masuk (BM)</div>
                                <div class="font-bold text-slate-800 dark:text-white" x-text="(cand.bm || 0) + '%'"></div>
                            </div>
                            <div class="p-1.5 rounded-lg bg-slate-100 dark:bg-white/[0.04]">
                                <div class="text-slate-500">PPN</div>
                                <div class="font-bold text-[#0284c7]" x-text="(cand.ppn || 11) + '%'"></div>
                            </div>
                            <div class="p-1.5 rounded-lg bg-slate-100 dark:bg-white/[0.04]">
                                <div class="text-slate-500">PPh Pasal 22</div>
                                <div class="font-bold text-[#0284c7]" x-text="(cand.pph || 2.5) + '%'"></div>
                            </div>
                            <div class="p-1.5 rounded-lg bg-slate-100 dark:bg-white/[0.04]">
                                <div class="text-slate-500">Bea Keluar (BK)</div>
                                <div class="font-bold text-slate-800 dark:text-white" x-text="(cand.bk || 0) + '%'"></div>
                            </div>
                        </div>
                    </div>
                </template>

                <template x-if="recommendCandidates.length === 0 && !recommendLoading">
                    <div class="py-8 text-center text-slate-400">
                        <i data-lucide="alert-circle" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>
                        <p class="text-xs">Tidak ditemukan kandidat rekomendasi untuk kata kunci ini.</p>
                        <p class="text-[11px] mt-1">Coba masukkan nama komoditas umum (misal: "aditif beton", "breaker", "laptop").</p>
                    </div>
                </template>
            </div>

            <div class="flex justify-end pt-2 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" @click="recommendModalOpen = false" class="btn-apple-gray !h-10 !px-4 !text-xs">Tutup</button>
            </div>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL EDIT / TAMBAH BARANG MANUAL                               -->
    <!-- ============================================================== -->
    <div x-show="barangModalOpen"
         x-cloak
         @keydown.escape.window="barangModalOpen = false"
         role="dialog"
         aria-modal="true"
         aria-labelledby="bc20-barang-modal-title"
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="barangModalOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-4xl max-h-[96vh] sm:max-h-[90vh] bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl flex flex-col overflow-hidden">
            <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
                <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
            </div>
            <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
                <h4 id="bc20-barang-modal-title" class="font-bold text-sm text-slate-900 dark:text-white" x-text="editingBarangIndex === null ? 'Tambah Item Barang Baru' : 'Edit Rincian Barang Seri #' + (editingBarangIndex + 1)"></h4>
                <button type="button" @click="barangModalOpen = false" aria-label="Tutup" class="w-10 h-10 rounded-xl text-slate-400 hover:text-slate-800 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center shrink-0 cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 pb-24 sm:pb-6">

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div class="relative" @click.outside="modalHsOpen = false">
                    <label for="bc20_brg_hs_code" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">HS Code (BTKI) *</label>
                    <div class="flex gap-1.5">
                        <input id="bc20_brg_hs_code" type="text" x-model="barangForm.hs_code"
                               @input.debounce.200ms="searchModalHs(false)"
                               @focus="if(!modalHsResults.length && (barangForm.hs_code || barangForm.uraian)) searchModalHs(true)"
                               placeholder="Ketik HS / cari..."
                               class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                        <button type="button" @click="searchModalHs(true)" class="px-2 py-2 rounded-xl bg-sky-50 dark:bg-sky-950/50 hover:bg-sky-100 text-[#0284c7] font-semibold shrink-0 cursor-pointer" title="Tampilkan daftar & cari HS BTKI">List</button>
                        <button type="button" @click="lookupHsForModal()" class="px-2 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold shrink-0 cursor-pointer" title="Cek tarif pos ini">Cek</button>
                        <button type="button" @click="recommendSearchQuery = barangForm.uraian || barangForm.hs_code; activeRecommendIndex = null; recommendModalOpen = true; fetchHsRecommendations()"
                                class="px-2.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-semibold shrink-0 cursor-pointer inline-flex items-center gap-1"
                                title="Rekomendasikan pos tarif dari uraian barang">
                            <i data-lucide="sparkles" class="w-3 h-3"></i>
                            <span>AI</span>
                        </button>
                    </div>
                    <div x-show="modalHsOpen" x-cloak
                         class="absolute left-0 right-0 sm:w-[420px] mt-1 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] shadow-xl max-h-60 overflow-y-auto z-[210] divide-y divide-slate-100 dark:divide-white/[0.06]">
                        <div class="px-3 py-1.5 bg-slate-50 dark:bg-white/[0.04] flex items-center justify-between text-[11px] text-slate-500">
                            <span x-text="modalHsLoading ? 'Mencari BTKI...' : ('Hasil BTKI (' + modalHsResults.length + ')')"></span>
                            <button type="button" @click="modalHsOpen = false" class="text-slate-400 hover:text-slate-700 dark:hover:text-white font-bold cursor-pointer">Tutup</button>
                        </div>
                        <template x-if="!modalHsLoading && modalHsResults.length === 0">
                            <div class="px-3 py-3 text-[11px] text-slate-400 text-center">Tidak ada HS Code cocok. Ketik kode atau kata kunci uraian, atau gunakan tombol AI.</div>
                        </template>
                        <template x-for="hsItem in modalHsResults" :key="hsItem.code">
                            <button type="button" @click="selectModalHsItem(hsItem)"
                                    class="w-full text-left px-3 py-2 hover:bg-sky-50 dark:hover:bg-sky-950/40 transition-colors cursor-pointer">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-mono font-bold text-xs text-[#0284c7]" x-text="hsItem.clean_code || hsItem.code"></span>
                                    <span class="px-1.5 py-0.5 rounded text-[11px] font-bold"
                                          :class="hsItem.has_lartas ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300'"
                                          x-text="hsItem.has_lartas ? 'LARTAS' : 'NON'"></span>
                                </div>
                                <div class="text-[11px] text-slate-700 dark:text-slate-200 line-clamp-2 mt-0.5" x-text="hsItem.description"></div>
                                <div class="text-[11px] font-mono text-slate-400 mt-0.5"
                                     x-text="'BM ' + (hsItem.duty_bm ?? 0) + '% • PPN ' + (hsItem.duty_ppn ?? 11) + '% • PPh ' + (hsItem.duty_pph ?? 2.5) + '%'"></div>
                            </button>
                        </template>
                    </div>
                    <p x-show="barangForm.hs_info" class="text-[11px] text-[#0284c7] mt-1 line-clamp-1" x-text="barangForm.hs_info"></p>
                </div>
                <div class="sm:col-span-2">
                    <label for="bc20_brg_uraian" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Uraian Barang *</label>
                    <input id="bc20_brg_uraian" type="text" x-model="barangForm.uraian" placeholder="Contoh: PCE EARLY STRENGTH TYPE" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase">
                </div>
                <div>
                    <label for="bc20_brg_merk" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Merek</label>
                    <input id="bc20_brg_merk" type="text" x-model="barangForm.merk" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                </div>
                <div>
                    <label for="bc20_brg_tipe" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Tipe</label>
                    <input id="bc20_brg_tipe" type="text" x-model="barangForm.tipe" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                </div>
                <div>
                    <label for="bc20_brg_lartas" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Status Lartas &amp; Negara Asal</label>
                    <div class="grid grid-cols-2 gap-1.5">
                        <select id="bc20_brg_lartas" x-model="barangForm.pernyataan_lartas" @change="refreshAutoKolom33(barangForm)" class="px-2 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                            <option value="NON">NON</option>
                            <option value="LARTAS">LARTAS</option>
                        </select>
                        <select x-model="barangForm.negara_asal" aria-label="Negara Asal Barang" class="px-2 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                            @foreach($refOptions['negara'] as $code => $label)
                                <option value="{{ $code }}">{{ $code }}</option>
                            @endforeach
                            <template x-for="[code] in extraOptions('negara', @js(array_keys($refOptions['negara'] ?? [])))" :key="'bneg-' + code">
                                <option :value="code" x-text="code"></option>
                            </template>
                            <template x-if="barangForm.negara_asal && !(refOptions.negara || {})[barangForm.negara_asal]">
                                <option :value="barangForm.negara_asal" x-text="barangForm.negara_asal"></option>
                            </template>
                        </select>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-6 gap-3 text-xs pt-2 border-t border-black/[0.06] dark:border-white/[0.06]">
                <div>
                    <label for="bc20_brg_jumlah" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Jumlah Satuan</label>
                    <input id="bc20_brg_jumlah" type="number" step="any" x-model.number="barangForm.jumlah" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                </div>
                <div>
                    <label for="bc20_brg_satuan" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Satuan (CEISA 4.0)</label>
                    @php
                        $satuanLabels = $refOptions['satuan_labels'] ?? \App\Models\CeisaReference::satuanOptionsWithCipl();
                    @endphp
                    <select id="bc20_brg_satuan" x-model="barangForm.satuan" @change="barangForm.satuan_cipl = ''" class="w-full px-2 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                        @foreach($satuanLabels as $satCode => $satLabel)
                            <option value="{{ $satCode }}">{{ $satLabel }}</option>
                        @endforeach
                        <template x-for="[code, label] in extraOptions('satuan_labels', @js(array_keys($satuanLabels ?? [])))" :key="'bsat-' + code">
                            <option :value="code" x-text="label"></option>
                        </template>
                        <template x-if="barangForm.satuan && !(refOptions.satuan_labels || {})[barangForm.satuan]">
                            <option :value="barangForm.satuan" x-text="barangForm.satuan"></option>
                        </template>
                    </select>
                    <p x-show="getCiplUnitHint(barangForm)" class="text-[11px] text-slate-400 mt-1 font-mono"
                       x-text="'Padanan CIPL: ' + getCiplUnitHint(barangForm)"></p>
                </div>
                <div>
                    <label for="bc20_brg_jml_kemasan" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Jml Kemasan</label>
                    <input id="bc20_brg_jml_kemasan" type="number" step="any" x-model.number="barangForm.jumlah_kemasan" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                </div>
                <div>
                    <label for="bc20_brg_kemasan" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Jenis Kemasan</label>
                    <select id="bc20_brg_kemasan" x-model="barangForm.kemasan" class="w-full px-2 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                        @foreach($refOptions['kemasan'] as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                        <template x-for="[code, label] in extraOptions('kemasan', @js(array_keys($refOptions['kemasan'] ?? [])))" :key="'bkem-' + code">
                            <option :value="code" x-text="label"></option>
                        </template>
                        <template x-if="barangForm.kemasan && !(refOptions.kemasan || {})[barangForm.kemasan]">
                            <option :value="barangForm.kemasan" x-text="barangForm.kemasan"></option>
                        </template>
                    </select>
                </div>
                <div>
                    <label for="bc20_brg_netto" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Netto (KG)</label>
                    <input id="bc20_brg_netto" type="number" step="any" x-model.number="barangForm.netto" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                </div>
                <div>
                    <label for="bc20_brg_fob" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nilai CIF/FOB *</label>
                    <input id="bc20_brg_fob" type="number" step="any" x-model.number="barangForm.fob" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono font-bold">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs pt-2 border-t border-black/[0.06] dark:border-white/[0.06]">
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04] space-y-2">
                    <div class="flex items-center justify-between">
                        <label for="bc20_brg_tarif_bm" class="block font-bold text-slate-700 dark:text-slate-200">BM (%)</label>
                        <button type="button" @click="lookupHsForModal()" class="text-[11px] font-semibold text-[#0284c7] hover:underline cursor-pointer">Auto BTKI</button>
                    </div>
                    <div class="grid grid-cols-2 gap-1.5">
                        <input id="bc20_brg_tarif_bm" type="number" step="any" x-model.number="barangForm.tarif_bm" @input="recalculatePungutan(false)" class="px-2 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] dark:text-white font-mono">
                        <select x-model="barangForm.kode_fasilitas_bm" aria-label="Fasilitas Tarif BM" @change="onBmFacilityChange(barangForm); recalculatePungutan(false)" class="px-2 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] dark:text-white text-[11px]">
                            @foreach($refOptions['fasilitas_tarif'] as $fCode => $fLabel)
                                <option value="{{ $fCode }}">{{ $fLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04] space-y-2">
                    <label for="bc20_brg_tarif_ppn" class="block font-bold text-slate-700 dark:text-slate-200">PPN (%)</label>
                    <div class="grid grid-cols-2 gap-1.5">
                        <input id="bc20_brg_tarif_ppn" type="number" step="any" x-model.number="barangForm.tarif_ppn" class="px-2 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] dark:text-white font-mono">
                        <select x-model="barangForm.kode_fasilitas_ppn" aria-label="Fasilitas Tarif PPN" class="px-2 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] dark:text-white text-[11px]">
                            @foreach($refOptions['fasilitas_tarif'] as $fCode => $fLabel)
                                <option value="{{ $fCode }}">{{ $fLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04] space-y-2">
                    <label for="bc20_brg_tarif_pph" class="block font-bold text-slate-700 dark:text-slate-200">PPh 22 (%)</label>
                    <div class="grid grid-cols-2 gap-1.5">
                        <input id="bc20_brg_tarif_pph" type="number" step="any" x-model.number="barangForm.tarif_pph" class="px-2 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] dark:text-white font-mono">
                        <select x-model="barangForm.kode_fasilitas_pph" aria-label="Fasilitas Tarif PPh 22" class="px-2 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] dark:text-white text-[11px]">
                            @foreach($refOptions['fasilitas_tarif'] as $fCode => $fLabel)
                                <option value="{{ $fCode }}">{{ $fLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <!-- Keterangan Kolom 33 PIB (Multi-Skema FTA / Fasilitas / Lartas & No. Urut) -->
            <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04] border border-black/[0.05] dark:border-white/10 space-y-2 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label for="barang_modal_col33" class="font-bold text-slate-700 dark:text-slate-200">Keterangan Fasilitas / SKA &amp; No. Urut (Kolom 33)</label>
                    <div class="flex flex-wrap items-center gap-2">
                        <select :value="getKolom33Preset(barangForm)"
                                @change="applyKolom33Preset(barangForm, $event.target.value)"
                                aria-label="Pilih Skema Preset Kolom 33 Modal"
                                class="px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] text-slate-700 dark:text-slate-200 text-[11px] font-semibold">
                            <template x-for="p in kolom33Presets" :key="'mdl-col33-' + p.key">
                                <option :value="p.key" x-text="p.label"></option>
                            </template>
                        </select>
                        <button type="button"
                                @click="barangForm.keterangan_fasilitas = buildDefaultKolom33(barangForm, 'AUTO')"
                                class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-[11px] font-semibold cursor-pointer transition-colors">
                            Auto-Deteksi (Dok / Negara)
                        </button>
                    </div>
                </div>
                <textarea id="barang_modal_col33" rows="2" x-model="barangForm.keterangan_fasilitas"
                          placeholder="- PREFERENSI TARIF IMPORTASI (ACFTA / ATIGA / AKFTA / IJEPA / LARTAS / SK 911)"
                          class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] dark:text-white font-mono text-[11px] focus:outline-none focus:ring-2 focus:ring-[#0284c7]/30 focus:border-[#0284c7]"></textarea>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Otomatis mendeteksi Form E (ACFTA), Form D (ATIGA), Form AK (AKFTA), IJEPA, SK 911, atau Lartas berdasarkan dokumen tertaut &amp; negara asal, serta bebas diedit manual.</p>
            </div>

            <!-- Penautan Dokumen Pelengkap / Fasilitas / Lartas untuk Seri Barang Ini -->
            <div x-show="w.dokumen && w.dokumen.length > 0" class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04] border border-black/[0.05] dark:border-white/10 space-y-2 text-xs">
                <div class="flex items-center justify-between">
                    <span id="bc20_brg_dok_link_label" class="font-bold text-slate-700 dark:text-slate-200">Tautkan Dokumen Pelengkap / Izin Lartas / SKA (Opsional)</span>
                    <span class="text-[11px] text-slate-400" x-text="(barangForm.barang_dokumen?.length || 0) + ' dokumen tertaut'"></span>
                </div>
                <div role="group" aria-labelledby="bc20_brg_dok_link_label" class="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto">
                    <template x-for="dok in w.dokumen" :key="dok.seriDokumen">
                        <button type="button" @click="toggleBarangDocLink(dok.seriDokumen)"
                                :class="isBarangDocLinked(dok.seriDokumen) ? 'bg-[#0284c7] text-white border-[#0284c7]' : 'bg-white dark:bg-[#1C1C1E] text-slate-700 dark:text-slate-300 border-slate-200 dark:border-white/15'"
                                class="px-2.5 py-1 rounded-lg border text-[11px] font-mono font-semibold cursor-pointer transition-colors">
                            <span x-text="'#' + dok.seriDokumen + ' [' + dok.kodeDokumen + '] ' + (dok.nomorDokumen || '-')"></span>
                        </button>
                    </template>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" @click="barangModalOpen = false" class="btn-apple-gray !h-10 !px-4 !text-xs">Batal</button>
                <button type="button" @click="saveBarangModal()" class="btn-apple-filled !h-10 !px-5 !text-xs cursor-pointer">Simpan Item Barang</button>
            </div>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL PASTE EXCEL / CSV MULTI-BARANG                           -->
    <!-- ============================================================== -->
    <div x-show="csvImportModalOpen"
         x-cloak
         @keydown.escape.window="csvImportModalOpen = false"
         role="dialog"
         aria-modal="true"
         aria-labelledby="bc20-csv-modal-title"
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="csvImportModalOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl text-xs flex flex-col overflow-hidden">
            <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
                <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
            </div>
            <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
                <div class="min-w-0">
                    <h4 id="bc20-csv-modal-title" class="font-bold text-sm text-slate-900 dark:text-white truncate">Import Massal Barang (Paste Excel / CSV)</h4>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Tempel baris dari Excel (Tab) atau CSV dengan format: <code class="font-mono">HS_CODE;URAIAN;JUMLAH;SATUAN;NETTO;FOB</code></p>
                </div>
                <button type="button" @click="csvImportModalOpen = false" aria-label="Tutup" class="w-10 h-10 rounded-xl text-slate-400 hover:text-slate-800 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center shrink-0 cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 pb-24 sm:pb-6">
            <textarea x-model="csvImportText" rows="7"
                      aria-label="Data CSV atau Excel multi-barang impor"
                      placeholder="38244000;PCE EARLY STRENGTH TYPE;4;TNE;4000;3460&#10;38244000;PCE WR-2 ADMIXTURE;2;TNE;2000;1680"
                      class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] dark:text-white font-mono text-xs"></textarea>
            <div class="flex justify-end gap-2 pt-2 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" @click="csvImportModalOpen = false" class="btn-apple-gray !h-10 !px-4 !text-xs">Batal</button>
                <button type="button" @click="importBarangCsv()" class="btn-apple-filled !h-10 !px-5 !text-xs cursor-pointer">Proses &amp; Sinkronkan BTKI</button>
            </div>
            </div>
        </div>
    </div>
</div>
