<!-- Reusable Modal Share Portal Klien & Pengaturan Timer (Untuk Halaman Edit & Index BC 2.0 / BC 3.0) -->
<div id="shared-portal-share-modal" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Portal Pelacakan Klien" onkeydown="if(event.key==='Escape') window.closeSharedPortalModal()">
    <div onclick="window.closeSharedPortalModal()" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
            <div class="flex items-center space-x-2.5 min-w-0">
                <div class="w-9 h-9 rounded-[10px] bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center shrink-0">
                    <i data-lucide="share-2" class="w-4 h-4"></i>
                </div>
                <div class="min-w-0">
                    <h3 class="font-bold text-[15px] text-black dark:text-white">Portal Pelacakan Klien (Per Proyek)</h3>
                    <p id="sps_subtitle" class="text-[11px] text-black/50 dark:text-white/50 font-mono truncate">-</p>
                </div>
            </div>
            <button type="button" onclick="window.closeSharedPortalModal()" class="p-1.5 rounded-lg text-black/40 hover:text-black dark:hover:text-white hover:bg-black/5 dark:hover:bg-white/5 cursor-pointer" aria-label="Tutup">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <div class="p-3.5 rounded-[14px] bg-slate-50 dark:bg-white/[0.04] border border-black/5 dark:border-white/5 text-[12px] space-y-1.5">
            <div class="flex items-center justify-between">
                <span class="text-black/50 dark:text-white/50">Status Akses:</span>
                <span id="sps_status_badge" class="font-bold px-2 py-0.5 rounded-full text-[11px] font-mono bg-black/10 text-black/60">BELUM DIBUAT</span>
            </div>
            <div class="flex items-center justify-between">
                <span class="text-black/50 dark:text-white/50">Masa Berlaku Timer:</span>
                <span id="sps_expires_text" class="font-semibold text-black dark:text-white font-mono">Belum diatur</span>
            </div>
            <div class="text-[11px] text-black/45 dark:text-white/45 pt-1 border-t border-black/5 dark:border-white/5 leading-relaxed">
                Tautan ini aman &amp; hanya memuat data proyek pengapalan ini saja. Jika timer habis, tautan otomatis terkunci demi keamanan data kepabeanan.
            </div>
        </div>

        <div class="space-y-1.5">
            <label for="sps_url_input" class="block text-[11px] font-semibold text-black/70 dark:text-white/70">Tautan Pelacakan Mandiri Klien</label>
            <div class="flex items-center gap-2">
                <input id="sps_url_input" type="text" readonly
                       value=""
                       placeholder="Belum ada link, silakan klik 'Generate Link'"
                       class="flex-1 h-9 px-3 rounded-[9px] bg-black/[0.03] dark:bg-white/[0.06] border border-black/10 dark:border-white/10 text-[12px] font-mono text-black dark:text-white select-all">
                <button type="button" onclick="window.copySharedPortalUrl()" class="btn-apple-filled !h-9 !px-3 text-[12px] cursor-pointer">
                    <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                    <span id="sps_copy_text">Salin</span>
                </button>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-2.5 pt-1">
            <a id="sps_wa_link" href="#" target="_blank"
               class="flex items-center justify-center gap-2 h-9 rounded-[10px] bg-[#34C759] hover:bg-[#2EB84F] text-white text-[12px] font-semibold transition-colors" rel="noopener noreferrer">
                <i data-lucide="message-circle" class="w-4 h-4"></i>
                <span>Kirim WhatsApp</span>
            </a>
            <a id="sps_preview_link" href="#" target="_blank"
               class="flex items-center justify-center gap-2 h-9 rounded-[10px] bg-black/[0.05] dark:bg-white/[0.08] hover:bg-black/[0.1] text-black dark:text-white text-[12px] font-semibold transition-colors" rel="noopener noreferrer">
                <i data-lucide="external-link" class="w-4 h-4"></i>
                <span>Buka Pratinjau</span>
            </a>
        </div>

        <div class="border-t border-black/5 dark:border-white/5 pt-3.5 space-y-2">
            <div class="text-[12px] font-bold text-black dark:text-white flex items-center gap-1.5">
                <i data-lucide="clock" class="w-3.5 h-3.5 text-[#0284c7]"></i>
                <span>Atur Timer Kedaluwarsa &amp; Terbitkan Link Baru</span>
            </div>
            <p class="text-[11px] text-black/50 dark:text-white/50">Pilih durasi masa aktif baru. Tautan lama otomatis kedaluwarsa digantikan tautan ini:</p>

            <form id="sps_generate_form" onsubmit="window.submitSharedPortalGenerate(event)">
                <label for="sps_duration_select" class="sr-only">Durasi Masa Berlaku Tautan</label>
                <div class="flex items-center gap-2">
                    <select id="sps_duration_select" name="duration_days" class="flex-1 h-9 px-3 rounded-[9px] bg-black/[0.03] dark:bg-white/[0.06] border border-black/10 dark:border-white/10 text-[12px] text-black dark:text-white">
                        <option value="1">24 Jam (1 Hari)</option>
                        <option value="3">3 Hari</option>
                        <option value="7" selected>7 Hari (Standar)</option>
                        <option value="14">14 Hari (2 Minggu)</option>
                        <option value="30">30 Hari (1 Bulan)</option>
                    </select>
                    <button type="submit" id="sps_generate_btn" class="btn-apple-gray !h-9 !px-3 text-[12px] font-semibold hover:!bg-[#0284c7] hover:!text-white shrink-0 cursor-pointer">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                        <span id="sps_generate_btn_text">Generate Link</span>
                    </button>
                </div>
            </form>
            <div id="sps_feedback" class="hidden text-[11px] font-semibold rounded-lg px-3 py-1.5"></div>
        </div>
    </div>
</div>

<script>
(function () {
    if (window.__sharedPortalModalInitialized) return;
    window.__sharedPortalModalInitialized = true;

    let activeState = null;
    let activeTriggerBtn = null;

    function buildWaHref(state) {
        let phone = String(state.clientPhone || '').replace(/[^0-9]/g, '');
        if (phone.startsWith('0')) phone = '62' + phone.substring(1);
        const msg = "Yth. Bapak/Ibu " + (state.clientName || 'Klien') + ",\n\n"
            + "Berikut tautan pelacakan kargo pengapalan proyek " + (state.projectNo || '-')
            + " (B/L: " + (state.nomorBl || '-') + ").\n"
            + "Anda dapat memantau status kepabeanan & unduh berkas resmi di sini:\n"
            + (state.portalUrl || '') + "\n\n"
            + "Tautan aktif hingga " + (state.expiresAt || '-') + ".\n"
            + "Terima kasih.\n\nPT Agung Trans Solusindo";
        return "https://wa.me/" + phone + "?text=" + encodeURIComponent(msg);
    }

    function renderSharedPortalModalState(state) {
        document.getElementById('sps_subtitle').textContent = (state.projectNo || '-') + ' / ' + (state.clientName || '-');

        const badge = document.getElementById('sps_status_badge');
        if (state.isActive) {
            badge.textContent = 'AKTIF';
            badge.className = 'font-bold px-2 py-0.5 rounded-full text-[11px] font-mono bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158]';
        } else if (state.portalStatus === 'EXPIRED') {
            badge.textContent = 'KEDALUWARSA';
            badge.className = 'font-bold px-2 py-0.5 rounded-full text-[11px] font-mono bg-[#FF3B30]/15 text-[#C41E17] dark:text-[#FF453A]';
        } else {
            badge.textContent = 'BELUM DIBUAT';
            badge.className = 'font-bold px-2 py-0.5 rounded-full text-[11px] font-mono bg-black/10 dark:bg-white/10 text-black/60 dark:text-white/60';
        }

        document.getElementById('sps_expires_text').textContent = state.expiresAt || 'Belum diatur';
        document.getElementById('sps_url_input').value = state.portalUrl || '';
        document.getElementById('sps_duration_select').value = String(state.durationDays || 7);

        const waEl = document.getElementById('sps_wa_link');
        const prevEl = document.getElementById('sps_preview_link');
        if (state.portalUrl) {
            waEl.href = buildWaHref(state);
            waEl.classList.remove('opacity-50', 'pointer-events-none');
            prevEl.href = state.portalUrl;
            prevEl.classList.remove('opacity-40', 'pointer-events-none');
        } else {
            waEl.href = '#';
            waEl.classList.add('opacity-50', 'pointer-events-none');
            prevEl.href = '#';
            prevEl.classList.add('opacity-40', 'pointer-events-none');
        }
    }

    window.openSharedPortalModalFromBtn = function (btnEl) {
        if (!btnEl) return;
        activeTriggerBtn = btnEl;
        try {
            const payload = JSON.parse(btnEl.getAttribute('data-portal-payload') || '{}');
            window.openSharedPortalModal(payload, btnEl);
        } catch (e) {
            console.error('Invalid portal payload:', e);
        }
    };

    window.openSharedPortalModal = function (payload, triggerBtn) {
        activeState = Object.assign({}, payload || {});
        if (triggerBtn) activeTriggerBtn = triggerBtn;

        const fb = document.getElementById('sps_feedback');
        if (fb) { fb.classList.add('hidden'); fb.textContent = ''; }
        document.getElementById('sps_copy_text').textContent = 'Salin';

        renderSharedPortalModalState(activeState);
        document.getElementById('shared-portal-share-modal')?.classList.remove('hidden');
        if (window.lucide) window.lucide.createIcons();
    };

    window.closeSharedPortalModal = function () {
        document.getElementById('shared-portal-share-modal')?.classList.add('hidden');
    };

    window.copySharedPortalUrl = function () {
        const input = document.getElementById('sps_url_input');
        if (!input || !input.value) return;
        navigator.clipboard.writeText(input.value).then(function () {
            const btnText = document.getElementById('sps_copy_text');
            if (btnText) {
                btnText.textContent = 'Tersalin!';
                setTimeout(function () { btnText.textContent = 'Salin'; }, 2000);
            }
        });
    };

    window.submitSharedPortalGenerate = async function (event) {
        event.preventDefault();
        if (!activeState || !activeState.generateUrl) return;

        const btn = document.getElementById('sps_generate_btn');
        const btnText = document.getElementById('sps_generate_btn_text');
        const fb = document.getElementById('sps_feedback');
        const durationDays = parseInt(document.getElementById('sps_duration_select').value || '7', 10);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        btn.disabled = true;
        btnText.textContent = 'Memproses...';

        try {
            const res = await fetch(activeState.generateUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ duration_days: durationDays }),
            });
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal menerbitkan link portal klien.');
            }

            activeState.portalToken = data.token;
            activeState.portalUrl = data.portal_url;
            activeState.expiresAt = (data.expires_at || '') + ' WIB';
            activeState.durationDays = data.duration_days || durationDays;
            activeState.isActive = true;
            activeState.portalStatus = 'ACTIVE';

            renderSharedPortalModalState(activeState);

            if (activeTriggerBtn) {
                activeTriggerBtn.setAttribute('data-portal-payload', JSON.stringify(activeState));
                activeTriggerBtn.classList.remove('border-slate-200', 'dark:border-white/15', 'bg-white', 'dark:bg-[#2C2C2E]', 'text-slate-600', 'dark:text-slate-300');
                activeTriggerBtn.classList.add('border-[#0284c7]/40', 'bg-[#0284c7]/10', 'text-[#0284c7]');
                if (!activeTriggerBtn.querySelector('[data-portal-active-dot]')) {
                    const dot = document.createElement('span');
                    dot.setAttribute('data-portal-active-dot', '1');
                    dot.className = 'absolute top-1 right-1 w-2 h-2 rounded-full bg-[#34C759]';
                    activeTriggerBtn.appendChild(dot);
                }
            }

            fb.textContent = data.message || 'Tautan portal klien berhasil diterbitkan.';
            fb.className = 'text-[11px] font-semibold rounded-lg px-3 py-1.5 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800';
        } catch (err) {
            fb.textContent = err.message || 'Terjadi kesalahan saat membuat tautan.';
            fb.className = 'text-[11px] font-semibold rounded-lg px-3 py-1.5 bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800';
        } finally {
            btn.disabled = false;
            btnText.textContent = 'Generate Link';
            if (window.lucide) window.lucide.createIcons();
        }
    };
})();
</script>
