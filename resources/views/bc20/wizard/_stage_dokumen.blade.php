<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08] space-y-4">
    <!-- Toolbar Dokumen -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
        <div class="flex items-center gap-2">
            <span class="px-2.5 py-1 rounded-lg bg-[#0284c7]/10 text-[#0284c7] border border-[#0284c7]/20 font-bold text-xs font-mono tabular-nums"
                  x-text="'TOTAL: ' + w.dokumen.length"></span>
            <span class="text-xs font-semibold text-slate-700 dark:text-slate-300">Dokumen Pelengkap Pabean (PIB)</span>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs">
            <!-- Utilitas Dokumen Dropdown -->
            <x-action-menu label="Utilitas" size="sm" align="right" :width="232" title="Utilitas Dokumen">
                <button type="button" @click="toggleAiExtraction()" role="menuitem"
                        class="action-menu-item">
                    <i data-lucide="scan-eye" class="w-3.5 h-3.5 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true"></i>
                    <span x-text="useAiExtraction ? 'AI Vision: ON' : 'AI Vision: OFF'"></span>
                </button>
                <button type="button" @click="resyncFromDocuments()" role="menuitem"
                        :disabled="resyncing || isReadOnly"
                        class="action-menu-item !text-emerald-700 dark:!text-emerald-300 disabled:opacity-50">
                    <i data-lucide="scan-text" class="w-3.5 h-3.5 shrink-0" :class="resyncing ? 'animate-spin' : ''" aria-hidden="true"></i>
                    <span x-text="resyncing ? 'Membaca Dokumen...' : (useAiExtraction ? 'Re-Sync AI Vision' : 'Re-Sync Ekstraksi')"></span>
                </button>
                <div class="action-menu-divider"></div>
                <button type="button" @click="validateEcooDocs()" role="menuitem"
                        class="action-menu-item">
                    <i data-lucide="shield-check" class="w-3.5 h-3.5 text-emerald-600 shrink-0" aria-hidden="true"></i>
                    <span>Validasi eCOO</span>
                </button>
                <button type="button" @click="sortDocumentsAuto()" role="menuitem"
                        class="action-menu-item">
                    <i data-lucide="arrow-up-down" class="w-3.5 h-3.5 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                    <span>Urutkan Otomatis</span>
                </button>
            </x-action-menu>

            <!-- Unggah PDF / Bundle (Multi-File / ZIP) Cerdas -->
            <button type="button" @click="$refs.wizardBundleUploadInput.click()"
                    :disabled="bundleUploading"
                    class="px-3.5 py-1.5 rounded-xl border border-indigo-500/30 bg-indigo-50 hover:bg-indigo-100/80 dark:bg-indigo-950/40 dark:hover:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 font-semibold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50 transition-colors"
                    title="Unggah satu atau banyak file PDF sekaligus (Invoice, PL, BL, SKA) atau file ZIP. Sistem otomatis membedakan jenis dokumen & menautkan ke tabel.">
                <template x-if="bundleUploading">
                    <i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin"></i>
                </template>
                <template x-if="!bundleUploading">
                    <i data-lucide="layers" class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400"></i>
                </template>
                <span x-text="bundleUploading ? 'Memproses Bundle...' : 'Unggah PDF / Bundle (Multi-File & ZIP)'"></span>
            </button>
            <input type="file" x-ref="wizardBundleUploadInput" class="hidden" multiple accept=".pdf,.png,.jpg,.jpeg,.webp,.zip,.xlsx,.xls,.csv,.txt" @change="handleWizardBundleUpload($event)">

            <!-- Isi Manual -->
            <button type="button" @click="openNewDocModal()"
                    class="px-3.5 py-1.5 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white font-semibold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                    title="Tambah data dokumen pelengkap secara manual dengan fitur auto-fill & lampirkan berkas">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>+ Isi manual</span>
            </button>
        </div>
    </div>

    <!-- Smart Bundle & Checklist Dokumen Wajib -->
    <div class="p-3 rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] text-xs flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2 text-slate-700 dark:text-slate-300">
            <i data-lucide="sparkles" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
            <span><strong>Checklist Dokumen Wajib &amp; Auto-Deteksi 72 Jenis Dokumen PIB:</strong></span>
            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                  :class="w.dokumen.some(d => d.kodeDokumen === '380') ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-rose-100 text-rose-800 dark:bg-rose-950/50 dark:text-rose-300'">
                <span x-text="w.dokumen.some(d => d.kodeDokumen === '380') ? '380 Invoice (Ada)' : '380 Invoice (Kurang)'"></span>
            </span>
            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                  :class="w.dokumen.some(d => d.kodeDokumen === '705' || d.kodeDokumen === '740') ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-rose-100 text-rose-800 dark:bg-rose-950/50 dark:text-rose-300'">
                <span x-text="w.dokumen.some(d => d.kodeDokumen === '705' || d.kodeDokumen === '740') ? '705/740 B/L-AWB (Ada)' : '705/740 B/L-AWB (Kurang)'"></span>
            </span>
            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                  :class="w.dokumen.some(d => d.kodeDokumen === '217') ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300'">
                <span x-text="w.dokumen.some(d => d.kodeDokumen === '217') ? '217 Packing List (Ada)' : '217 Packing List (Kurang)'"></span>
            </span>
        </div>
        <div class="flex items-center gap-2 text-[11px] font-medium text-slate-500 dark:text-slate-400">
            <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-emerald-500"></span> PDF Siap Preview</span>
            <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-amber-500"></span> Metadata Saja</span>
        </div>
    </div>

    <!-- Auto-Checklist Dokumen Izin Lartas (Otomatis dari HS Code) -->
    <div x-show="getRequiredLartasDocs().length > 0" x-cloak class="p-4 rounded-xl bg-amber-50/80 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 space-y-2.5 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2 text-amber-900 dark:text-amber-200 font-bold">
                <i data-lucide="shield-alert" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0"></i>
                <span>Persyaratan Dokumen Izin Lartas (Otomatis dari HS Code)</span>
            </div>
            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-900/50 text-amber-800 dark:text-amber-200"
                  x-text="getRequiredLartasDocs().filter(r => r.isFulfilled).length + ' / ' + getRequiredLartasDocs().length + ' Terpenuhi'"></span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
            <template x-for="req in getRequiredLartasDocs()" :key="req.key">
                <div class="p-2.5 rounded-xl bg-white dark:bg-[#1C1C1E] border border-amber-200/70 dark:border-amber-800/40 flex items-center justify-between gap-2">
                    <div class="min-w-0 space-y-0.5">
                        <div class="flex items-center gap-1.5">
                            <span class="px-1.5 py-0.5 rounded bg-amber-100 dark:bg-amber-900/60 text-amber-800 dark:text-amber-200 font-mono font-bold text-[11px]" x-text="req.kode_dokumen"></span>
                            <span class="font-semibold text-slate-800 dark:text-white truncate" x-text="req.nama_dokumen" :title="req.nama_dokumen"></span>
                        </div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate" x-text="req.instansi + ' • Seri #' + req.seriList.join(', #') + ' (HS ' + req.hsCodes.join(', ') + ')'"></div>
                    </div>
                    <div class="shrink-0">
                        <template x-if="req.isFulfilled">
                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-[11px] font-bold">
                                &check; Terlampir
                            </span>
                        </template>
                        <template x-if="!req.isFulfilled">
                            <button type="button" @click="openLartasUploadModal(req)" :disabled="isReadOnly"
                                    class="px-2.5 py-1 rounded-lg bg-[#0284c7] hover:bg-[#0066D6] text-white text-[11px] font-semibold cursor-pointer disabled:opacity-50 transition-colors">
                                + Upload Izin
                            </button>
                        </template>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- Table Dokumen Pelengkap -->
    <div class="table-responsive rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 dark:bg-white/[0.03] text-slate-500 dark:text-slate-400 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                <tr>
                    <th class="px-3 py-2.5 w-14 text-center">Seri</th>
                    <th class="px-3 py-2.5">Jenis Dokumen</th>
                    <th class="px-3 py-2.5 text-center">eCOO Status</th>
                    <th class="px-3 py-2.5">Nomor Dokumen</th>
                    <th class="px-3 py-2.5">Tanggal</th>
                    <th class="px-3 py-2.5 text-center">Status Berkas</th>
                    <th class="px-3 py-2.5 text-center sticky right-0 z-20 bg-slate-50 dark:bg-[#1C1C1E] border-l border-black/[0.06] dark:border-white/[0.08] table-freeze-right">Aksi &amp; Re-Upload</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                <template x-for="(doc, idx) in w.dokumen" :key="idx">
                    <tr @click="selectDocForPreview(doc)"
                        :class="isDocActiveInPreview(doc) ? 'bg-[#0284c7]/10 dark:bg-[#0284c7]/15' : 'hover:bg-slate-50/80 dark:hover:bg-white/[0.02]'"
                        class="transition-colors cursor-pointer">
                        <!-- Seri -->
                        <td class="px-3 py-3 text-center">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/50 font-mono font-bold text-[11px]">
                                &check; <span x-text="doc.seriDokumen"></span>
                            </span>
                        </td>

                        <!-- Jenis Dokumen -->
                        <td class="px-3 py-3">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-slate-800 dark:text-white" x-text="doc.namaDokumen ? doc.namaDokumen : getDocTypeLabel(doc.kodeDokumen)"></span>
                                <span class="px-1.5 py-0.5 rounded bg-black/5 dark:bg-white/10 font-mono text-[11px] text-slate-500" x-text="doc.kodeDokumen"></span>
                            </div>
                            <div x-show="doc.namaDokumen && doc.namaDokumen !== getDocTypeLabel(doc.kodeDokumen)"
                                 class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5"
                                 x-text="getDocTypeLabel(doc.kodeDokumen)"></div>
                            <div class="mt-1 inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-sky-50 dark:bg-sky-950/30 text-[#0284c7] dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/40 text-[11px] font-medium">
                                <i data-lucide="arrow-right" class="w-2.5 h-2.5 shrink-0"></i>
                                <span x-text="'PIB: ' + getDocPlacement(doc.kodeDokumen).pib_section"></span>
                            </div>
                        </td>

                        <!-- eCOO Status -->
                        <td class="px-3 py-3 text-center text-slate-500 dark:text-slate-400">
                            <span x-text="doc.ecooStatus || '-'"
                                  :class="(doc.ecooStatus && doc.ecooStatus !== '-') ? 'px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 font-semibold text-[11px]' : ''"></span>
                        </td>

                        <!-- Nomor Dokumen -->
                        <td class="px-3 py-3">
                            <div class="space-y-0.5">
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[11px] font-semibold"
                                      :class="(doc.nomorDokumen && doc.nomorDokumen !== '-') ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300'"
                                      x-text="(doc.nomorDokumen && doc.nomorDokumen !== '-') ? 'Terisi' : 'Kosong'">
                                </span>
                                <div class="font-mono font-semibold text-slate-800 dark:text-slate-200 text-xs" x-text="doc.nomorDokumen || '-'"></div>
                            </div>
                        </td>

                        <!-- Tanggal Dokumen -->
                        <td class="px-3 py-3">
                            <div class="space-y-0.5">
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[11px] font-semibold"
                                      :class="(doc.tanggalDokumen && doc.tanggalDokumen !== '-') ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300'"
                                      x-text="(doc.tanggalDokumen && doc.tanggalDokumen !== '-') ? 'Valid' : 'Kosong'">
                                </span>
                                <div class="font-mono text-slate-700 dark:text-slate-300 text-xs tabular-nums" x-text="doc.tanggalDokumen || '-'"></div>
                            </div>
                        </td>

                        <!-- Status Berkas Fisik -->
                        <td class="px-3 py-3 text-center">
                            <template x-if="doc.shipmentDocumentId">
                                <button type="button" @click.stop="selectDocForPreview(doc)"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/50 hover:bg-emerald-100 transition-colors cursor-pointer"
                                        title="Klik untuk membuka preview di panel kiri">
                                    <i data-lucide="file-check" class="w-3 h-3 text-emerald-600"></i>
                                    <span>PDF Tersedia</span>
                                </button>
                            </template>
                            <template x-if="!doc.shipmentDocumentId">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-medium bg-amber-50 dark:bg-amber-950/30 text-amber-700 dark:text-amber-400 border border-amber-200/80"
                                      title="Belum ada berkas PDF terhubung. Klik tombol upload di samping untuk melampirkan.">
                                    <i data-lucide="file-warning" class="w-3 h-3 text-amber-600"></i>
                                    <span>Metadata Saja</span>
                                </span>
                            </template>
                        </td>

                        <!-- Aksi & Re-Upload Per Baris -->
                        <td class="px-3 py-3 whitespace-nowrap sticky right-0 z-10 bg-white dark:bg-[#1C1C1E] border-l border-black/[0.06] dark:border-white/[0.08] table-freeze-right" @click.stop>
                            <div class="flex items-center justify-center gap-1">
                                <!-- Re-upload / Unggah File Khusus Baris Ini -->
                                <button type="button"
                                        @click="$refs['reuploadInput_' + idx].click()"
                                        :disabled="singleDocUploadingIndex === idx"
                                        aria-label="Unggah ulang file dokumen"
                                        :title="doc.shipmentDocumentId ? 'Ganti / upload ulang file PDF untuk seri #' + doc.seriDokumen : 'Unggah file PDF fisik untuk seri #' + doc.seriDokumen"
                                        :class="doc.shipmentDocumentId ? 'text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-950/30' : 'text-[#0284c7] hover:bg-[#0284c7]/10'"
                                        class="p-1.5 rounded-lg transition-colors cursor-pointer inline-flex items-center gap-1">
                                    <template x-if="singleDocUploadingIndex === idx">
                                        <i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin text-[#0284c7]"></i>
                                    </template>
                                    <template x-if="singleDocUploadingIndex !== idx">
                                        <i :data-lucide="doc.shipmentDocumentId ? 'refresh-cw' : 'upload-cloud'" class="w-3.5 h-3.5"></i>
                                    </template>
                                </button>
                                <input type="file" :x-ref="'reuploadInput_' + idx" class="hidden" accept=".pdf,.png,.jpg,.jpeg,.webp" @change="handleSingleDocReupload(idx, $event)">

                                <!-- Preview PDF -->
                                <button type="button"
                                        @click="previewDocumentRow(doc)"
                                        aria-label="Preview dokumen"
                                        :title="doc.shipmentDocumentId ? 'Preview langsung berkas di panel kiri' : 'Belum ada berkas fisik terlampir'"
                                        :class="doc.shipmentDocumentId ? 'text-[#0284c7] hover:bg-[#0284c7]/10' : 'text-slate-300 dark:text-slate-600 cursor-not-allowed'"
                                        class="p-1.5 rounded-lg transition-colors cursor-pointer">
                                    <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                                </button>

                                <!-- Edit Dokumen -->
                                <button type="button" @click="openEditDocModal(idx)" title="Edit dokumen" aria-label="Edit dokumen"
                                        class="p-1.5 rounded-lg text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-white/10 transition-colors cursor-pointer">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                </button>

                                <!-- Duplikat Baris -->
                                <button type="button" @click="duplicateDocRow(idx)" title="Duplikat baris" aria-label="Duplikat baris dokumen"
                                        class="p-1.5 rounded-lg text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-white/10 transition-colors cursor-pointer">
                                    <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                                </button>

                                <!-- Hapus Dokumen -->
                                <button type="button" @click="removeDocRow(idx)" title="Hapus dokumen" aria-label="Hapus dokumen"
                                        class="p-1.5 rounded-lg text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30 transition-colors cursor-pointer">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <!-- Modal Form Cerdas: Tambah / Edit Dokumen Manual & Lampiran Berkas -->
    <div x-show="docModalOpen"
         x-cloak
         @keydown.escape.window="docModalOpen = false"
         role="dialog"
         aria-modal="true"
         aria-labelledby="bc20-doc-modal-title"
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="docModalOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl flex flex-col overflow-hidden">
            <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
                <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
            </div>
            <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <div class="w-7 h-7 rounded-xl bg-[#0284c7]/10 flex items-center justify-center text-[#0284c7] shrink-0">
                        <i data-lucide="file-plus" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="bc20-doc-modal-title" class="font-bold text-sm text-slate-900 dark:text-white truncate" x-text="editingDocIndex === null ? 'Tambah Dokumen Pelengkap' : 'Edit Dokumen Seri #' + (editingDocIndex + 1)"></h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Standar Pengisian Dokumen Pabean CEISA 4.0</p>
                    </div>
                </div>
                <button type="button" @click="docModalOpen = false" aria-label="Tutup" class="w-10 h-10 rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center shrink-0 cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 pb-24 sm:pb-6">

            <div class="space-y-3.5 text-xs">
                <!-- Banner Auto-Fill Izin Lartas -->
                <div x-show="docForm._lartasContext" x-cloak class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 text-amber-900 dark:text-amber-200 space-y-1">
                    <div class="flex items-center gap-1.5 font-bold">
                        <i data-lucide="shield-check" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0"></i>
                        <span>Auto-Isi Izin Lartas: <span class="font-mono" x-text="docForm.kodeDokumen"></span> — <span x-text="docForm._lartasContext?.nama_dokumen"></span></span>
                    </div>
                    <p class="text-[11px]" x-text="'Instansi: ' + (docForm._lartasContext?.instansi || '-') + ' • Otomatis ditautkan ke Seri #' + (docForm._lartasTargetSeris || []).join(', #')"></p>
                </div>

                <!-- Jenis Dokumen (Pencarian 70+ Jenis Standar CEISA 4.0) -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <label for="bc20_doc_type_search" class="font-semibold text-slate-700 dark:text-slate-300">Jenis Dokumen Pabean <span class="text-rose-500">*</span></label>
                        <span class="px-2 py-0.5 rounded-full bg-[#0284c7]/10 text-[#0284c7] font-mono font-semibold text-[11px]"
                              x-text="totalDocCatalogCount + ' jenis dokumen CEISA 4.0'"></span>
                    </div>

                    <!-- Quick-Pick Chips untuk Dokumen Populer -->
                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="qp in docQuickPicks" :key="'qp20-' + qp.code">
                            <button type="button"
                                    @click="docForm.kodeDokumen = qp.code"
                                    :class="String(docForm.kodeDokumen) === String(qp.code)
                                        ? 'bg-[#0284c7] text-white border-[#0284c7]'
                                        : 'bg-slate-50 dark:bg-white/[0.04] text-slate-700 dark:text-slate-300 border-slate-200 dark:border-white/10 hover:bg-slate-100 dark:hover:bg-white/10'"
                                    class="px-2 py-1 rounded-lg border text-[11px] font-semibold transition-colors cursor-pointer">
                                <span class="font-mono opacity-80" x-text="qp.code"></span>
                                <span x-text="qp.short"></span>
                            </button>
                        </template>
                    </div>

                    <!-- Pencarian Cepat + Pilihan Aktif -->
                    <div class="relative">
                        <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                        <input id="bc20_doc_type_search"
                               type="text"
                               x-model="docTypeSearch"
                               placeholder="Cari jenis atau kode dokumen (misal: COA, Manifest, Spesifikasi, MSDS, 800, 707)..."
                               class="w-full pl-8 pr-8 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs">
                        <button type="button" x-show="docTypeSearch" @click="docTypeSearch = ''"
                                aria-label="Reset pencarian jenis dokumen"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer" title="Reset pencarian">
                            <i data-lucide="x" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>

                    <!-- Kartu Terpilih Saat Ini & Penempatan PIB -->
                    <div class="px-3 py-2 rounded-xl bg-sky-50/80 dark:bg-sky-950/30 border border-sky-200/80 dark:border-sky-800/50 space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="px-2 py-0.5 rounded-md bg-[#0284c7] text-white font-mono font-bold text-[11px] shrink-0" x-text="docForm.kodeDokumen"></span>
                                <span class="font-semibold text-slate-900 dark:text-white truncate" x-text="getDocTypeLabel(docForm.kodeDokumen)"></span>
                            </div>
                            <span class="text-[11px] font-bold text-[#0284c7] shrink-0">Terpilih</span>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-sky-800 dark:text-sky-200 pt-1 border-t border-sky-200/60 dark:border-sky-800/40">
                            <span><strong>Penempatan Otomatis PIB:</strong> <span x-text="getDocPlacement(docForm.kodeDokumen).pib_section"></span></span>
                            <span x-show="getDocPlacement(docForm.kodeDokumen).auto_link_barang" class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300 font-semibold text-[11px]">Taut Otomatis ke Barang</span>
                        </div>
                    </div>

                    <!-- Daftar Jenis Dokumen Tergrup & Dapat Dicari -->
                    <div class="max-h-48 overflow-y-auto rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50/60 dark:bg-[#2C2C2E]/60 p-1.5 space-y-2">
                        <template x-for="grp in filteredDocGroups" :key="'grp20-' + grp.group">
                            <div>
                                <div class="px-2 py-1 text-[11px] font-bold text-slate-500 dark:text-slate-400" x-text="grp.group"></div>
                                <div class="space-y-0.5">
                                    <template x-for="item in grp.items" :key="'opt20-' + item.code">
                                        <button type="button"
                                                @click="docForm.kodeDokumen = item.code"
                                                :class="String(docForm.kodeDokumen) === String(item.code)
                                                    ? 'bg-[#0284c7]/15 text-[#0284c7] dark:text-sky-300 font-bold border-[#0284c7]/30'
                                                    : 'text-slate-700 dark:text-slate-200 hover:bg-white dark:hover:bg-white/10 border-transparent'"
                                                class="w-full text-left px-2.5 py-1.5 rounded-lg border text-xs flex items-center justify-between gap-2 transition-colors cursor-pointer">
                                            <span class="flex items-center gap-2 min-w-0">
                                                <span class="font-mono font-bold text-[11px] w-9 shrink-0" x-text="item.code"></span>
                                                <span class="truncate" x-text="item.label"></span>
                                            </span>
                                            <i data-lucide="check" class="w-3.5 h-3.5 shrink-0" x-show="String(docForm.kodeDokumen) === String(item.code)"></i>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <div x-show="filteredDocGroups.length === 0" class="py-4 text-center text-[11px] text-slate-400">
                            Tidak ada jenis dokumen yang cocok. Pilih kode <button type="button" @click="docForm.kodeDokumen = '999'; docTypeSearch = ''" class="text-[#0284c7] font-bold underline cursor-pointer">999 (Custom)</button> dan tulis namanya di bawah.
                        </div>
                    </div>
                </div>

                <!-- Nama / Keterangan Khusus Dokumen (Opsional - Tercetak di PIB) -->
                <div>
                    <label for="bc20_doc_nama" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                        Nama / Judul Spesifik Dokumen <span class="text-slate-400 font-normal">(Opsional — tercetak di PIB)</span>
                    </label>
                    <input id="bc20_doc_nama" type="text"
                           x-model="docForm.namaDokumen"
                           :placeholder="String(docForm.kodeDokumen) === '999' ? 'Wajib isi nama dokumen (misal: Mill Certificate / Surat Pernyataan)' : 'Kosongkan untuk pakai nama standar, atau isi judul khusus (misal: COA Batch #2026)'"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs">
                </div>

                <!-- Nomor Dokumen (Auto-Uppercase & Quick Fill) -->
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="bc20_doc_nomor" class="font-semibold text-slate-700 dark:text-slate-300">Nomor Dokumen <span class="text-rose-500">*</span></label>
                        <div class="flex items-center gap-1.5 text-[11px]">
                            @if(isset($shipment) && $shipment->nomor_bl_awb)
                            <button type="button" @click="docForm.nomorDokumen = '{{ addslashes($shipment->nomor_bl_awb) }}'" class="text-[#0284c7] font-semibold hover:underline cursor-pointer" title="Gunakan nomor B/L pengapalan">
                                + BL: {{ $shipment->nomor_bl_awb }}
                            </button>
                            @endif
                            @if(isset($shipment) && $shipment->invoice_number)
                            <button type="button" @click="docForm.nomorDokumen = '{{ addslashes($shipment->invoice_number) }}'" class="text-emerald-600 font-semibold hover:underline cursor-pointer" title="Gunakan nomor Invoice pengapalan">
                                + INV: {{ $shipment->invoice_number }}
                            </button>
                            @endif
                        </div>
                    </div>
                    <input id="bc20_doc_nomor" type="text"
                           x-model="docForm.nomorDokumen"
                           @input="docForm.nomorDokumen = $event.target.value.toUpperCase()"
                           placeholder="Masukkan nomor dokumen..."
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono font-bold uppercase tracking-wider text-xs">
                </div>

                <!-- Tanggal Dokumen dengan Quick Buttons -->
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="bc20_doc_tanggal" class="font-semibold text-slate-700 dark:text-slate-300">Tanggal Dokumen <span class="text-rose-500">*</span></label>
                        <div class="flex gap-1.5 text-[11px]">
                            <button type="button" @click="setDocDateToday()" class="text-[#0284c7] hover:underline font-medium cursor-pointer">Hari Ini</button>
                            <span class="text-slate-300">|</span>
                            <button type="button" @click="setDocDateYesterday()" class="text-[#0284c7] hover:underline font-medium cursor-pointer">Kemarin</button>
                            <span class="text-slate-300">|</span>
                            <button type="button" @click="setDocDateSevenDaysAgo()" class="text-[#0284c7] hover:underline font-medium cursor-pointer">7 Hari Lalu</button>
                        </div>
                    </div>
                    <input id="bc20_doc_tanggal" type="date" x-model="docForm.tanggalDokumen" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs">
                </div>

                <!-- Lampirkan Berkas PDF/Gambar Langsung (Optimasi Baru!) -->
                <div class="p-3 rounded-2xl bg-slate-50 dark:bg-white/[0.03] border border-dashed border-slate-200 dark:border-white/15 space-y-2">
                    <label for="bc20_doc_file" class="block font-semibold text-slate-700 dark:text-slate-300">Lampirkan Berkas Fisik PDF (Opsional)</label>
                    <div class="flex items-center gap-2">
                        <input id="bc20_doc_file" type="file" x-ref="docModalFileInput" accept=".pdf,.png,.jpg,.jpeg,.webp" class="text-xs file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                    </div>
                    <div class="flex items-center justify-between pt-1 text-[11px] text-slate-500">
                        <span>Atau pilih dari berkas tersimpan:</span>
                        <select x-model="docForm.shipmentDocumentId" aria-label="Pilih berkas tersimpan" class="px-2 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] dark:text-white text-[11px] max-w-[200px]">
                            <option value="">-- Tanpa Berkas Fisik --</option>
                            <template x-for="pf in previewFiles" :key="pf.id">
                                <option :value="pf.id" x-text="pf.nama_file + ' (' + pf.jenis_dokumen + ')'"></option>
                            </template>
                        </select>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-between gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" @click="docModalOpen = false" class="btn-apple-gray !h-10 !px-4 !text-xs">
                    Batal
                </button>
                <div class="flex items-center gap-2">
                    <button type="button" @click="saveDocModal(true)" :disabled="modalSaving"
                            x-show="editingDocIndex === null"
                            class="btn-apple-gray !h-10 !px-3.5 !text-xs disabled:opacity-50"
                            title="Simpan dokumen ini dan tetap buka modal untuk langsung mengisi dokumen berikutnya">
                        <i data-lucide="plus-circle" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                        <span>Simpan &amp; Tambah Lagi</span>
                    </button>
                    <button type="button" @click="saveDocModal(false)" :disabled="modalSaving" class="btn-apple-filled !h-10 !px-4 !text-xs disabled:opacity-50">
                        <template x-if="modalSaving">
                            <i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin"></i>
                        </template>
                        <span x-text="modalSaving ? 'Menyimpan...' : 'Simpan Baris Dokumen'"></span>
                    </button>
                </div>
            </div>
            </div>
        </div>
    </div>
</div>
