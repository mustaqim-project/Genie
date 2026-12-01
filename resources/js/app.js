// GENIE ERP Core Client Bootstrap & Offline Behandle Queue (FR-TRF-02)
(function () {
    const DB_NAME = 'genie-behandle-offline';
    const DB_VERSION = 1;
    const STORE_NAME = 'photoQueue';

    function openOfflineDb() {
        return new Promise((resolve, reject) => {
            if (typeof window === 'undefined' || !window.indexedDB) {
                reject(new Error('IndexedDB is not available'));
                return;
            }
            const req = window.indexedDB.open(DB_NAME, DB_VERSION);
            req.onupgradeneeded = (event) => {
                const db = event.target.result;
                if (!db.objectStoreNames.contains(STORE_NAME)) {
                    db.createObjectStore(STORE_NAME, { keyPath: 'id', autoIncrement: true });
                }
            };
            req.onsuccess = (event) => resolve(event.target.result);
            req.onerror = (event) => reject(event.target.error);
        });
    }

    const TRANSIENT_4XX_STATUSES = [408, 419, 429];

    function isPermanentClientError(status) {
        return status >= 400 && status < 500 && !TRANSIENT_4XX_STATUSES.includes(status);
    }

    async function parseServerErrorMessage(response) {
        const fallback = `Upload gagal (HTTP ${response.status}).`;
        try {
            let data = null;
            if (typeof response.text === 'function') {
                const rawText = await response.text();
                if (rawText) {
                    try {
                        data = JSON.parse(rawText);
                    } catch (_) {
                        const trimmed = rawText.trim();
                        if (trimmed !== '' && trimmed.length <= 300) {
                            return trimmed;
                        }
                    }
                }
            } else if (typeof response.json === 'function') {
                data = await response.json();
            }

            if (data && typeof data === 'object') {
                if (data.errors && typeof data.errors === 'object') {
                    const flatErrors = Object.values(data.errors)
                        .flat()
                        .filter((v) => typeof v === 'string' && v.trim() !== '');
                    if (flatErrors.length > 0) {
                        return flatErrors.join('; ');
                    }
                }
                if (typeof data.message === 'string' && data.message.trim() !== '') {
                    return data.message.trim();
                }
            }
        } catch (_) {
            // Ignore body parsing failure and use fallback message
        }
        return fallback;
    }

    function removeQueuedRecord(db, id) {
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, 'readwrite');
            const del = tx.objectStore(STORE_NAME).delete(id);
            del.onsuccess = () => resolve();
            del.onerror = () => reject(del.error);
        });
    }

    function surfacePermanentErrors(errors) {
        if (!Array.isArray(errors) || errors.length === 0 || typeof document === 'undefined') {
            return;
        }
        const summary = errors
            .map((e) => `${e && e.stage ? `[${e.stage}] ` : ''}${e && e.message ? e.message : 'Upload gagal.'}`)
            .join(' | ');
        const notice = document.getElementById('offline-behandle-error-notice');
        const msgEl = document.getElementById('offline-behandle-error-message');
        if (msgEl) {
            msgEl.textContent = summary;
        } else if (notice) {
            notice.textContent = summary;
        }
        if (notice) {
            notice.classList.remove('hidden');
        }
        if (typeof window !== 'undefined' && typeof window.dispatchEvent === 'function' && typeof window.CustomEvent === 'function') {
            window.dispatchEvent(new window.CustomEvent('behandle:sync-error', { detail: { errors, message: summary } }));
        }
    }

    async function flushOfflineBehandleQueue() {
        if (typeof navigator === 'undefined' || !navigator.onLine) {
            return { synced: 0, failed: 0, dropped: 0, errors: [], remaining: 0 };
        }
        const db = await openOfflineDb();
        const items = await new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, 'readonly');
            const req = tx.objectStore(STORE_NAME).getAll();
            req.onsuccess = () => resolve(req.result || []);
            req.onerror = () => reject(req.error);
        });

        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
        let synced = 0;
        let failed = 0;
        const errors = [];

        for (const item of items) {
            const formData = new FormData();
            formData.append('stage', item.stage || 'BEFORE_UNLOAD');
            if (item.container_no) formData.append('container_no', item.container_no);
            if (item.old_seal_number) formData.append('old_seal_number', item.old_seal_number);
            if (item.seal_number) formData.append('seal_number', item.seal_number);
            if (item.caption) formData.append('caption', item.caption);

            (item.files || []).forEach((f) => {
                const blob = new Blob([f.buffer], { type: f.type || 'image/jpeg' });
                formData.append('photos[]', blob, f.name || 'behandle_photo.jpg');
            });

            try {
                const res = await fetch(item.actionUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken || item.csrfToken || '',
                    },
                    body: formData,
                    credentials: 'same-origin',
                });

                if (res.ok) {
                    await removeQueuedRecord(db, item.id);
                    synced++;
                } else if (isPermanentClientError(res.status)) {
                    const errorMessage = await parseServerErrorMessage(res);
                    await removeQueuedRecord(db, item.id);
                    failed++;
                    errors.push({
                        id: item.id,
                        status: res.status,
                        stage: item.stage || 'BEFORE_UNLOAD',
                        container_no: item.container_no || '',
                        message: errorMessage,
                    });
                }
            } catch (_) {
                // Keep transient network failures in IndexedDB for next retry
            }
        }

        if (errors.length > 0) {
            surfacePermanentErrors(errors);
        }

        const remainingItems = await new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, 'readonly');
            const req = tx.objectStore(STORE_NAME).getAll();
            req.onsuccess = () => resolve(req.result || []);
            req.onerror = () => reject(req.error);
        });

        return { synced, failed, dropped: failed, errors, remaining: remainingItems.length };
    }

    if (typeof window !== 'undefined' && typeof navigator !== 'undefined') {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js').catch(() => {});
        }
        window.addEventListener('online', () => {
            flushOfflineBehandleQueue().catch(() => {});
        });
    }
})();
