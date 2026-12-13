<!-- Modal Share Portal Klien & Pengaturan Timer (Per Proyek) -->
<div id="modal-portal-share" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Portal Pelacakan Klien">
    <div onclick="closePortalModal()" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div class="flex items-center space-x-2.5">
                <div class="w-9 h-9 rounded-xl bg-[#0284c7]/10 text-[#0284c7] dark:text-[#0A84FF] flex items-center justify-center">
                    <i data-lucide="share-2" class="w-4 h-4"></i>
                </div>
                <div>
                    <h3 class="font-bold text-[15px] text-black dark:text-white">Portal Pelacakan Klien (Per Proyek)</h3>
                    <p id="portal-project-label" class="text-[11px] text-black/55 dark:text-white/55 font-mono">SHP-...</p>
                </div>
            </div>
            <button type="button" onclick="closePortalModal()" aria-label="Tutup modal portal" class="min-w-[44px] min-h-[44px] sm:min-w-[32px] sm:min-h-[32px] inline-flex items-center justify-center rounded-xl text-black/45 hover:text-black dark:text-white/45 dark:hover:text-white hover:bg-black/5 dark:hover:bg-white/5 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <div class="p-3.5 rounded-xl bg-black/[0.02] dark:bg-white/[0.04] border border-black/[0.06] dark:border-white/[0.08] text-[12px] space-y-1.5">
            <div class="flex items-center justify-between">
                <span class="text-black/55 dark:text-white/55">Status Akses:</span>
                <span id="portal-status-badge" class="font-bold px-2 py-0.5 rounded-full text-[11px] font-mono"></span>
            </div>
            <div class="flex items-center justify-between">
                <span class="text-black/55 dark:text-white/55">Masa Berlaku Timer:</span>
                <span id="portal-expired-label" class="font-semibold text-black dark:text-white font-mono tabular-nums">-</span>
            </div>
            <div class="text-[11px] text-black/50 dark:text-white/50 pt-1.5 border-t border-black/[0.06] dark:border-white/[0.08] leading-relaxed">
                Tautan ini hanya memuat data proyek pengapalan ini dan otomatis terkunci saat timer berakhir.
            </div>
        </div>

        <div class="space-y-1.5">
            <label for="portal-url-input" class="block text-[11px] font-semibold text-black/75 dark:text-white/75">Tautan Pelacakan Mandiri Klien</label>
            <div class="flex items-center gap-2">
                <input id="portal-url-input" type="text" readonly 
                       placeholder="Belum ada link, silakan klik 'Generate Link Baru'"
                       class="flex-1 h-9 px-3 rounded-xl bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-[12px] font-mono text-black dark:text-white select-all">
                <button type="button" onclick="copyPortalUrl()" class="btn-apple-filled !h-9 !px-3 text-[12px]">
                    <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                    <span id="copy-btn-text">Salin</span>
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
            <a id="portal-wa-link" href="#" target="_blank" class="flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[36px] h-9 rounded-xl bg-[#248A3D] hover:bg-[#1e7533] text-white text-[12px] font-semibold transition-colors" rel="noopener noreferrer">
                <i data-lucide="message-circle" class="w-4 h-4"></i>
                <span>Kirim WhatsApp</span>
            </a>
            <a id="portal-preview-link" href="#" target="_blank" class="btn-apple-gray !h-9 w-full justify-center text-[12px]" rel="noopener noreferrer">
                <i data-lucide="external-link" class="w-4 h-4"></i>
                <span>Buka Pratinjau</span>
            </a>
        </div>

        <div class="border-t border-black/[0.06] dark:border-white/[0.08] pt-3.5 space-y-2">
            <div class="text-[12px] font-bold text-black dark:text-white flex items-center gap-1.5">
                <i data-lucide="clock" class="w-3.5 h-3.5 text-[#0284c7] dark:text-[#0A84FF]"></i>
                <span>Atur Timer Kedaluwarsa &amp; Terbitkan Link Baru</span>
            </div>
            <p class="text-[11px] text-black/55 dark:text-white/55">Pilih durasi masa aktif baru. Tautan lama otomatis kedaluwarsa:</p>
            
            <form id="form-generate-portal" method="POST" action="">
                @csrf
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                    <label for="portal-duration-select" class="sr-only">Durasi aktif portal</label>
                    <select name="duration_days" id="portal-duration-select" class="flex-1 min-h-[44px] sm:min-h-[36px] h-9 px-3 rounded-xl bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-[12px] text-black dark:text-white">
                        <option value="1">24 Jam (1 Hari)</option>
                        <option value="3">3 Hari</option>
                        <option value="7" selected>7 Hari (Standar)</option>
                        <option value="14">14 Hari (2 Minggu)</option>
                        <option value="30">30 Hari (1 Bulan)</option>
                    </select>
                    <button type="submit" class="btn-apple-gray !h-9 !px-3.5 text-[12px] font-semibold hover:!bg-[#0284c7] hover:!text-white shrink-0">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                        <span>Generate Link</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
if (!window.__genieModalEscBound_portalShare) {
    window.__genieModalEscBound_portalShare = true;
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var m = document.getElementById('modal-portal-share');
        if (m && !m.classList.contains('hidden')) {
            if (typeof closePortalModal === 'function') { closePortalModal(); } else { m.classList.add('hidden'); }
        }
    });
}
</script>
