<div id="lazy-index-modals-container"></div>

<script>
    window.__loadedIndexModals = window.__loadedIndexModals || {};

    async function openLazyIndexModal(modalKey, elementId, afterShowCallback) {
        const existing = document.getElementById(elementId);
        if (existing) {
            existing.classList.remove('hidden');
            if (typeof afterShowCallback === 'function') afterShowCallback();
            if (window.lucide) window.lucide.createIcons();
            return;
        }

        try {
            const url = `{{ url('/core/document/modals') }}/${encodeURIComponent(modalKey)}`;
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!res.ok) throw new Error('Gagal memuat modal.');
            const html = await res.text();
            const container = document.getElementById('lazy-index-modals-container');
            const wrapper = document.createElement('div');
            wrapper.innerHTML = html;

            const scripts = Array.from(wrapper.querySelectorAll('script'));
            scripts.forEach(s => s.parentNode && s.parentNode.removeChild(s));
            while (wrapper.firstChild) {
                container.appendChild(wrapper.firstChild);
            }
            scripts.forEach(oldScript => {
                const newScript = document.createElement('script');
                if (oldScript.src) {
                    newScript.src = oldScript.src;
                } else {
                    newScript.textContent = oldScript.textContent;
                }
                document.body.appendChild(newScript);
            });

            window.__loadedIndexModals[modalKey] = true;
            const modalEl = document.getElementById(elementId);
            if (modalEl) modalEl.classList.remove('hidden');
            if (typeof afterShowCallback === 'function') afterShowCallback();
            if (window.lucide) window.lucide.createIcons();
        } catch (err) {
            console.error(err);
        }
    }

    function populatePortalModal(shipmentId, projectNo, clientName, portalUrl, portalStatus, expiresAt, durationDays, clientPhone, blNumber) {
        document.getElementById('portal-project-label').innerText = projectNo + ' • ' + clientName;
        document.getElementById('portal-url-input').value = portalUrl || '';
        document.getElementById('form-generate-portal').action = '/core/document/' + shipmentId + '/generate-portal';
        document.getElementById('portal-duration-select').value = durationDays || '7';

        var statusBadge = document.getElementById('portal-status-badge');
        var expiredLabel = document.getElementById('portal-expired-label');

        if (portalStatus === 'ACTIVE' && portalUrl) {
            statusBadge.className = 'font-bold px-2 py-0.5 rounded-full text-[11px] font-mono bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158]';
            statusBadge.innerText = 'AKTIF';
            expiredLabel.innerText = expiresAt ? expiresAt + ' WIB' : 'Aktif';
        } else if (portalStatus === 'EXPIRED') {
            statusBadge.className = 'font-bold px-2 py-0.5 rounded-full text-[11px] font-mono bg-[#FF3B30]/15 text-[#C41E17] dark:text-[#FF453A]';
            statusBadge.innerText = 'KEDALUWARSA';
            expiredLabel.innerText = expiresAt ? 'Berakhir pada ' + expiresAt + ' WIB' : 'Kedaluwarsa';
        } else {
            statusBadge.className = 'font-bold px-2 py-0.5 rounded-full text-[11px] font-mono bg-black/10 dark:bg-white/10 text-black/60 dark:text-white/70';
            statusBadge.innerText = 'BELUM DIBUAT';
            expiredLabel.innerText = 'Klik Generate Link di bawah untuk membuat tautan.';
        }

        var waPhone = clientPhone ? clientPhone.replace(/[^0-9]/g, '') : '';
        if (waPhone.startsWith('0')) waPhone = '62' + waPhone.substring(1);
        var companyName = '{{ addslashes(\App\Models\SystemSetting::get('company_profile')['name'] ?? 'PT AGUNG TRANS SOLUSINDO') }}';
        var waMessage = encodeURIComponent('Yth. Bapak/Ibu ' + clientName + ',\n\nBerikut tautan pelacakan pengapalan kargo proyek ' + projectNo + ' (B/L: ' + blNumber + ').\nAnda dapat memantau status kepabeanan & unduh berkas resmi di sini:\n' + portalUrl + '\n\nTautan ini aktif hingga ' + expiresAt + ' WIB.\nTerima kasih.\n\n' + companyName);

        var waUrl = waPhone ? 'https://wa.me/' + waPhone + '?text=' + waMessage : 'https://wa.me/?text=' + waMessage;
        document.getElementById('portal-wa-link').href = waUrl;
        document.getElementById('portal-preview-link').href = portalUrl || '#';
    }

    function openPortalModal(shipmentId, projectNo, clientName, portalUrl, portalStatus, expiresAt, durationDays, clientPhone, blNumber) {
        openLazyIndexModal('portal-share', 'modal-portal-share', function () {
            populatePortalModal(shipmentId, projectNo, clientName, portalUrl, portalStatus, expiresAt, durationDays, clientPhone, blNumber);
        });
    }

    function closePortalModal() {
        var el = document.getElementById('modal-portal-share');
        if (el) el.classList.add('hidden');
    }

    function copyPortalUrl() {
        var input = document.getElementById('portal-url-input');
        if (!input || !input.value) return;
        navigator.clipboard.writeText(input.value).then(function() {
            var btnText = document.getElementById('copy-btn-text');
            btnText.innerText = 'Tersalin!';
            setTimeout(function() { btnText.innerText = 'Salin'; }, 2000);
        });
    }
</script>
