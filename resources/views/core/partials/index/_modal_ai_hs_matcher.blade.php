    <!-- 5. MODAL DETEKSI & PENCOCOKAN HS CODE DENGAN PRODUK MENGGUNAKAN AI -->
    <div x-show="aiModalOpen" 
         x-cloak 
         role="dialog"
         aria-modal="true"
         aria-label="Deteksi Pos Tarif HS Code dan Lartas AI"
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="aiModalOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-xs space-y-4">
            
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-[#0284c7]/10 text-[#0284c7] dark:text-[#0A84FF] flex items-center justify-center font-semibold">
                        <i data-lucide="sparkles" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">AI HS Code &amp; Lartas Product Detector (BTKI 2022)</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Pencocokan pos tarif 8-digit BTKI, tarif BM/BK/PPN, dan persyaratan dokumen perizinan K/L.</p>
                    </div>
                </div>
                <button type="button" @click="aiModalOpen = false" aria-label="Tutup modal deteksi HS AI" class="min-w-[44px] min-h-[44px] sm:min-w-[32px] sm:min-h-[32px] inline-flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <div class="space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Arah Layanan Pabean:</label>
                        <select x-model="direction" class="w-full px-3 py-1.5 rounded-xl border border-black/10 dark:border-white/10 bg-slate-50 dark:bg-white/5 font-medium text-slate-800 dark:text-slate-200 focus:outline-none">
                            <option value="import">Impor (BC 2.0 / PIB)</option>
                            <option value="export">Ekspor (BC 3.0 / PEB)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Model AI Engine:</label>
                        <select x-model="aiModel" class="w-full px-3 py-1.5 rounded-xl border border-black/10 dark:border-white/10 bg-slate-50 dark:bg-white/5 font-mono text-[11px] font-semibold text-slate-800 dark:text-slate-200 focus:outline-none">
                            <option value="cx/gpt-6-astra">cx/gpt-6-astra (Rekomendasi Utama)</option>
                            <option value="cx/gpt-6-astra-xhigh">cx/gpt-6-astra-xhigh (Ultra Precision)</option>
                            <option value="cx/gpt-5.6-terra">cx/gpt-5.6-terra (Customs Specialized)</option>
                            <option value="cx/gpt-5.6-sol">cx/gpt-5.6-sol</option>
                            <option value="ag/gemini-3.8-flash-high">ag/gemini-3.8-flash-high</option>
                            <option value="ag/gemini-3.8-flash-medium">ag/gemini-3.8-flash-medium</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Deskripsi / Uraian Produk Komoditas:</label>
                    <textarea x-model="productText" 
                              rows="3" 
                              placeholder="Ketik nama produk, spesifikasi bahan baku, merek, atau deskripsi barang (contoh: Laptop Asus ROG Intel i7 RAM 16GB, Kopi Arabika Gayo, Kaos Polos Katun Combed 30s...)" 
                              class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-[#0284c7]"></textarea>
                </div>

                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 pt-1">
                    <div class="flex items-center gap-1 text-[11px] text-slate-400">
                        <span>Contoh cepat:</span>
                        <button type="button" @click="productText = 'Laptop Gaming 15.6 inch Intel Core i7 SSD 512GB RAM 16GB'; direction = 'import';" class="text-[#0284c7] hover:underline font-semibold">Laptop (Lartas)</button>
                        <span>&bull;</span>
                        <button type="button" @click="productText = 'Kopi Arabika Roasting Kemasan Retail 250 Gram Asli Gayo'; direction = 'export';" class="text-[#0284c7] hover:underline font-semibold">Kopi (Ekspor)</button>
                        <span>&bull;</span>
                        <button type="button" @click="productText = 'Kain Tenun Sutra Motif Batik Tradisional'; direction = 'import';" class="text-[#0284c7] hover:underline font-semibold">Tekstil</button>
                    </div>

                    <button type="button" 
                            @click="detect()" 
                            :disabled="loading || !productText.trim()" 
                            class="px-4 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0062CC] text-white font-bold text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors active:scale-[0.98] disabled:opacity-50 cursor-pointer">
                        <template x-if="loading">
                            <span class="inline-flex items-center gap-1.5">
                                <svg class="animate-spin h-3.5 w-3.5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>Menganalisis BTKI &amp; Lartas...</span>
                            </span>
                        </template>
                        <template x-if="!loading">
                            <span class="inline-flex items-center gap-1.5">
                                <span>Pindai &amp; Cocokkan Pos Tarif AI</span>
                            </span>
                        </template>
                    </button>
                </div>
            </div>

            <template x-if="errorMsg">
                <div class="p-3 rounded-xl bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-800 text-red-600 dark:text-red-400 text-xs">
                    <strong class="font-bold">Error:</strong> <span x-text="errorMsg"></span>
                </div>
            </template>

            <div x-show="result" x-cloak class="mt-4 p-4 rounded-2xl border border-black/10 dark:border-white/10 bg-slate-50/70 dark:bg-white/[0.02] space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="text-[11px] font-bold text-slate-400 tracking-normal">Hasil Pencocokan Pos Tarif BTKI 2022</div>
                        <div class="flex items-center gap-2 mt-0.5">
                            <span class="font-mono font-semibold text-lg text-indigo-700 dark:text-indigo-400" x-text="result?.code"></span>
                            <button type="button" @click="navigator.clipboard.writeText(result?.code); window.SwalToast && window.SwalToast.fire({ icon: 'success', title: 'Pos tarif disalin!' });" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 inline-flex items-center p-1 cursor-pointer" title="Salin Pos Tarif">
                                <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                            </button>
                        </div>
                        <div class="font-semibold text-slate-900 dark:text-white mt-1" x-text="result?.desc"></div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5" x-text="result?.legal"></div>
                    </div>

                    <div class="shrink-0 text-right">
                        <template x-if="result?.has_lartas">
                            <div>
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800 border border-amber-300 inline-flex items-center gap-1">
                                    <i data-lucide="alert-triangle" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                    <span>WAJIB LARTAS</span>
                                </span>
                                <div class="text-[11px] text-amber-700 dark:text-amber-400 font-semibold mt-1" x-text="result?.lartas"></div>
                            </div>
                        </template>
                        <template x-if="!result?.has_lartas">
                            <div>
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800 border border-emerald-300 inline-flex items-center gap-1">
                                    <i data-lucide="check-circle-2" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                    <span>BEBAS LARTAS</span>
                                </span>
                                <div class="text-[11px] text-emerald-700 dark:text-emerald-400 font-medium mt-1">Non-Lartas (Langsung Proses)</div>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] text-center overflow-hidden">
                    <div class="p-2.5">
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 font-semibold" x-text="direction === 'import' ? 'Bea Masuk (BM)' : 'Bea Keluar (BK)'"></span>
                        <span class="font-mono font-bold text-xs tabular-nums text-slate-900 dark:text-white" x-text="(result?.rates?.bm ?? result?.bm ?? result?.rates?.bk ?? result?.bk ?? 0) + '%'"></span>
                    </div>
                    <div class="p-2.5">
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 font-semibold">PPN Impor</span>
                        <span class="font-mono font-bold text-xs tabular-nums text-slate-900 dark:text-white" x-text="(result?.rates?.ppn ?? result?.ppn ?? 11) + '%'"></span>
                    </div>
                    <div class="p-2.5">
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 font-semibold">AI Model</span>
                        <span class="font-mono font-bold text-[11px] text-indigo-600 dark:text-indigo-400" x-text="result?.ai_model_used || aiModel"></span>
                    </div>
                    <div class="p-2.5">
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 font-semibold">Akurasi</span>
                        <span class="font-mono font-bold text-xs tabular-nums text-emerald-600 dark:text-emerald-400" x-text="(result?.confidence ?? 98) + '%'"></span>
                    </div>
                </div>

                <div class="pt-2 flex justify-end gap-2 border-t border-black/[0.06] dark:border-white/[0.06]">
                    <template x-if="direction === 'import'">
                        <a :href="'{{ route('bc20.create') }}?pos_tarif=' + encodeURIComponent(result?.code) + '&uraian=' + encodeURIComponent(result?.desc)" 
                           class="btn-apple-filled text-xs py-1.5 px-3 inline-flex items-center gap-1">
                            <span>Buat PIB BC 2.0 dengan HS Ini &rarr;</span>
                        </a>
                    </template>
                    <template x-if="direction === 'export'">
                        <a :href="'{{ route('bc30.create') }}?pos_tarif=' + encodeURIComponent(result?.code) + '&uraian=' + encodeURIComponent(result?.desc)" 
                           class="btn-apple-filled text-xs py-1.5 px-3 inline-flex items-center gap-1">
                            <span>Buat PEB BC 3.0 dengan HS Ini &rarr;</span>
                        </a>
                    </template>
                </div>
            </div>
        </div>
    </div>
