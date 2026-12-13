    <!-- Modal Tarik & Impor Data CEISA 4.0 (Read-Only) -->
    @can('setting.manage')
    <div id="modal-sync-ceisa" x-data="{ tab: 'api' }" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Tarik dan Impor Data CEISA 4.0">
        <div onclick="document.getElementById('modal-sync-ceisa').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 p-5 sm:p-6 pb-24 sm:pb-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] pb-3">
                <div>
                    <h3 class="text-base font-bold text-black dark:text-white">Tarik &amp; Impor Data CEISA 4.0</h3>
                    <p class="text-xs text-black/55 dark:text-white/55 mt-0.5">Tarik status real-time via Nomor Aju atau impor file ekspor Portal CEISA (.xlsx / .json / .pdf).</p>
                </div>
                <button type="button" onclick="document.getElementById('modal-sync-ceisa').classList.add('hidden')" aria-label="Tutup modal sync CEISA" class="min-w-[44px] min-h-[44px] sm:min-w-[32px] sm:min-h-[32px] inline-flex items-center justify-center rounded-xl text-black/45 hover:text-black dark:text-white/45 dark:hover:text-white cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 p-1 rounded-xl bg-black/[0.04] dark:bg-white/[0.06] text-xs font-semibold">
                <button type="button" @click="tab = 'api'"
                        :class="tab === 'api' ? 'bg-white dark:bg-[#2C2C2E] text-black dark:text-white' : 'text-black/55 dark:text-white/55'"
                        class="min-h-[40px] sm:min-h-0 py-2 px-3 rounded-lg transition cursor-pointer">
                    1. Tarik Status API (26 Digit)
                </button>
                <button type="button" @click="tab = 'import'"
                        :class="tab === 'import' ? 'bg-white dark:bg-[#2C2C2E] text-black dark:text-white' : 'text-black/55 dark:text-white/55'"
                        class="min-h-[40px] sm:min-h-0 py-2 px-3 rounded-lg transition cursor-pointer">
                    2. Impor File CEISA (.xlsx/.json/.pdf)
                </button>
            </div>

            <form x-show="tab === 'api'" action="{{ route('config.sync-document') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="doc_sync_nomor_aju" class="block text-xs font-bold text-black/80 dark:text-white/85 mb-1.5">Nomor Aju (26 Digit) <span class="text-rose-500">*</span></label>
                    <input type="text" id="doc_sync_nomor_aju" name="nomor_aju" required maxlength="30"
                           placeholder="Contoh: 000020AGO29220260929001562"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-black/15 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-sm font-mono text-black dark:text-white">
                </div>
                <label class="inline-flex items-center space-x-2 text-xs text-black/75 dark:text-white/75 cursor-pointer">
                    <input type="checkbox" name="auto_create_shipment" value="1" checked class="w-4 h-4 text-[#0284c7] rounded">
                    <span>Otomatis buat proyek baru di Tim Dokumen jika Nomor Aju belum ada</span>
                </label>
                <div class="flex items-center justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" onclick="document.getElementById('modal-sync-ceisa').classList.add('hidden')" class="btn-apple-gray !h-9 text-xs">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9 text-xs">Tarik Status CEISA</button>
                </div>
            </form>

            <form x-show="tab === 'import'" action="{{ route('config.import-document') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label for="ceisa_export_file" class="block text-xs font-bold text-black/80 dark:text-white/85 mb-1.5">File Ekspor Portal CEISA 4.0 <span class="text-rose-500">*</span></label>
                    <input type="file" id="ceisa_export_file" name="ceisa_file" required accept=".xlsx,.xls,.json,.txt,.pdf"
                           class="w-full px-3 py-2 rounded-xl border border-dashed border-black/20 dark:border-white/20 bg-black/[0.02] dark:bg-white/[0.03] text-xs text-black dark:text-white">
                    <p class="text-[11px] text-black/55 dark:text-white/55 mt-1">Mendukung Excel CEISA (sheet HEADER, ENTITAS, KONTAINER, BARANG), JSON CEISA 4.0, atau PDF Cetak PIB/PEB.</p>
                </div>
                <div>
                    <label for="import_nomor_aju" class="block text-xs font-bold text-black/80 dark:text-white/85 mb-1.5">Nomor Aju (Opsional jika sudah ada di file)</label>
                    <input type="text" id="import_nomor_aju" name="nomor_aju" maxlength="30"
                           placeholder="Otomatis dibaca dari file, atau isi 26 digit jika perlu"
                           class="w-full px-3.5 py-2 rounded-xl border border-black/15 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-sm font-mono text-black dark:text-white">
                </div>
                <label class="inline-flex items-center space-x-2 text-xs text-black/75 dark:text-white/75 cursor-pointer">
                    <input type="checkbox" name="sync_status_after" value="1" checked class="w-4 h-4 text-[#0284c7] rounded">
                    <span>Otomatis gabungkan dengan status &amp; respon real-time API CEISA (SPJM / SPPB / Gate Out)</span>
                </label>
                <div class="flex items-center justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" onclick="document.getElementById('modal-sync-ceisa').classList.add('hidden')" class="btn-apple-gray !h-9 text-xs">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9 text-xs">Impor &amp; Sinkronkan Dokumen</button>
                </div>
            </form>
        </div>
    </div>
<script>
if (!window.__genieModalEscBound_syncCeisa) {
    window.__genieModalEscBound_syncCeisa = true;
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var m = document.getElementById('modal-sync-ceisa');
        if (m && !m.classList.contains('hidden')) m.classList.add('hidden');
    });
}
</script>
    @endcan
