const CACHE_NAME = 'genie-behandle-v1';
const OFFLINE_SHELL_URLS = ['/core/traffic'];
const DB_NAME = 'genie-behandle-offline';
const DB_VERSION = 1;
const STORE_NAME = 'photoQueue';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            return Promise.all(
                OFFLINE_SHELL_URLS.map((url) => cache.add(url).catch(() => null))
            );
        }).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))
            )
        ).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') {
        return;
    }

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (url.pathname.startsWith('/core/traffic')) {
        event.respondWith(
            fetch(req)
                .then((response) => {
                    if (response && response.ok) {
                        const copy = response.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(req, copy)).catch(() => {});
                    }
                    return response;
                })
                .catch(() => caches.match(req).then((cached) => cached || caches.match('/core/traffic')))
        );
    }
});

self.addEventListener('sync', (event) => {
    if (event.tag === 'sync-behandle-photos') {
        event.waitUntil(flushQueuedBehandlePhotos());
    }
});

function openOfflineDb() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        request.onupgradeneeded = (e) => {
            const db = e.target.result;
            if (!db.objectStoreNames.contains(STORE_NAME)) {
                db.createObjectStore(STORE_NAME, { keyPath: 'id', autoIncrement: true });
            }
        };
        request.onsuccess = (e) => resolve(e.target.result);
        request.onerror = (e) => reject(e.target.error);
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
        const store = tx.objectStore(STORE_NAME);
        const del = store.delete(id);
        del.onsuccess = () => resolve();
        del.onerror = () => reject(del.error);
    });
}

async function flushQueuedBehandlePhotos() {
    const db = await openOfflineDb();
    const records = await new Promise((resolve, reject) => {
        const tx = db.transaction(STORE_NAME, 'readonly');
        const store = tx.objectStore(STORE_NAME);
        const req = store.getAll();
        req.onsuccess = () => resolve(req.result || []);
        req.onerror = () => reject(req.error);
    });

    let synced = 0;
    let failed = 0;
    const errors = [];

    for (const item of records) {
        const formData = new FormData();
        formData.append('stage', item.stage || 'BEFORE_UNLOAD');
        if (item.container_no) formData.append('container_no', item.container_no);
        if (item.old_seal_number) formData.append('old_seal_number', item.old_seal_number);
        if (item.seal_number) formData.append('seal_number', item.seal_number);
        if (item.caption) formData.append('caption', item.caption);

        (item.files || []).forEach((f) => {
            const blob = f.blob instanceof Blob ? f.blob : new Blob([f.buffer], { type: f.type || 'image/jpeg' });
            formData.append('photos[]', blob, f.name || 'behandle_photo.jpg');
        });

        try {
            const res = await fetch(item.actionUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': item.csrfToken || '',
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
            // Keep transient network failures in IndexedDB for next sync retry
        }
    }

    const clients = await self.clients.matchAll({ includeUncontrolled: true });
    clients.forEach((client) => client.postMessage({
        type: 'BEHANDLE_SYNC_COMPLETE',
        synced,
        failed,
        dropped: failed,
        errors,
    }));
}
