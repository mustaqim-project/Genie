<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08] space-y-4 text-xs">
    <!-- Quick Warning & 1-Click Upload Dokumen Izin Lartas Ekspor -->
    <div x-show="getRequiredLartasDocs().some(r => !r.isFulfilled)" x-cloak class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 space-y-2">
        <div class="flex items-center gap-2 text-amber-900 dark:text-amber-200 font-bold">
            <i data-lucide="shield-alert" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0"></i>
            <span>Terdapat komoditas Lartas Ekspor yang membutuhkan izin K/L — klik untuk langsung upload (jenis dokumen terisi otomatis):</span>
        </div>
        <div class="flex flex-wrap gap-1.5">
            <template x-for="req in getRequiredLartasDocs().filter(r => !r.isFulfilled)" :key="'brg30-' + req.key">
                <button type="button" @click="openLartasUploadModal(req)" :disabled="isReadOnly"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white dark:bg-[#1C1C1E] hover:bg-sky-50 dark:hover:bg-sky-950/50 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-200 font-semibold text-[11px] cursor-pointer disabled:opacity-50 transition-colors">
                    <span class="font-mono font-bold text-[#0284c7]" x-text="req.kode_dokumen"></span>
                    <span x-text="req.nama_dokumen"></span>
                    <span class="text-[#0284c7] font-bold">+ Upload</span>
                </button>
            </template>
        </div>
    </div>

    <!-- Top Live BTKI Database Search Bar -->
    <div class="space-y-1.5 relative">
        <div class="flex items-center justify-between">
            <label for="bc30-btki-search" class="block font-semibold text-slate-800 dark:text-slate-100 text-xs">Lihat Database Pos Tarif Ekspor (BTKI 2022)</label>
            <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums">11.574 Pos Tarif Resmi DJBC - Ketik untuk Autocomplete</span>
        </div>
        <div class="relative">
            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-3"></i>
            <input id="bc30-btki-search" type="text"
                   x-model="btkiSearchInput"
                   @input.debounce.300ms="onBtkiSearchInput()"
                   placeholder="Cari berdasarkan uraian, HS Code 8-digit, komoditas ekspor..."
                   class="w-full pl-9 pr-14 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs placeholder:text-slate-400 focus:ring-2 focus:ring-[#0284c7]/20 focus:border-[#0284c7]">
            <div class="absolute right-3 top-2.5 flex items-center gap-1.5">
                <button type="button" x-show="btkiSearchInput" @click="btkiSearchInput = ''; btkiSearchOpen = false"
                        aria-label="Hapus pencarian BTKI"
                        class="p-1 rounded-full text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer" title="Hapus pencarian">
                    <i data-lucide="x" class="w-3.5 h-3.5"></i>
                </button>
                <template x-if="btkiSearchLoading">
                    <i data-lucide="loader-2" class="w-4 h-4 text-[#0284c7] animate-spin"></i>
                </template>
            </div>
        </div>

        <!-- Autocomplete Results Dropdown -->
        <div x-show="btkiSearchOpen && btkiSearchResults.length > 0"
             @click.away="btkiSearchOpen = false"
             x-cloak
             class="absolute left-0 right-0 top-full mt-1 z-30 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/10 dark:border-white/15 max-h-72 overflow-y-auto divide-y divide-black/5 dark:divide-white/5">
            <div class="p-2.5 bg-slate-50 dark:bg-white/[0.04] text-[11px] font-bold text-slate-500 tracking-normal flex justify-between items-center">
                <span>Hasil Pencarian Database BTKI 2022</span>
                <span class="text-[#0284c7]" x-text="btkiSearchResults.length + ' Pos Ditemukan'"></span>
            </div>
            <template x-for="item in btkiSearchResults" :key="item.code">
                <div @click="selectBtkiSearchItem(item)"
                     class="p-3 hover:bg-slate-50 dark:hover:bg-white/[0.04] cursor-pointer flex items-start justify-between gap-3 text-xs transition-colors">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="font-mono font-bold text-[#0284c7]" x-text="item.formatted_code || item.code"></span>
                            <span class="px-1.5 py-0.5 rounded text-[11px] font-bold"
                                  :class="item.has_lartas ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300'"
                                  x-text="item.has_lartas ? 'LARTAS' : 'NON LARTAS'"></span>
                            <span class="px-1.5 py-0.5 rounded text-[11px] bg-slate-100 dark:bg-white/10 font-semibold" x-text="'BK ' + (item.duty_bk || 0) + '%'"></span>
                        </div>
                        <p class="text-slate-600 dark:text-slate-300 text-[11px] mt-0.5 truncate" x-text="item.description"></p>
                    </div>
                    <span class="text-[11px] text-slate-400 font-semibold shrink-0">Pilih &rarr;</span>
                </div>
            </template>
        </div>
    </div>

    <!-- Toolbar Barang (Adopted from BC 2.0) -->
    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
        <div class="flex flex-wrap items-center gap-2">
            <span class="px-2.5 py-1 rounded-lg bg-[#0284c7] text-white font-bold text-xs font-mono tabular-nums" x-text="'TOTAL: ' + w.barang.length"></span>
            <div class="relative">
                <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-2"></i>
                <input type="text" x-model="barangSearch" placeholder="Filter uraian / HS Code..." aria-label="Filter uraian atau HS Code barang ekspor"
                       class="pl-8 pr-3 py-1.5 w-52 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs">
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5" x-data="{ brgUtilOpen: false }">
            <div class="relative" @click.outside="brgUtilOpen = false">
                <button type="button" @click="brgUtilOpen = !brgUtilOpen"
                        class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-50 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 font-semibold inline-flex items-center gap-1.5 cursor-pointer">
                    <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5 text-slate-500 dark:text-slate-400"></i>
                    <span>Alat Barang</span>
                    <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-slate-400 transition-transform" :class="brgUtilOpen ? 'rotate-180' : ''"></i>
                </button>
                <div x-show="brgUtilOpen" x-transition.opacity style="display: none;"
                     class="absolute right-0 mt-1.5 w-56 rounded-xl bg-white dark:bg-[#2C2C2E] border border-black/[0.08] dark:border-white/[0.12] py-1 z-30">
                    <button type="button" @click="csvImportModalOpen = true; brgUtilOpen = false" :disabled="isReadOnly"
                            class="w-full px-3 py-2 text-left text-xs font-medium text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50/70 dark:hover:bg-indigo-950/30 flex items-center gap-2 cursor-pointer disabled:opacity-50">
                        <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
                        <span>Paste Excel / CSV</span>
                    </button>
                    <button type="button" @click="syncAllHsRates(); brgUtilOpen = false" :disabled="syncingRates || isReadOnly"
                            class="w-full px-3 py-2 text-left text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2 cursor-pointer disabled:opacity-50 border-t border-black/[0.06] dark:border-white/[0.06]">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" :class="syncingRates ? 'animate-spin' : ''"></i>
                        <span x-text="syncingRates ? 'Sync Tarif...' : 'Sync Tarif BTKI'"></span>
                    </button>
                </div>
            </div>
            <button type="button" @click="openNewBarangModal()" :disabled="isReadOnly"
                    class="px-3.5 py-1.5 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white font-semibold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Tambah Barang</span>
            </button>
        </div>
    </div>

    <!-- Real-Time Rekonsiliasi Header vs Barang -->
    <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3 text-[11px]">
        <div class="flex flex-wrap items-center gap-3 font-mono">
            <div>
                <span class="text-slate-500">Total FOB Barang:</span>
                <strong class="text-slate-900 dark:text-white" x-text="(w.transaksi.kode_valuta || 'USD') + ' ' + formatNumber(totalBarangFob())"></strong>
                <span class="text-slate-400">(Header: <span x-text="formatNumber(w.transaksi.fob || 0)"></span>)</span>
            </div>
            <span class="text-slate-300 dark:text-slate-700">|</span>
            <div>
                <span class="text-slate-500">Total Netto:</span>
                <strong class="text-slate-900 dark:text-white" x-text="formatNumber(totalBarangNetto()) + ' kg'"></strong>
                <span class="text-slate-400">(Header: <span x-text="formatNumber(w.kemasan.netto || 0)"></span> kg)</span>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button"
                    x-show="!isReadOnly && totalBarangFob() > 0 && Math.abs(totalBarangFob() - Number(w.transaksi.fob || 0)) > 0.01"
                    @click="applyHeaderFobFromBarang()"
                    class="px-2.5 py-1 rounded-lg bg-amber-100 hover:bg-amber-200 dark:bg-amber-950/50 dark:hover:bg-amber-900/60 text-amber-900 dark:text-amber-200 font-semibold cursor-pointer">
                Samakan FOB Header
            </button>
            <button type="button"
                    x-show="!isReadOnly && Number(w.kemasan.netto || 0) > 0 && Math.abs(totalBarangNetto() - Number(w.kemasan.netto || 0)) > 0.5"
                    @click="prorateNettoToBarang()"
                    class="px-2.5 py-1 rounded-lg bg-sky-100 hover:bg-sky-200 dark:bg-sky-950/50 dark:hover:bg-sky-900/60 text-sky-900 dark:text-sky-200 font-semibold cursor-pointer">
                Proporsikan Netto dari Header
            </button>
        </div>
    </div>

    <!-- Table Barang Ekspor -->
    <div class="table-responsive table-freeze-right rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 dark:bg-white/[0.03] text-slate-500 dark:text-slate-400 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                <tr>
                    <th class="px-3 py-2.5 w-12 text-center">Seri</th>
                    <th class="px-3 py-2.5">HS Code (BTKI)</th>
                    <th class="px-3 py-2.5 text-center">Lartas</th>
                    <th class="px-3 py-2.5">Uraian Barang Ekspor</th>
                    <th class="px-3 py-2.5 text-right">Jumlah</th>
                    <th class="px-3 py-2.5 text-right">Netto (KG)</th>
                    <th class="px-3 py-2.5 text-right">FOB (<span x-text="w.transaksi.kode_valuta"></span>)</th>
                    <th class="px-3 py-2.5 text-center">Dok</th>
                    <th class="px-3 py-2.5 text-center">Tarif BK</th>
                    <th class="px-3 py-2.5 text-center sticky right-0 z-20 bg-slate-50 dark:bg-[#1C1C1E] border-l border-black/[0.06] dark:border-white/[0.08]">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                <template x-for="(item, idx) in filteredBarang()" :key="item._uid || idx">
                    <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.02] transition-colors">
                        <td class="px-3 py-3 text-center font-mono font-bold text-slate-700 dark:text-slate-300">
                            #<span x-text="item.seri || (item._origIdx + 1)"></span>
                        </td>
                        <td class="px-3 py-3">
                            <button type="button" @click="openInlineHsEditor(item._origIdx, $event)"
                                    class="inline-flex items-center gap-1.5 px-2 py-1 -mx-2 -my-1 rounded-lg hover:bg-sky-50 dark:hover:bg-sky-950/50 transition-colors cursor-pointer group"
                                    title="Klik untuk edit langsung atau cari daftar HS Code BTKI">
                                <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="(item.hs_code || '').replace(/\D/g, '').length === 8 ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                                <span class="font-mono font-bold text-[#0284c7]" x-text="item.hs_code ? formatHsCode(item.hs_code) : 'Pilih HS'"></span>
                                <i data-lucide="search" class="w-3 h-3 text-slate-400 group-hover:text-[#0284c7] shrink-0"></i>
                            </button>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <div class="flex flex-col items-center gap-1">
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold"
                                      :class="(item.pernyataan_lartas === 'Y' || item.has_lartas) ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300'"
                                      x-text="(item.pernyataan_lartas === 'Y' || item.has_lartas) ? 'LARTAS' : 'NON'"></span>
                                <template x-if="(item.pernyataan_lartas === 'Y' || item.has_lartas) && getLinkedDocsForBarang(item).length === 0">
                                    <button type="button" @click="goToStep(3)"
                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800/60 text-[11px] font-semibold transition-colors whitespace-nowrap"
                                            title="Item terkena Lartas ekspor namun belum ada dokumen izin tertaut. Klik untuk melampirkan di Tahap 3 (Dokumen).">
                                        <span>Lampirkan Izin</span>
                                        <span>&rarr;</span>
                                    </button>
                                </template>
                            </div>
                        </td>
                        <td class="px-3 py-3">
                            <div class="font-semibold text-slate-800 dark:text-white truncate max-w-[230px]" x-text="item.uraian || '-'"></div>
                            <div class="text-[11px] text-slate-400" x-text="(item.merk && item.merk !== '-' ? 'Merek: ' + item.merk + ' | ' : '') + 'Daerah Asal: ' + (item.daerah_asal || '3171')"></div>
                        </td>
                        <td class="px-3 py-3 text-right font-mono tabular-nums">
                            <div>
                                <span x-text="formatQty(item.jumlah)"></span> <span class="text-slate-400 text-[11px]" x-text="item.satuan"></span>
                            </div>
                            <div x-show="getCiplUnitHint(item)" class="text-[11px] text-slate-400 mt-0.5"
                                 x-text="'CIPL: ' + getCiplUnitHint(item)"></div>
                        </td>
                        <td class="px-3 py-3 text-right font-mono tabular-nums" x-text="formatNumber(item.netto)"></td>
                        <td class="px-3 py-3 text-right font-mono font-bold tabular-nums text-slate-900 dark:text-white" x-text="formatNumber(item.fob)"></td>
                        <td class="px-3 py-3 text-center font-mono text-[11px]">
                            <template x-if="getLinkedDocsForBarang(item).length > 0">
                                <div class="flex flex-wrap justify-center gap-1">
                                    <template x-for="ld in getLinkedDocsForBarang(item)" :key="ld.kode + '-' + ld.nomor">
                                        <span class="px-1.5 py-0.5 rounded bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/40 font-semibold text-[11px]"
                                              :title="ld.nomor"
                                              x-text="'[' + ld.kode + '] ' + ld.nomor"></span>
                                    </template>
                                </div>
                            </template>
                            <template x-if="getLinkedDocsForBarang(item).length === 0">
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 font-bold text-slate-500">0</span>
                            </template>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full font-mono text-[11px] font-bold"
                                  :class="(item.tarif_bk > 0) ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-400'"
                                  x-text="(item.tarif_bk || 0) + '%'">
                            </span>
                        </td>
                        <td class="px-3 py-3 text-center sticky right-0 z-10 bg-white dark:bg-[#1C1C1E] border-l border-black/[0.06] dark:border-white/[0.08]">
                            <div class="flex items-center justify-center gap-1">
                                <button type="button" @click="editBarangModal(item._origIdx)"
                                        aria-label="Edit Barang"
                                        class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-white/10 text-[#0284c7] cursor-pointer" title="Edit Barang">
                                    <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                </button>
                                <button type="button" @click="duplicateBarang(item._origIdx)" x-show="!isReadOnly"
                                        aria-label="Duplikat Barang"
                                        class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-white/10 text-slate-600 dark:text-slate-300 cursor-pointer" title="Duplikat Barang">
                                    <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                                </button>
                                <button type="button" @click="removeBarang(item._origIdx)"
                                        x-show="!isReadOnly && w.barang.length > 1"
                                        aria-label="Hapus Barang"
                                        class="p-1.5 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40 text-rose-600 cursor-pointer" title="Hapus Barang">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <!-- Popover Edit & Live Search HS Code Inline Tabel Barang Ekspor -->
    <div x-show="inlineHsIndex !== null" x-cloak
         @click.outside="closeInlineHsEditor()"
         :style="inlineHsStyle"
         class="fixed z-[200] w-[340px] max-w-[92vw] rounded-2xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] overflow-hidden text-xs">
        <div class="px-3 py-2 bg-slate-50 dark:bg-white/[0.04] border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-2">
            <span class="font-bold text-slate-800 dark:text-white" x-text="'Edit HS Seri #' + ((inlineHsIndex ?? 0) + 1)"></span>
            <button type="button" @click="closeInlineHsEditor()" aria-label="Tutup popover edit HS" class="text-slate-400 hover:text-slate-700 dark:hover:text-white font-bold cursor-pointer">✕</button>
        </div>
        <div class="p-2.5 space-y-2">
            <div class="flex gap-1.5">
                <input type="text" x-model="inlineHsQuery"
                       @input.debounce.200ms="fetchInlineHsList(false)"
                       @keydown.enter.prevent="commitInlineHsManual()"
                       @keydown.escape="closeInlineHsEditor()"
                       aria-label="Input 8-digit HS atau nama barang"
                       placeholder="Ketik 8-digit HS atau nama barang..."
                       class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                <button type="button" @click="fetchInlineHsList(true)"
                        class="px-2 py-1.5 rounded-xl bg-sky-50 dark:bg-sky-950/50 hover:bg-sky-100 text-[#0284c7] font-semibold shrink-0 cursor-pointer">List</button>
                <button type="button" @click="commitInlineHsManual()"
                        class="px-2.5 py-1.5 rounded-xl bg-[#0284c7] hover:bg-[#0369a1] text-white font-semibold shrink-0 cursor-pointer">Simpan</button>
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
                             x-text="'BK ' + (hsItem.duty_bk ?? 0) + '%'"></div>
                    </button>
                </template>
            </div>
        </div>
    </div>
</div>
