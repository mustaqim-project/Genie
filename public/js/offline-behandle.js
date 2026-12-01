(function () {
    const DB_NAME = 'genie-behandle-offline';
    const DB_VERSION = 1;
    const STORE_NAME = 'photoQueue';

    function openOfflineDb() {
        return new Promise((resolve, reject) => {
            if (!window.indexedDB) {
                reject(new Error('IndexedDB tidak didukung browser ini.'));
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

    async function getQueuedItems() {
        const db = await openOfflineDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, 'readonly');
            const store = tx.objectStore(STORE_NAME);
            const req = store.getAll();
            req.onsuccess = () => resolve(req.result || []);
            req.onerror = () => reject(req.error);
        });
    }

    async function enqueueBehandleUpload(record) {
        const db = await openOfflineDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, 'readwrite');
            const store = tx.objectStore(STORE_NAME);
            const req = store.add(record);
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        });
    }

    async function removeQueuedItem(id) {
        const db = await openOfflineDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, 'readwrite');
            const store = tx.objectStore(STORE_NAME);
            const req = store.delete(id);
            req.onsuccess = () => resolve();
            req.onerror = () => reject(req.error);
        });
    }

    async function refreshOfflineQueueBadge() {
        try {
            const items = await getQueuedItems();
            const badge = document.getElementById('offline-behandle-queue-badge');
            const countEl = document.getElementById('offline-behandle-queue-count');
            const retryBtn = document.getElementById('btn-retry-offline-behandle');
            const modalNotice = document.getElementById('offline-behandle-modal-notice');

            if (countEl) {
                countEl.textContent = String(items.length);
            }
            if (badge) {
                badge.classList.toggle('hidden', items.length === 0 && navigator.onLine);
            }
            if (retryBtn) {
                retryBtn.classList.toggle('hidden', items.length === 0);
            }
            if (modalNotice) {
                modalNotice.classList.toggle('hidden', navigator.onLine && items.length === 0);
            }
        } catch (err) {
            console.warn('Gagal memeriksa antrean offline behandle:', err);
        }
    }

    async function serializeFiles(fileList) {
        const serialized = [];
        for (const file of Array.from(fileList || [])) {
            const buffer = await file.arrayBuffer();
            serialized.push({
                name: file.name,
                type: file.type || 'image/jpeg',
                buffer: buffer,
            });
        }
        return serialized;
    }

    const TRANSIENT_4XX_STATUSES = [408, 419, 429];
    let activeFlushPromise = null;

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

    function showOfflineBehandleErrors(errors) {
        if (!Array.isArray(errors) || errors.length === 0) {
            return;
        }
        const summary = errors
            .map((e) => {
                const label = e && e.stage ? `[${e.stage}] ` : '';
                const msg = e && e.message ? e.message : String(e || 'Upload gagal.');
                return `${label}${msg}`;
            })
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
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
        if (typeof window.dispatchEvent === 'function' && typeof window.CustomEvent === 'function') {
            window.dispatchEvent(new window.CustomEvent('behandle:sync-error', { detail: { errors, message: summary } }));
        }
    }

    function clearOfflineBehandleError() {
        const notice = document.getElementById('offline-behandle-error-notice');
        const msgEl = document.getElementById('offline-behandle-error-message');
        if (msgEl) {
            msgEl.textContent = '';
        }
        if (notice) {
            notice.classList.add('hidden');
        }
    }

    async function flushOfflineBehandleQueue() {
        if (activeFlushPromise) {
            return activeFlushPromise;
        }

        activeFlushPromise = (async () => {
            if (!navigator.onLine) {
                return { synced: 0, failed: 0, dropped: 0, errors: [], remaining: (await getQueuedItems()).length };
            }

            const items = await getQueuedItems();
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
                    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                    const token = (csrfMeta && csrfMeta.getAttribute('content')) || item.csrfToken || '';
                    const response = await fetch(item.actionUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                        },
                        body: formData,
                        credentials: 'same-origin',
                    });

                    if (response.ok) {
                        await removeQueuedItem(item.id);
                        synced++;
                    } else if (isPermanentClientError(response.status)) {
                        const errorMessage = await parseServerErrorMessage(response);
                        await removeQueuedItem(item.id);
                        failed++;
                        errors.push({
                            id: item.id,
                            status: response.status,
                            stage: item.stage || 'BEFORE_UNLOAD',
                            container_no: item.container_no || '',
                            message: errorMessage,
                        });
                        console.warn('Upload offline behandle ditolak permanen:', response.status, errorMessage);
                    } else {
                        console.warn('Retry upload offline behandle tertunda (HTTP ' + response.status + ')');
                    }
                } catch (err) {
                    console.warn('Retry upload offline behandle tertunda:', err);
                }
            }

            if (errors.length > 0) {
                showOfflineBehandleErrors(errors);
            }

            await refreshOfflineQueueBadge();
            return {
                synced,
                failed,
                dropped: failed,
                errors,
                remaining: (await getQueuedItems()).length,
            };
        })();

        try {
            return await activeFlushPromise;
        } finally {
            activeFlushPromise = null;
        }
    }

    function registerServiceWorker() {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js').then((reg) => {
                navigator.serviceWorker.addEventListener('message', (event) => {
                    if (event.data && event.data.type === 'BEHANDLE_SYNC_COMPLETE') {
                        if (Array.isArray(event.data.errors) && event.data.errors.length > 0) {
                            showOfflineBehandleErrors(event.data.errors);
                        }
                        refreshOfflineQueueBadge();
                    }
                });
                return reg;
            }).catch((err) => {
                console.warn('Registrasi Service Worker gagal:', err);
            });
        }
    }

    function bindOfflineBehandleForm() {
        const form = document.getElementById('form-inspection-photo');
        if (!form) {
            return;
        }

        form.addEventListener('submit', async (event) => {
            const fileInput = form.querySelector('input[type="file"][name="photos[]"]');
            const hasFiles = fileInput && fileInput.files && fileInput.files.length > 0;
            if (!hasFiles) {
                return;
            }

            if (navigator.onLine) {
                return;
            }

            event.preventDefault();
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = (csrfMeta && csrfMeta.getAttribute('content'))
                || (form.querySelector('input[name="_token"]') ? form.querySelector('input[name="_token"]').value : '');

            const serializedFiles = await serializeFiles(fileInput.files);
            await enqueueBehandleUpload({
                actionUrl: form.action,
                csrfToken: csrfToken,
                stage: (form.querySelector('[name="stage"]') || {}).value || 'BEFORE_UNLOAD',
                container_no: (form.querySelector('[name="container_no"]') || {}).value || '',
                old_seal_number: (form.querySelector('[name="old_seal_number"]') || {}).value || '',
                seal_number: (form.querySelector('[name="seal_number"]') || {}).value || '',
                caption: (form.querySelector('[name="caption"]') || {}).value || '',
                files: serializedFiles,
                queuedAt: new Date().toISOString(),
            });

            if ('serviceWorker' in navigator && 'SyncManager' in window) {
                try {
                    const reg = await navigator.serviceWorker.ready;
                    await reg.sync.register('sync-behandle-photos');
                } catch (_) {
                    // Fallback to online event listener
                }
            }

            await refreshOfflineQueueBadge();
            const modal = document.getElementById('modal-inspection-photo');
            if (modal) modal.classList.add('hidden');
            form.reset();
        });
    }

    window.flushOfflineBehandleQueue = flushOfflineBehandleQueue;
    window.refreshOfflineBehandleBadge = refreshOfflineQueueBadge;
    window.clearOfflineBehandleError = clearOfflineBehandleError;

    document.addEventListener('DOMContentLoaded', () => {
        registerServiceWorker();
        bindOfflineBehandleForm();
        refreshOfflineQueueBadge();
    });

    window.addEventListener('online', () => {
        flushOfflineBehandleQueue();
    });
    window.addEventListener('offline', () => {
        refreshOfflineQueueBadge();
    });
})();
