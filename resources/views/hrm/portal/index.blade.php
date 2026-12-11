@extends('layouts.app')

@section('title', 'Portal Mandiri Karyawan (ESS) - GENIE ERP')

@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
    <style>
        .leaflet-container {
            font-family: inherit;
            z-index: 10;
            border-radius: 18px;
        }
        .portal-glass {
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
        }
        .custom-user-dot {
            position: relative;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .custom-user-dot-pulse {
            position: absolute;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: #10b981;
            opacity: 0.4;
            animation: ping 1.5s cubic-bezier(0, 0, 0.2, 1) infinite;
        }
        .custom-user-dot-core {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            background: #10b981;
            border: 3px solid white;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.35);
        }
        .camera-mirror {
            transform: scaleX(-1);
            -webkit-transform: scaleX(-1);
        }
        .camera-viewport {
            aspect-ratio: 4 / 3;
        }
        @keyframes faceScanPulse {
            0%, 100% { opacity: 0.65; transform: scale(1); }
            50% { opacity: 1; transform: scale(1.015); }
        }
        .face-guide-pulse {
            animation: faceScanPulse 2.2s ease-in-out infinite;
        }
    </style>
@endpush

@section('content')
<script>
window.staffPortalManager = function staffPortalManager(config) {
    return {
        activeTab: config.activeTab || 'attendance',
        clockInRoute: config.clockInRoute,
        clockOutRoute: config.clockOutRoute,
        faceRegisterRoute: config.faceRegisterRoute,
        faceVerifyRoute: config.faceVerifyRoute,
        csrfToken: config.csrfToken,
        hasFaceRegistered: Boolean(config.hasFaceRegistered),
        hasValidConsent: Boolean(config.hasValidConsent),
        needsBiometricUpgrade: Boolean(config.needsBiometricUpgrade),
        currentTime: '',
        currentDate: '',
        userLat: config.userLat,
        userLng: config.userLng,
        selectedLocationId: config.selectedLocationId,
        targetLat: config.targetLat,
        targetLng: config.targetLng,
        allowedRadius: config.allowedRadius,
        locationName: config.locationName,
        distanceM: 0,
        isInsideGeofence: true,
        gpsTracking: false,
        gpsStatus: 'Mencari sinyal GPS akurat...',
        map: null,
        userMarker: null,
        circleMarker: null,

        // Live Camera, Mirroring & AI Face Liveness/Verification
        cameraActive: false,
        cameraMode: null, // 'attendance' | 'register' | null
        cameraStream: null,
        detectionTimer: null,
        isDetecting: false,
        aiModelState: 'loading', // 'loading' | 'ready' | 'fallback'
        aiModelPromise: null,
        faceDetected: false,
        faceAligned: false,
        faceConfidence: 0,
        livenessFrames: 0,
        lastFrameSignature: null,
        livenessPassed: false,
        livenessStatusText: 'Buka kamera dan arahkan wajah ke dalam bingkai',
        attendanceNotice: '',

        // Attendance Capture & Server Verification State
        attendancePhoto: null,
        attendanceDescriptor: '',
        attendanceScore: null,
        attendanceVerified: false,
        attendanceVerifying: false,
        attendanceVerifyMessage: '',

        // Biometric Registration State
        registerPhoto: null,
        registerDescriptor: '',
        registerQualityScore: null,
        registerFaceReady: false,
        registerExtracting: false,

        // Modals
        showCorrectionModal: false,
        showFaceRegisterModal: false,
        showLeaveModal: false,
        showKasbonModal: false,

        init() {
            this.updateClock();
            setInterval(() => this.updateClock(), 1000);
            this.loadFaceModels();
            this.$watch('activeTab', (val) => {
                if (val !== 'attendance' && this.cameraMode === 'attendance') {
                    this.stopCamera();
                }
            });
            this.$nextTick(() => {
                this.initMap();
                this.trackLocation();
            });
        },

        loadFaceModels() {
            if (this.aiModelPromise) {
                return this.aiModelPromise;
            }

            const modelBaseUrl = 'https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.14/model';
            this.aiModelState = 'loading';

            this.aiModelPromise = (async () => {
                try {
                    const waitForScript = async () => {
                        for (let i = 0; i < 60; i++) {
                            if (window.faceapi && window.faceapi.nets) {
                                return true;
                            }
                            await new Promise(r => setTimeout(r, 150));
                        }
                        return false;
                    };

                    const loaded = await waitForScript();
                    if (!loaded) {
                        this.aiModelState = 'fallback';
                        return false;
                    }

                    try {
                        if (window.faceapi.tf && typeof window.faceapi.tf.setWasmPaths === 'function') {
                            window.faceapi.tf.setWasmPaths('https://cdn.jsdelivr.net/npm/@tensorflow/tfjs-backend-wasm@4.21.0/dist/');
                        }
                    } catch (_) {}

                    const loadWithTimeout = Promise.all([
                        window.faceapi.nets.tinyFaceDetector.loadFromUri(modelBaseUrl),
                        window.faceapi.nets.faceLandmark68TinyNet.loadFromUri(modelBaseUrl),
                        window.faceapi.nets.faceRecognitionNet.loadFromUri(modelBaseUrl),
                    ]);

                    const timeoutPromise = new Promise((_, reject) =>
                        setTimeout(() => reject(new Error('Model load timeout')), 15000)
                    );

                    await Promise.race([loadWithTimeout, timeoutPromise]);
                    this.aiModelState = 'ready';
                    return true;
                } catch (err) {
                    this.aiModelState = 'fallback';
                    return false;
                }
            })();

            return this.aiModelPromise;
        },

        normalizeDescriptor(rawDesc) {
            if (!rawDesc || !rawDesc.length) return null;
            const arr = Array.from(rawDesc, v => Number(v) || 0);
            let sumSq = 0;
            for (let i = 0; i < arr.length; i++) {
                sumSq += arr[i] * arr[i];
            }
            const norm = Math.sqrt(sumSq);
            if (norm <= 1e-6) return null;
            return arr.map(v => Number((v / norm).toFixed(6)));
        },

        averageDescriptors(descriptors) {
            if (!descriptors || !descriptors.length) return null;
            const len = descriptors[0].length;
            const avg = new Array(len).fill(0);
            for (let d = 0; d < descriptors.length; d++) {
                for (let i = 0; i < len; i++) {
                    avg[i] += descriptors[d][i] / descriptors.length;
                }
            }
            return this.normalizeDescriptor(avg);
        },

        updateClock() {
            const now = new Date();
            this.currentTime = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }) + ' WIB';
            this.currentDate = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        },

        initMap() {
            const mapContainer = document.getElementById('portalGeofenceMap');
            if (!mapContainer || typeof L === 'undefined') return;

            if (this.map) {
                this.map.remove();
                this.map = null;
            }

            this.map = L.map('portalGeofenceMap', {
                center: [this.targetLat, this.targetLng],
                zoom: 16,
                zoomControl: false
            });

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors',
                maxZoom: 19
            }).addTo(this.map);

            L.control.zoom({ position: 'bottomright' }).addTo(this.map);

            // Radius Circle
            this.circleMarker = L.circle([this.targetLat, this.targetLng], {
                color: '#0284c7',
                fillColor: '#38bdf8',
                fillOpacity: 0.2,
                radius: this.allowedRadius
            }).addTo(this.map);

            // Target Office Marker
            L.marker([this.targetLat, this.targetLng]).addTo(this.map)
                .bindPopup('<b>' + this.locationName + '</b><br>Radius Geofence: ' + this.allowedRadius + ' meter')
                .openPopup();
        },

        trackLocation() {
            if (navigator.geolocation) {
                this.gpsTracking = true;
                this.gpsStatus = 'Mengunci koordinat satelit GPS...';
                navigator.geolocation.getCurrentPosition(
                    (pos) => {
                        this.userLat = pos.coords.latitude;
                        this.userLng = pos.coords.longitude;
                        this.gpsTracking = false;
                        this.calculateDistance();
                        this.updateUserMarker();
                    },
                    (err) => {
                        this.gpsTracking = false;
                        this.gpsStatus = 'Izin GPS ditolak atau tidak ada sinyal. Gunakan titik default kantor.';
                        this.calculateDistance();
                    },
                    { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
                );
            } else {
                this.gpsStatus = 'Browser tidak mendukung Geolocation GPS.';
            }
        },

        calculateDistance() {
            const R = 6371e3; // meters
            const phi1 = this.userLat * Math.PI / 180;
            const phi2 = this.targetLat * Math.PI / 180;
            const deltaPhi = (this.targetLat - this.userLat) * Math.PI / 180;
            const deltaLambda = (this.targetLng - this.userLng) * Math.PI / 180;

            const a = Math.sin(deltaPhi / 2) * Math.sin(deltaPhi / 2) +
                      Math.cos(phi1) * Math.cos(phi2) *
                      Math.sin(deltaLambda / 2) * Math.sin(deltaLambda / 2);
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
            this.distanceM = Math.round(R * c);

            this.isInsideGeofence = (this.distanceM <= this.allowedRadius);
            this.gpsStatus = this.isInsideGeofence 
                ? 'Valid: Berada di dalam radius ' + this.locationName + ' (' + this.distanceM + 'm)'
                : 'Peringatan: Berada ' + this.distanceM + 'm dari titik geofence (Radius max ' + this.allowedRadius + 'm)';
        },

        updateUserMarker() {
            if (!this.map || typeof L === 'undefined') return;

            if (this.userMarker) {
                this.userMarker.setLatLng([this.userLat, this.userLng]);
            } else {
                const userIcon = L.divIcon({
                    className: 'custom-user-dot',
                    html: '<div class="custom-user-dot-pulse"></div><div class="custom-user-dot-core"></div>',
                    iconSize: [24, 24],
                    iconAnchor: [12, 12]
                });
                this.userMarker = L.marker([this.userLat, this.userLng], { icon: userIcon }).addTo(this.map);
            }

            try {
                const bounds = L.latLngBounds([
                    [this.userLat, this.userLng],
                    [this.targetLat, this.targetLng]
                ]);
                this.map.fitBounds(bounds, { padding: [50, 50], maxZoom: 17 });
            } catch(e) {}
        },

        switchLocation(loc) {
            this.selectedLocationId = loc.id;
            this.targetLat = parseFloat(loc.lat);
            this.targetLng = parseFloat(loc.lng);
            this.allowedRadius = parseInt(loc.radius_m) || 250;
            this.locationName = loc.name;
            this.initMap();
            this.calculateDistance();
            this.updateUserMarker();
        },

        async startCamera(isRegister = false) {
            this.stopCamera();
            this.cameraMode = isRegister ? 'register' : 'attendance';
            this.cameraActive = true;
            this.attendanceNotice = '';
            this.faceDetected = false;
            this.faceAligned = false;
            this.faceConfidence = 0;
            this.livenessFrames = 0;
            this.lastFrameSignature = null;
            this.livenessPassed = false;
            this.livenessStatusText = 'Menghubungkan kamera depan...';

            if (isRegister) {
                this.registerPhoto = null;
                this.registerDescriptor = '';
                this.registerQualityScore = null;
                this.registerFaceReady = false;
                this.registerExtracting = false;
            } else {
                this.attendancePhoto = null;
                this.attendanceDescriptor = '';
                this.attendanceScore = null;
                this.attendanceVerified = false;
                this.attendanceVerifying = false;
                this.attendanceVerifyMessage = '';
            }

            this.loadFaceModels();

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                this.livenessStatusText = 'Browser tidak mendukung akses kamera langsung.';
                this.cameraActive = false;
                this.cameraMode = null;
                return;
            }

            try {
                let stream;
                try {
                    stream = await navigator.mediaDevices.getUserMedia({
                        video: {
                            width: { ideal: 960, min: 480 },
                            height: { ideal: 720, min: 360 },
                            aspectRatio: { ideal: 4 / 3 },
                            facingMode: 'user'
                        },
                        audio: false
                    });
                } catch (constraintErr) {
                    stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: 'user' },
                        audio: false
                    });
                }

                this.cameraStream = stream;
                this.$nextTick(async () => {
                    const videoId = isRegister ? 'portalVideoReg' : 'portalVideo';
                    const video = document.getElementById(videoId);
                    if (!video) return;

                    video.srcObject = stream;
                    await new Promise((resolve) => {
                        if (video.readyState >= 1) {
                            resolve();
                        } else {
                            video.onloadedmetadata = () => resolve();
                        }
                    });
                    await video.play().catch(() => {});
                    this.livenessStatusText = 'Arahkan wajah Anda ke dalam bingkai oval';
                    this.runLiveDetectionLoop(videoId);
                });
            } catch (err) {
                this.cameraActive = false;
                this.cameraMode = null;
                this.livenessStatusText = 'Kamera tidak dapat diakses: ' + (err?.message || 'Izin ditolak');
            }
        },

        stopCamera() {
            if (this.detectionTimer) {
                clearTimeout(this.detectionTimer);
                this.detectionTimer = null;
            }
            this.isDetecting = false;
            if (this.cameraStream) {
                this.cameraStream.getTracks().forEach(t => t.stop());
                this.cameraStream = null;
            }
            this.cameraActive = false;
            this.cameraMode = null;
        },

        computeFrameMetrics(video) {
            if (!video || !video.videoWidth || !video.videoHeight) return null;
            if (!this._probeCanvas) {
                this._probeCanvas = document.createElement('canvas');
                this._probeCanvas.width = 32;
                this._probeCanvas.height = 24;
            }
            const ctx = this._probeCanvas.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(video, 0, 0, 32, 24);
            const data = ctx.getImageData(0, 0, 32, 24).data;

            let sumLum = 0;
            const sig = [];
            for (let i = 0; i < data.length; i += 4) {
                const lum = 0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2];
                sumLum += lum;
                if ((i / 4) % 8 === 0) sig.push(lum);
            }
            const avgLum = sumLum / (32 * 24);

            let motionDelta = 0;
            if (this.lastFrameSignature && this.lastFrameSignature.length === sig.length) {
                for (let i = 0; i < sig.length; i++) {
                    motionDelta += Math.abs(sig[i] - this.lastFrameSignature[i]);
                }
                motionDelta /= sig.length;
            }
            this.lastFrameSignature = sig;

            return { avgLum, motionDelta };
        },

        async runLiveDetectionLoop(videoId) {
            if (!this.cameraActive) return;

            const video = document.getElementById(videoId);
            if (!video || video.readyState < 2 || !video.videoWidth) {
                this.detectionTimer = setTimeout(() => this.runLiveDetectionLoop(videoId), 200);
                return;
            }

            if (!this.isDetecting) {
                this.isDetecting = true;
                try {
                    const metrics = this.computeFrameMetrics(video);
                    const tooDark = metrics && metrics.avgLum < 35;

                    if (this.aiModelState === 'ready' && window.faceapi) {
                        const detection = await window.faceapi
                            .detectSingleFace(video, new window.faceapi.TinyFaceDetectorOptions({ inputSize: 224, scoreThreshold: 0.45 }))
                            .withFaceLandmarks(true);

                        if (!this.cameraActive) return;

                        if (detection && detection.detection) {
                            const box = detection.detection.box;
                            const vw = video.videoWidth;
                            const vh = video.videoHeight;
                            const widthRatio = box.width / vw;
                            const centerX = (box.x + box.width / 2) / vw;
                            const centerY = (box.y + box.height / 2) / vh;

                            this.faceDetected = true;
                            this.faceConfidence = Math.round(detection.detection.score * 100);

                            const sizeOk = widthRatio >= 0.18 && widthRatio <= 0.82;
                            const centerOk = Math.abs(centerX - 0.5) <= 0.24 && Math.abs(centerY - 0.48) <= 0.26;
                            this.faceAligned = sizeOk && centerOk && !tooDark;

                            if (tooDark) {
                                this.livenessStatusText = 'Pencahayaan terlalu gelap — cari tempat lebih terang';
                            } else if (widthRatio < 0.18) {
                                this.livenessStatusText = 'Dekatkan wajah sedikit ke kamera';
                            } else if (widthRatio > 0.82) {
                                this.livenessStatusText = 'Jauhkan wajah sedikit dari kamera';
                            } else if (!centerOk) {
                                this.livenessStatusText = 'Posisikan wajah tepat di tengah bingkai oval';
                            } else {
                                if (!metrics || metrics.motionDelta > 0.25 || this.livenessFrames === 0) {
                                    this.livenessFrames += 1;
                                }
                                if (this.livenessFrames >= 2) {
                                    this.livenessPassed = true;
                                    this.livenessStatusText = `Wajah Terdeteksi (${this.faceConfidence}%) — Siap Ambil Foto`;
                                } else {
                                    this.livenessStatusText = `Memvalidasi keaslian wajah (${this.faceConfidence}%)...`;
                                }
                            }
                        } else {
                            this.faceDetected = false;
                            this.faceAligned = false;
                            this.faceConfidence = 0;
                            this.livenessStatusText = tooDark
                                ? 'Pencahayaan terlalu gelap — nyalakan lampu'
                                : 'Wajah belum terdeteksi — hadapkan wajah ke kamera';
                        }
                    } else if (this.aiModelState === 'loading') {
                        this.faceDetected = false;
                        this.faceAligned = !tooDark;
                        this.livenessFrames += 1;
                        if (this.livenessFrames >= 4 && !tooDark) {
                            this.livenessPassed = true;
                        }
                        this.livenessStatusText = tooDark
                            ? 'Pencahayaan terlalu gelap — cari area terang'
                            : 'Memuat model AI wajah... Anda tetap dapat mengambil foto';
                    } else {
                        this.faceDetected = !tooDark;
                        this.faceAligned = !tooDark;
                        if (!tooDark && (!metrics || metrics.motionDelta > 0.2 || this.livenessFrames < 3)) {
                            this.livenessFrames += 1;
                        }
                        if (this.livenessFrames >= 3 && !tooDark) {
                            this.livenessPassed = true;
                            this.livenessStatusText = 'Kamera aktif & pencahayaan cukup — Siap ambil foto';
                        } else {
                            this.livenessStatusText = tooDark
                                ? 'Pencahayaan terlalu gelap — cari area lebih terang'
                                : 'Menyiapkan verifikasi kamera...';
                        }
                    }
                } catch (e) {
                    // Biarkan loop tetap berjalan
                } finally {
                    this.isDetecting = false;
                }
            }

            if (this.cameraActive) {
                this.detectionTimer = setTimeout(() => this.runLiveDetectionLoop(videoId), 260);
            }
        },

        captureMirroredFrame(video, canvas) {
            const vw = video.videoWidth || 640;
            const vh = video.videoHeight || 480;
            const targetAspect = 4 / 3;
            let sx = 0, sy = 0, sw = vw, sh = vh;

            if (vw / vh > targetAspect) {
                sw = Math.round(vh * targetAspect);
                sx = Math.round((vw - sw) / 2);
            } else {
                sh = Math.round(vw / targetAspect);
                sy = Math.round((vh - sh) / 2);
            }

            const outW = Math.min(640, sw);
            const outH = Math.round(outW / targetAspect);
            canvas.width = outW;
            canvas.height = outH;

            const ctx = canvas.getContext('2d');
            ctx.save();
            ctx.translate(outW, 0);
            ctx.scale(-1, 1);
            ctx.drawImage(video, sx, sy, sw, sh, 0, 0, outW, outH);
            ctx.restore();

            return canvas.toDataURL('image/jpeg', 0.85);
        },

        async extractDescriptorFromCanvas(canvas) {
            if (this.aiModelState !== 'ready' || !window.faceapi) {
                return { descriptor: null, confidence: 0 };
            }

            const res = await window.faceapi
                .detectSingleFace(canvas, new window.faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.35 }))
                .withFaceLandmarks(true)
                .withFaceDescriptor();

            if (!res || !res.descriptor) {
                return { descriptor: null, confidence: 0 };
            }

            return {
                descriptor: this.normalizeDescriptor(res.descriptor),
                confidence: Math.round((res.detection?.score || 0) * 100),
            };
        },

        async snapAttendancePhoto() {
            const video = document.getElementById('portalVideo');
            const canvas = document.getElementById('portalCanvas');
            if (!video || !canvas || video.readyState < 2) return;

            this.attendanceVerifying = true;
            this.attendanceNotice = '';
            this.livenessStatusText = 'Mengekstrak fitur biometrik wajah...';

            const dataUrl = this.captureMirroredFrame(video, canvas);
            let extracted = { descriptor: null, confidence: 0 };
            if (this.aiModelState === 'ready') {
                extracted = await this.extractDescriptorFromCanvas(canvas);
                if (!extracted.descriptor) {
                    this.attendanceVerifying = false;
                    this.livenessStatusText = 'Wajah tidak terdeteksi jelas — posisikan di tengah oval lalu foto ulang';
                    this.attendanceNotice = 'Wajah tidak terlihat jelas di foto. Pastikan pencahayaan cukup dan wajah menghadap kamera.';
                    return;
                }
            }

            this.attendancePhoto = dataUrl;
            this.attendanceDescriptor = extracted.descriptor ? JSON.stringify(extracted.descriptor) : '';
            this.stopCamera();

            await this.verifyAttendanceFace();
        },

        async verifyAttendanceFace() {
            if (!this.attendancePhoto) return;

            if (!this.hasFaceRegistered) {
                this.attendanceVerifying = false;
                this.attendanceVerified = false;
                this.attendanceScore = null;
                this.attendanceVerifyMessage = 'Wajah biometrik belum terdaftar. Daftarkan wajah terlebih dahulu untuk verifikasi skor.';
                this.livenessStatusText = 'Foto diambil (Belum ada template biometrik terdaftar)';
                return;
            }

            this.attendanceVerifying = true;
            this.livenessStatusText = 'Memverifikasi kecocokan wajah ke server...';

            try {
                const resp = await fetch(this.faceVerifyRoute, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({
                        face_photo: this.attendancePhoto,
                        face_descriptor: this.attendanceDescriptor || null,
                    }),
                });

                const data = await resp.json();
                const pct = typeof data.score_percent === 'number'
                    ? data.score_percent
                    : Math.round((Number(data.score || 0)) * 1000) / 10;

                this.attendanceScore = pct;
                this.attendanceVerified = Boolean(data.verified);
                this.attendanceVerifyMessage = data.message || '';
                this.needsBiometricUpgrade = Boolean(data.needs_upgrade);
                this.livenessStatusText = this.attendanceVerified
                    ? `Wajah Terverifikasi (Skor: ${pct}%)`
                    : `Skor Kecocokan Rendah (${pct}% — min ${data.threshold_percent ?? 65}%)`;
            } catch (err) {
                this.attendanceVerified = false;
                this.attendanceVerifyMessage = 'Gagal menghubungi server verifikasi wajah.';
                this.livenessStatusText = 'Gagal verifikasi server — silakan coba foto ulang';
            } finally {
                this.attendanceVerifying = false;
            }
        },

        async snapRegisterPhoto() {
            const video = document.getElementById('portalVideoReg');
            const canvas = document.getElementById('portalCanvasReg');
            if (!video || !canvas || video.readyState < 2) return;

            this.registerExtracting = true;
            this.livenessStatusText = 'Mengambil sampel biometrik wajah 128-D...';

            try {
                const frame1 = this.captureMirroredFrame(video, canvas);
                let res1 = { descriptor: null, confidence: 0 };
                let res2 = { descriptor: null, confidence: 0 };

                if (this.aiModelState === 'ready') {
                    res1 = await this.extractDescriptorFromCanvas(canvas);
                    await new Promise(r => setTimeout(r, 150));
                    if (video.readyState >= 2) {
                        this.captureMirroredFrame(video, canvas);
                        res2 = await this.extractDescriptorFromCanvas(canvas);
                    }

                    const samples = [res1.descriptor, res2.descriptor].filter(Boolean);
                    if (!samples.length) {
                        this.registerExtracting = false;
                        this.registerFaceReady = false;
                        this.livenessStatusText = 'Wajah tidak terdeteksi — posisikan di dalam oval lalu coba lagi';
                        return;
                    }

                    const averaged = this.averageDescriptors(samples);
                    this.registerDescriptor = averaged ? JSON.stringify(averaged) : '';
                    this.registerQualityScore = Math.max(res1.confidence, res2.confidence);
                    this.registerFaceReady = Boolean(averaged);
                } else {
                    this.registerDescriptor = '';
                    this.registerQualityScore = null;
                    this.registerFaceReady = true;
                }

                this.registerPhoto = frame1;
                this.stopCamera();
                this.livenessStatusText = this.registerQualityScore
                    ? `Sampel Wajah Siap Disimpan (Kualitas: ${this.registerQualityScore}%)`
                    : 'Foto wajah siap disimpan';
            } finally {
                this.registerExtracting = false;
            }
        },

        handleAttendanceSubmit(event) {
            if (this.attendanceVerifying) {
                event.preventDefault();
                return;
            }

            if (this.hasFaceRegistered && !this.attendancePhoto) {
                event.preventDefault();
                if (this.cameraActive && this.cameraMode === 'attendance') {
                    this.attendanceNotice = 'Klik tombol "Ambil & Verifikasi Wajah" terlebih dahulu sebelum Clock In/Out.';
                } else {
                    this.attendanceNotice = 'Silakan buka kamera dan ambil foto wajah terlebih dahulu.';
                    this.startCamera(false);
                }
            }
        }
    };
};

document.addEventListener('alpine:init', () => {
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('staffPortalManager', window.staffPortalManager);
    }
});
if (window.Alpine && typeof window.Alpine.data === 'function') {
    window.Alpine.data('staffPortalManager', window.staffPortalManager);
}
</script>

<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="staffPortalManager({
        activeTab: '{{ $activeTab ?? 'attendance' }}',
        clockInRoute: '{{ route('hrm.portal.clock-in') }}',
        clockOutRoute: '{{ route('hrm.portal.clock-out') }}',
        faceRegisterRoute: '{{ route('hrm.portal.face-register') }}',
        faceVerifyRoute: '{{ route('hrm.portal.face-verify') }}',
        csrfToken: '{{ csrf_token() }}',
        hasFaceRegistered: {{ $hasFaceRegistered ? 'true' : 'false' }},
        hasValidConsent: {{ $hasValidBiometricConsent ? 'true' : 'false' }},
        needsBiometricUpgrade: {{ $needsBiometricUpgrade ? 'true' : 'false' }},
        userLat: {{ (float) $defaultLat }},
        userLng: {{ (float) $defaultLng }},
        selectedLocationId: '{{ $primaryLocation?->id }}',
        targetLat: {{ (float) $defaultLat }},
        targetLng: {{ (float) $defaultLng }},
        allowedRadius: {{ (int) ($primaryLocation?->radius_m ?: 250) }},
        locationName: {{ json_encode($primaryLocation?->name ?? 'Kantor Pusat') }}
     })">

    {{-- ALERT FLASH NOTIFICATIONS --}}
    @if(session('success'))
        <div class="flex items-center gap-3 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs sm:text-sm font-semibold shadow-xs animate-fadeIn">
            <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <div class="flex-1">{{ session('success') }}</div>
            <button type="button" @click="$el.parentElement.remove()" class="p-1 hover:bg-emerald-100 rounded-lg transition cursor-pointer">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    @endif

    @if(session('warning'))
        <div class="flex items-center gap-3 p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-800 text-xs sm:text-sm font-semibold shadow-xs animate-fadeIn">
            <svg class="w-5 h-5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <div class="flex-1">{{ session('warning') }}</div>
            <button type="button" @click="$el.parentElement.remove()" class="p-1 hover:bg-amber-100 rounded-lg transition cursor-pointer">
                <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    @endif

    @if(session('error'))
        <div class="flex items-center gap-3 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm font-semibold shadow-xs animate-fadeIn">
            <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <div class="flex-1">{{ session('error') }}</div>
            <button type="button" @click="$el.parentElement.remove()" class="p-1 hover:bg-rose-100 rounded-lg transition cursor-pointer">
                <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    @endif

    <!-- ============================================================== -->
    <!-- 1. APPLE HIG TOP BAR HEADER: PROFIL STAF & JAM DIGITAL         -->
    <!-- ============================================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 portal-glass p-5 sm:p-6 rounded-3xl border border-slate-200/80 shadow-xs">
        <div class="space-y-1">
            <div class="flex items-center space-x-2">
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-sky-100 text-sky-800 border border-sky-200 uppercase tracking-wide">
                    PORTAL MANDIRI KARYAWAN (ESS)
                </span>
                <span class="text-xs text-slate-300">/</span>
                <span class="text-xs text-slate-500 font-semibold">Masa Kerja: {{ $tenureText }}</span>
            </div>
            <div class="flex items-center space-x-3">
                <h1 class="text-2xl sm:text-3xl font-semibold text-slate-900 tracking-tight">
                    Halo, {{ $employee->full_name }}
                </h1>
            </div>
            <p class="text-xs text-slate-500 font-medium flex flex-wrap items-center gap-1.5">
                <span>{{ $employee->position }}</span>
                <span class="text-slate-300">/</span>
                <span>Divisi <span class="font-bold text-slate-700">{{ $employee->team }}</span></span>
                <span class="text-slate-300">/</span>
                <span>NIK: <span class="font-mono font-bold">{{ $employee->nik }}</span></span>
                <span class="text-slate-300">/</span>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold {{ $employee->isFieldWorker() ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $employee->isFieldWorker() ? 'bg-emerald-500' : 'bg-slate-500' }}"></span>
                    <span>Absen: {{ $employee->attendance_location_label }}</span>
                </span>
            </p>
        </div>

        <!-- Biometric Status & Quick Clock Capsule -->
        <div class="flex items-center gap-3 flex-wrap sm:flex-nowrap">
            @if($hasFaceRegistered)
                @if($needsBiometricUpgrade)
                    <button type="button" @click="showFaceRegisterModal = true; startCamera(true)"
                            class="px-3.5 py-2 rounded-2xl bg-amber-50 hover:bg-amber-100 border border-amber-200/80 flex items-center space-x-2.5 transition active:scale-[0.98] cursor-pointer">
                        <span class="w-2.5 h-2.5 rounded-full bg-amber-500 animate-pulse"></span>
                        <div class="text-left">
                            <span class="text-[11px] font-bold text-amber-700 block tracking-normal">Biometrik Wajah (Legacy)</span>
                            <span class="text-xs font-bold text-amber-800">Upgrade Wajah AI &rarr;</span>
                        </div>
                    </button>
                @else
                    <button type="button" @click="showFaceRegisterModal = true; startCamera(true)"
                            title="Klik untuk perbarui foto biometrik"
                            class="px-3.5 py-2 rounded-2xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200/80 flex items-center space-x-2.5 transition cursor-pointer">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                        <div class="text-left">
                            <span class="text-[11px] font-bold text-emerald-700 block tracking-normal">Biometrik Wajah</span>
                            <span class="text-xs font-bold text-emerald-800">Terdaftar &amp; Aktif</span>
                        </div>
                    </button>
                @endif
            @else
                <button type="button" @click="showFaceRegisterModal = true; startCamera(true)"
                        class="px-3.5 py-2 rounded-2xl bg-amber-50 hover:bg-amber-100 border border-amber-200/80 flex items-center space-x-2.5 transition active:scale-[0.98] cursor-pointer">
                    <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <div class="text-left">
                        <span class="text-[11px] font-bold text-amber-700 block tracking-normal">Biometrik UU PDP</span>
                        <span class="text-xs font-bold text-amber-800">Daftarkan Wajah &rarr;</span>
                    </div>
                </button>
            @endif

            <div class="px-4 py-2.5 rounded-2xl bg-slate-900 text-white flex items-center space-x-3 shadow-md shadow-slate-900/10">
                <div class="text-right">
                    <div class="text-[11px] text-slate-400 font-medium" x-text="currentDate">Memuat tanggal...</div>
                    <div class="text-base sm:text-lg font-mono font-bold text-sky-400 tracking-tight" x-text="currentTime">--:--:-- WIB</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- 2. APPLE HIG SEGMENTED TABS (Touch target min 44px)            -->
    <!-- ============================================================== -->
    <div class="bg-slate-200/80 p-1.5 rounded-2xl overflow-x-auto no-scrollbar shadow-inner">
        <div class="flex items-center space-x-1 min-w-max">
            <button type="button" @click="activeTab = 'attendance'"
                    :class="activeTab === 'attendance' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-4 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2 cursor-pointer">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <span>Presensi & Absensi GPS</span>
                @if($todayClockIn)
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                @endif
            </button>

            <button type="button" @click="activeTab = 'profile'"
                    :class="activeTab === 'profile' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-4 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2 cursor-pointer">
                <svg class="w-4 h-4 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                <span>Profil & Dokumen Saya</span>
            </button>

            <button type="button" @click="activeTab = 'payslips'"
                    :class="activeTab === 'payslips' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-4 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2 cursor-pointer">
                <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                <span>Slip Gaji Mandiri</span>
                <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-purple-100 text-purple-800 font-bold">{{ $payslips->count() }}</span>
            </button>

            <button type="button" @click="activeTab = 'history'"
                    :class="activeTab === 'history' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-4 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2 cursor-pointer">
                <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Riwayat & Pengajuan</span>
                @php $totalPending = $corrections->where('status', 'PENDING')->count() + $myLeaveRequests->where('status', 'PENDING')->count(); @endphp
                @if($totalPending > 0)
                    <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-amber-100 text-amber-800 font-bold">{{ $totalPending }}</span>
                @endif
            </button>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: PRESENSI & ABSENSI MULTI-POSE LIVENESS + LEAFLET MAP   -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'attendance'" class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

            <!-- Kiri: Peta Geofencing Leaflet.js Interaktif (7 Kolom) -->
            <div class="lg:col-span-7 bg-white dark:bg-[#1C1C1E] p-5 sm:p-6 rounded-3xl border border-slate-200/80 shadow-xs flex flex-col justify-between space-y-4">
                <div class="flex items-center justify-between flex-wrap gap-2">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Radar Lokasi Geofencing</h2>
                        <p class="text-xs text-slate-500">Peta satelit verifikasi radius kantor & terminal petikemas TPS.</p>
                    </div>

                    <!-- Dropdown Pilihan Titik Tugas -->
                    <div class="flex items-center space-x-2">
                        <select @change="switchLocation(JSON.parse($event.target.value))"
                                class="text-xs font-semibold px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-700 focus:ring-2 focus:ring-sky-500/20">
                            @foreach($locations as $loc)
                                <option value="{{ json_encode($loc) }}" {{ $loc->id === $primaryLocation?->id ? 'selected' : '' }}>
                                    {{ $loc->name }} ({{ $loc->radius_m }}m)
                                </option>
                            @endforeach
                        </select>
                        <button type="button" @click="trackLocation()"
                                class="p-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 transition cursor-pointer" title="Refresh GPS">
                            <svg class="w-4 h-4" :class="{ 'animate-spin': gpsTracking }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        </button>
                    </div>
                </div>

                <!-- Wadah Peta Leaflet.js -->
                <div id="portalGeofenceMap" class="w-full h-72 sm:h-80 rounded-2xl border border-slate-200/80 shadow-inner overflow-hidden relative"></div>

                <!-- Status Radius Bar -->
                <div class="p-3.5 rounded-2xl flex items-center justify-between text-xs font-medium"
                     :class="isInsideGeofence ? 'bg-emerald-50 border border-emerald-200/80 text-emerald-800' : 'bg-rose-50 border border-rose-200/80 text-rose-800'">
                    <div class="flex items-center space-x-2.5">
                        <span class="w-2.5 h-2.5 rounded-full" :class="isInsideGeofence ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                        <span x-text="gpsStatus">Memvalidasi jarak...</span>
                    </div>
                    <span class="font-mono font-bold" x-text="distanceM + ' meter'">0 m</span>
                </div>
            </div>

            <!-- Kanan: Kontrol Aksi Presensi & Kamera Verifikasi Wajah (5 Kolom) -->
            <div class="lg:col-span-5 bg-white dark:bg-[#1C1C1E] p-5 sm:p-6 rounded-3xl border border-slate-200/80 shadow-xs flex flex-col justify-between space-y-5">
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="text-base font-bold text-slate-900">Aksi Presensi Harian</h2>
                        <span class="px-2 py-0.5 rounded-lg text-[11px] font-bold bg-slate-100 text-slate-700">
                            Shift: {{ $activeShift?->name }} ({{ $activeShift?->formatted_hours }})
                        </span>
                    </div>

                    <!-- Status Presensi Hari Ini Card -->
                    <div class="grid grid-cols-2 gap-3 mb-4">
                        <div class="p-3.5 rounded-2xl {{ $todayClockIn ? 'bg-emerald-50 border border-emerald-200 text-emerald-900' : 'bg-slate-50 border border-slate-200 text-slate-500' }}">
                            <div class="text-[11px] font-bold tracking-normal">Jam Masuk (Clock In)</div>
                            <div class="text-lg font-bold font-mono mt-1">
                                {{ $todayClockIn ? $todayClockIn->at->format('H:i') . ' WIB' : '--:--' }}
                            </div>
                            <div class="text-[11px] mt-0.5 font-normal">
                                @if($todayClockIn)
                                    Valid {{ $todayClockIn->distance_m ?? 0 }}m
                                    @if(!is_null($todayClockIn->face_match))
                                        &middot; Skor {{ $todayClockIn->face_match_percentage }}
                                    @endif
                                @else
                                    Belum Absen Masuk
                                @endif
                            </div>
                        </div>

                        <div class="p-3.5 rounded-2xl {{ $todayClockOut ? 'bg-sky-50 border border-sky-200 text-sky-900' : 'bg-slate-50 border border-slate-200 text-slate-500' }}">
                            <div class="text-[11px] font-bold tracking-normal">Jam Pulang (Clock Out)</div>
                            <div class="text-lg font-bold font-mono mt-1">
                                {{ $todayClockOut ? $todayClockOut->at->format('H:i') . ' WIB' : '--:--' }}
                            </div>
                            <div class="text-[11px] mt-0.5 font-normal">
                                @if($todayClockOut)
                                    Selesai {{ $todayClockOut->distance_m ?? 0 }}m
                                    @if(!is_null($todayClockOut->face_match))
                                        &middot; Skor {{ $todayClockOut->face_match_percentage }}
                                    @endif
                                @else
                                    Belum Absen Pulang
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Live Kamera Selfie & Face Liveness Box -->
                    <div class="rounded-2xl border border-slate-200 bg-slate-900/95 text-white p-3.5 space-y-3 relative overflow-hidden">
                        <div class="flex items-center justify-between text-xs gap-2">
                            <span class="font-bold flex items-center space-x-1.5 text-slate-200">
                                <svg class="w-4 h-4 text-sky-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/></svg>
                                <span>Verifikasi Wajah Liveness</span>
                            </span>
                            <span class="text-[11px] px-2.5 py-0.5 rounded-full font-bold font-mono shrink-0"
                                  :class="attendancePhoto
                                    ? (attendanceVerified ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : (hasFaceRegistered ? 'bg-amber-500/20 text-amber-300 border border-amber-500/40' : 'bg-sky-500/20 text-sky-300 border border-sky-500/40'))
                                    : (cameraActive && cameraMode === 'attendance' && faceAligned && livenessPassed ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-slate-800 text-slate-300')">
                                <span x-text="attendancePhoto
                                    ? (attendanceVerifying ? 'MEMVERIFIKASI...' : (attendanceScore !== null ? 'SKOR: ' + attendanceScore + '%' : 'FOTO SIAP'))
                                    : (cameraActive && cameraMode === 'attendance' ? (faceAligned && livenessPassed ? 'LIVENESS PASS' : 'SCANNING') : 'STANDBY')"></span>
                            </span>
                        </div>

                        <template x-if="needsBiometricUpgrade">
                            <div class="px-3 py-2 rounded-xl bg-amber-500/15 border border-amber-400/30 flex items-center justify-between gap-2 text-[11px] text-amber-200">
                                <span>Template wajah masih versi lama. Upgrade ke biometrik AI 128-D agar skor lebih akurat.</span>
                                <button type="button" @click="showFaceRegisterModal = true; startCamera(true)"
                                        class="px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold shrink-0 cursor-pointer">
                                    Upgrade
                                </button>
                            </div>
                        </template>

                        <div class="relative w-full camera-viewport min-h-[280px] sm:min-h-[340px] max-h-[420px] bg-slate-950 rounded-2xl overflow-hidden flex items-center justify-center border border-slate-800">
                            <template x-if="cameraActive && cameraMode === 'attendance'">
                                <video id="portalVideo" class="w-full h-full object-cover camera-mirror" playsinline autoplay muted></video>
                            </template>

                            <template x-if="attendancePhoto">
                                <img :src="attendancePhoto" class="w-full h-full object-cover rounded-2xl" alt="Captured Selfie" />
                            </template>

                            <template x-if="!(cameraActive && cameraMode === 'attendance') && !attendancePhoto">
                                <div class="text-center p-6 space-y-3">
                                    <div class="w-16 h-16 rounded-full bg-slate-900 border border-slate-700 flex items-center justify-center mx-auto">
                                        <svg class="w-9 h-9 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </div>
                                    <p class="text-xs text-slate-400 max-w-xs mx-auto">Kamera otomatis mirror seperti cermin. Pastikan wajah berada di dalam bingkai oval.</p>
                                    <button type="button" @click="startCamera(false)"
                                            class="px-4 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-xs font-bold transition shadow-sm cursor-pointer">
                                        Buka Kamera Selfie
                                    </button>
                                </div>
                            </template>

                            <!-- Oval Face Guide Overlay -->
                            <template x-if="cameraActive && cameraMode === 'attendance'">
                                <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                                    <svg viewBox="0 0 240 180" class="w-full h-full face-guide-pulse" preserveAspectRatio="xMidYMid meet">
                                        <ellipse cx="120" cy="88" rx="54" ry="70" fill="none"
                                                 :stroke="faceAligned && livenessPassed ? '#34d399' : (faceDetected ? '#38bdf8' : '#fbbf24')"
                                                 stroke-width="2.5" stroke-dasharray="6 4" />
                                    </svg>
                                </div>
                            </template>

                            <!-- Top-Left AI Mode Chip -->
                            <template x-if="cameraActive && cameraMode === 'attendance'">
                                <div class="pointer-events-none absolute top-2.5 left-2.5 px-2.5 py-1 rounded-full text-[10px] font-bold backdrop-blur-md bg-slate-900/75 border border-white/10 text-slate-200 flex items-center gap-1.5">
                                    <span class="w-1.5 h-1.5 rounded-full"
                                          :class="aiModelState === 'ready' ? 'bg-emerald-400' : (aiModelState === 'loading' ? 'bg-sky-400 animate-pulse' : 'bg-amber-400')"></span>
                                    <span x-text="aiModelState === 'ready' ? 'AI Wajah Aktif (Mirror)' : (aiModelState === 'loading' ? 'Memuat AI...' : 'Mode Kamera Standar')"></span>
                                </div>
                            </template>

                            <!-- Bottom Score Pill on Captured Photo -->
                            <template x-if="attendancePhoto && attendanceScore !== null">
                                <div class="absolute bottom-2.5 inset-x-2.5 px-3 py-1.5 rounded-xl backdrop-blur-md text-[11px] font-bold flex items-center justify-between"
                                     :class="attendanceVerified ? 'bg-emerald-950/85 border border-emerald-400/40 text-emerald-200' : 'bg-rose-950/85 border border-rose-400/40 text-rose-200'">
                                    <span x-text="attendanceVerified ? 'Verifikasi Wajah Lolos' : 'Kecocokan Belum Memenuhi'"></span>
                                    <span class="font-mono" x-text="'Skor: ' + attendanceScore + '%'"></span>
                                </div>
                            </template>

                            <canvas id="portalCanvas" class="hidden"></canvas>
                        </div>

                        <template x-if="attendanceNotice">
                            <div class="px-3 py-2 rounded-xl bg-rose-500/20 border border-rose-400/40 text-[11px] text-rose-200 font-medium" x-text="attendanceNotice"></div>
                        </template>

                        <template x-if="attendancePhoto && attendanceVerifyMessage">
                            <div class="px-3 py-2 rounded-xl text-[11px] font-medium border"
                                 :class="attendanceVerified ? 'bg-emerald-500/15 border-emerald-500/30 text-emerald-200' : 'bg-amber-500/15 border-amber-500/30 text-amber-200'"
                                 x-text="attendanceVerifyMessage"></div>
                        </template>

                        <!-- Liveness Guide Feedback & Capture Controls -->
                        <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-300">
                            <span class="flex-1 min-w-[180px]" x-text="livenessStatusText">Arahkan kamera ke wajah</span>
                            <div class="flex items-center gap-2">
                                <template x-if="cameraActive && cameraMode === 'attendance'">
                                    <button type="button" @click="snapAttendancePhoto()"
                                            :disabled="attendanceVerifying"
                                            class="px-3.5 py-2 rounded-xl bg-sky-500 hover:bg-sky-400 disabled:opacity-50 text-slate-950 font-bold transition shadow-sm cursor-pointer">
                                        <span x-text="attendanceVerifying ? 'Memproses...' : 'Ambil & Verifikasi Wajah'"></span>
                                    </button>
                                </template>
                                <template x-if="attendancePhoto">
                                    <button type="button" @click="startCamera(false)"
                                            class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-semibold transition cursor-pointer">
                                        Foto Ulang
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tombol Eksekusi Clock In & Clock Out -->
                <div class="space-y-2.5 pt-2">
                    <form method="POST" :action="clockInRoute" @submit="handleAttendanceSubmit($event)" class="w-full">
                        @csrf
                        <input type="hidden" name="lat" :value="userLat">
                        <input type="hidden" name="lng" :value="userLng">
                        <input type="hidden" name="location_id" :value="selectedLocationId">
                        <input type="hidden" name="face_photo" :value="attendancePhoto">
                        <input type="hidden" name="face_descriptor" :value="attendanceDescriptor">
                        <button type="submit"
                                :disabled="{{ $todayClockIn ? 'true' : 'false' }} || attendanceVerifying"
                                class="w-full min-h-[46px] rounded-2xl font-bold text-xs sm:text-sm flex items-center justify-center space-x-2 transition shadow-sm {{ $todayClockIn ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : 'bg-emerald-600 hover:bg-emerald-700 text-white active:scale-[0.98] cursor-pointer' }}">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>
                            <span>{{ $todayClockIn ? 'Sudah Presensi Masuk' : 'CLOCK IN (MASUK KERJA)' }}</span>
                        </button>
                    </form>

                    <form method="POST" :action="clockOutRoute" @submit="handleAttendanceSubmit($event)" class="w-full">
                        @csrf
                        <input type="hidden" name="lat" :value="userLat">
                        <input type="hidden" name="lng" :value="userLng">
                        <input type="hidden" name="location_id" :value="selectedLocationId">
                        <input type="hidden" name="face_photo" :value="attendancePhoto">
                        <input type="hidden" name="face_descriptor" :value="attendanceDescriptor">
                        <button type="submit"
                                :disabled="{{ (!$todayClockIn || $todayClockOut) ? 'true' : 'false' }} || attendanceVerifying"
                                class="w-full min-h-[46px] rounded-2xl font-bold text-xs sm:text-sm flex items-center justify-center space-x-2 transition shadow-sm {{ (!$todayClockIn || $todayClockOut) ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : 'bg-sky-600 hover:bg-sky-700 text-white active:scale-[0.98] cursor-pointer' }}">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                            <span>{{ $todayClockOut ? 'Sudah Presensi Pulang' : 'CLOCK OUT (PULANG KERJA)' }}</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: PROFIL KARYAWAN & DATA KREDENSIAL LENGKAP               -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'profile'" class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            <!-- Card Profil Personal -->
            <div class="bg-white dark:bg-[#1C1C1E] p-6 rounded-3xl border border-slate-200/80 shadow-xs space-y-4">
                <div class="flex items-center space-x-4">
                    <div class="w-16 h-16 rounded-2xl bg-[#0284c7] text-white font-semibold text-2xl flex items-center justify-center overflow-hidden">
                        @if($employee->photo_url)
                            <img src="{{ $employee->photo_url }}" class="w-full h-full object-cover" alt="Foto Profil">
                        @else
                            {{ $employee->initials }}
                        @endif
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-slate-900 leading-snug">{{ $employee->full_name }}</h3>
                        <p class="text-xs text-slate-500">{{ $employee->position }}</p>
                        <span class="inline-block mt-1 px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 text-emerald-800">
                            {{ $employee->status }}
                        </span>
                    </div>
                </div>

                <div class="border-t border-slate-100 pt-3 space-y-2.5 text-xs">
                    <div class="flex justify-between py-1 border-b border-slate-50">
                        <span class="text-slate-400">Nomor Induk Karyawan</span>
                        <span class="font-mono font-bold text-slate-800">{{ $employee->nik }}</span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-slate-50">
                        <span class="text-slate-400">Departemen / Divisi</span>
                        <span class="font-bold text-slate-800">{{ $employee->team }}</span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-slate-50">
                        <span class="text-slate-400">Email Akun</span>
                        <span class="font-medium text-slate-800">{{ $user->email }}</span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-slate-50">
                        <span class="text-slate-400">Nomor Telepon / WA</span>
                        <span class="font-medium text-slate-800">{{ $employee->phone ?: ($user->phone ?: '-') }}</span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-slate-50">
                        <span class="text-slate-400">Kontak Darurat</span>
                        <span class="font-medium text-slate-800">{{ $employee->emergency_contact_name ?: '-' }} ({{ $employee->emergency_contact_phone ?: '-' }})</span>
                    </div>
                </div>
            </div>

            <!-- Card Rekening Bank & Pajak PPh 21 -->
            <div class="bg-white dark:bg-[#1C1C1E] p-6 rounded-3xl border border-slate-200/80 shadow-xs space-y-4">
                <div class="flex items-center space-x-2.5 mb-2">
                    <div class="w-8 h-8 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center font-bold">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">Rekening Gaji & Pajak</h3>
                </div>

                <div class="space-y-2.5 text-xs">
                    <div class="flex justify-between py-1.5 border-b border-slate-50">
                        <span class="text-slate-400">Bank Penyalur</span>
                        <span class="font-bold text-slate-800">{{ $employee->bank_name ?: 'BCA (Bank Central Asia)' }}</span>
                    </div>
                    <div class="flex justify-between py-1.5 border-b border-slate-50">
                        <span class="text-slate-400">Nomor Rekening</span>
                        <span class="font-mono font-bold text-purple-700">{{ $employee->bank_account_number ?: '8801928371' }}</span>
                    </div>
                    <div class="flex justify-between py-1.5 border-b border-slate-50">
                        <span class="text-slate-400">Atas Nama Rekening</span>
                        <span class="font-bold text-slate-800">{{ $employee->bank_account_holder ?: $employee->full_name }}</span>
                    </div>
                    <div class="flex justify-between py-1.5 border-b border-slate-50">
                        <span class="text-slate-400">BPJS Ketenagakerjaan</span>
                        <span class="font-mono text-slate-700">{{ $employee->bpjs_tk_number ?: '00012398711' }}</span>
                    </div>
                    <div class="flex justify-between py-1.5 border-b border-slate-50">
                        <span class="text-slate-400">BPJS Kesehatan</span>
                        <span class="font-mono text-slate-700">{{ $employee->bpjs_kes_number ?: '00087654321' }}</span>
                    </div>
                    <div class="flex justify-between py-1.5 border-b border-slate-50">
                        <span class="text-slate-400">Status PTKP Pajak</span>
                        <span class="font-bold text-slate-800">{{ $employee->tax_ptkp_status ?: 'TK/0' }}</span>
                    </div>
                </div>
            </div>

            <!-- Card Kontrak Kerja & Cuti -->
            <div class="bg-white dark:bg-[#1C1C1E] p-6 rounded-3xl border border-slate-200/80 shadow-xs space-y-4">
                <div class="flex items-center space-x-2.5 mb-2">
                    <div class="w-8 h-8 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center font-bold">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">Kontrak & Hak Cuti</h3>
                </div>

                <div class="space-y-2.5 text-xs">
                    <div class="flex justify-between py-1.5 border-b border-slate-50">
                        <span class="text-slate-400">Tipe Perjanjian Kerja</span>
                        <span class="font-bold text-sky-800">{{ $employee->latestContract?->kind ?: 'PKWT (PP 35/2021)' }}</span>
                    </div>
                    <div class="flex justify-between py-1.5 border-b border-slate-50">
                        <span class="text-slate-400">Tanggal Mulai Bekerja</span>
                        <span class="font-bold text-slate-800">{{ $employee->start_date ? $employee->start_date->format('d M Y') : '-' }}</span>
                    </div>
                    <div class="flex justify-between py-1.5 border-b border-slate-50">
                        <span class="text-slate-400">Sisa Kuota Cuti Tahunan</span>
                        <span class="font-semibold text-emerald-600 text-sm">{{ $leaveBalance ? $leaveBalance->balance : 12 }} Hari</span>
                    </div>
                </div>

                <div class="pt-2">
                    <button type="button" @click="showFaceRegisterModal = true; startCamera(true)"
                            class="w-full py-2.5 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition flex items-center justify-center space-x-2 cursor-pointer">
                        <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Update Foto Wajah Biometrik</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: SLIP GAJI MANDIRI (DIGITAL PAYSLIPS)                     -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'payslips'" class="space-y-6">
        <div class="bg-white dark:bg-[#1C1C1E] p-6 rounded-3xl border border-slate-200/80 shadow-xs">
            <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Arsip Slip Gaji Mandiri</h2>
                    <p class="text-xs text-slate-500">Unduh dan cetak rincian take home pay bulanan Anda secara privat.</p>
                </div>
            </div>

            @if($payslips->isEmpty())
                <div class="text-center py-12 bg-slate-50/50 rounded-2xl border border-dashed border-slate-200">
                    <svg class="w-12 h-12 text-slate-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <p class="text-xs font-semibold text-slate-600">Belum ada slip gaji yang diterbitkan untuk akun Anda.</p>
                    <p class="text-[11px] text-slate-400 mt-1">Slip gaji otomatis muncul setelah siklus payroll bulanan disahkan oleh HR.</p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach($payslips as $slip)
                        <div class="p-5 rounded-2xl border border-slate-200/90 hover:border-sky-300 bg-white dark:bg-[#1C1C1E] transition hover:shadow-md flex flex-col justify-between space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold font-mono bg-purple-100 text-purple-800">
                                    Periode {{ $slip->run?->period ?: date('Y-m') }}
                                </span>
                                <span class="text-[11px] font-bold text-emerald-600">LUNAS</span>
                            </div>

                            <div>
                                <div class="text-xs text-slate-400">Take Home Pay (Bersih)</div>
                                <div class="text-xl font-bold font-mono text-slate-900">
                                    Rp {{ number_format((float) $slip->net, 0, ',', '.') }}
                                </div>
                                <div class="text-[11px] text-slate-500 mt-1 flex justify-between">
                                    <span>Gaji Kotor: Rp {{ number_format((float) $slip->gross, 0, ',', '.') }}</span>
                                    <span>Potongan: Rp {{ number_format((float) $slip->deductions, 0, ',', '.') }}</span>
                                </div>
                            </div>

                            <a href="{{ route('hrm.portal.payslips.show', $slip->id) }}" target="_blank"
                               class="w-full py-2 px-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition flex items-center justify-center space-x-2 cursor-pointer" rel="noopener noreferrer">
                                <svg class="w-4 h-4 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                <span>Lihat & Cetak Slip Gaji</span>
                            </a>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: RIWAYAT PRESENSI & AJUKAN IZIN / CUTI / KASBON          -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'history'" class="space-y-6">
        <div class="bg-white dark:bg-[#1C1C1E] p-6 rounded-3xl border border-slate-200/80 shadow-xs space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-2 border-b border-slate-100">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Riwayat Kehadiran & Pengajuan Mandiri</h2>
                    <p class="text-xs text-slate-500">Log presensi 30 hari terakhir dan status permohonan izin, cuti, atau kasbon Anda.</p>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" @click="showCorrectionModal = true"
                            class="px-3 py-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-bold transition flex items-center space-x-1.5 cursor-pointer">
                        <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        <span>Koreksi Absen</span>
                    </button>
                    <button type="button" @click="showLeaveModal = true"
                            class="px-3 py-2 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 text-xs font-bold transition flex items-center space-x-1.5 cursor-pointer">
                        <svg class="w-4 h-4 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <span>Ajukan Cuti</span>
                    </button>
                    <button type="button" @click="showKasbonModal = true"
                            class="px-3 py-2 rounded-xl bg-purple-50 hover:bg-purple-100 text-purple-800 border border-purple-200 text-xs font-bold transition flex items-center space-x-1.5 cursor-pointer">
                        <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Ajukan Kasbon</span>
                    </button>
                </div>
            </div>

            <!-- Bagian 1: Status Pengajuan Terbaru (Cuti & Koreksi) -->
            @if($corrections->isNotEmpty() || $myLeaveRequests->isNotEmpty() || $myCashAdvances->isNotEmpty())
                <div class="space-y-3">
                    <h3 class="text-xs font-bold tracking-normal text-slate-400">Status Permohonan Aktif</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        @foreach($corrections->take(2) as $corr)
                            <div class="p-3.5 rounded-2xl border border-slate-200 bg-slate-50/50 flex flex-col justify-between space-y-2 text-xs">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-800">Koreksi Absen ({{ $corr->correction_date?->format('d/m/Y') }})</span>
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $corr->status === 'APPROVED' ? 'bg-emerald-100 text-emerald-800' : ($corr->status === 'REJECTED' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                                        {{ $corr->status }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500 line-clamp-1">{{ $corr->reason }}</p>
                            </div>
                        @endforeach

                        @foreach($myLeaveRequests->take(2) as $leave)
                            <div class="p-3.5 rounded-2xl border border-slate-200 bg-slate-50/50 flex flex-col justify-between space-y-2 text-xs">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-800">Cuti: {{ $leave->kind }}</span>
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $leave->status === 'APPROVED' ? 'bg-emerald-100 text-emerald-800' : ($leave->status === 'REJECTED' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                                        {{ $leave->status }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500">{{ $leave->from_date?->format('d M') }} s/d {{ $leave->to_date?->format('d M Y') }}</p>
                            </div>
                        @endforeach

                        @foreach($myCashAdvances->take(2) as $advance)
                            <div class="p-3.5 rounded-2xl border border-slate-200 bg-slate-50/50 flex flex-col justify-between space-y-2 text-xs">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-800">Kasbon Rp {{ number_format((float) $advance->amount, 0, ',', '.') }}</span>
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-purple-100 text-purple-800">
                                        {{ $advance->status }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500">Cicilan: {{ $advance->installments }} bln (Sisa: Rp {{ number_format((float) $advance->balance, 0, ',', '.') }})</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Bagian 2: Log Presensi 30 Hari Terakhir -->
            <div class="space-y-3">
                <h3 class="text-xs font-bold tracking-normal text-slate-400">Log Presensi 30 Hari Terakhir</h3>
                <div class="overflow-x-auto rounded-2xl border border-slate-200/80">
                    <table class="w-full text-left text-xs text-slate-600">
                        <thead class="bg-slate-50 text-slate-500 font-bold text-[11px] tracking-normal border-b border-slate-200/80">
                            <tr>
                                <th class="px-4 py-3">Waktu & Tanggal</th>
                                <th class="px-4 py-3">Tipe</th>
                                <th class="px-4 py-3">Lokasi Titik Geofence</th>
                                <th class="px-4 py-3">Jarak</th>
                                <th class="px-4 py-3">Skor Wajah</th>
                                <th class="px-4 py-3">Status Radius</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($recentAttendances as $log)
                                <tr class="hover:bg-slate-50/70 transition">
                                    <td class="px-4 py-3 font-mono font-medium text-slate-800">
                                        {{ $log->at?->format('d M Y, H:i') }} WIB
                                    </td>
                                    <td class="px-4 py-3 font-bold">
                                        @if($log->kind === 'CLOCK_IN')
                                            <span class="text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded text-[11px]">MASUK</span>
                                        @else
                                            <span class="text-sky-700 bg-sky-100 px-2 py-0.5 rounded text-[11px]">PULANG</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-slate-700">
                                        {{ $log->location?->name ?? 'Titik Lapangan Bebas' }}
                                    </td>
                                    <td class="px-4 py-3 font-mono">
                                        {{ $log->distance_m ?? 0 }} m
                                    </td>
                                    <td class="px-4 py-3 font-mono font-bold">
                                        @if(is_null($log->face_match))
                                            <span class="px-2 py-0.5 rounded text-[11px] bg-slate-100 text-slate-500">N/A</span>
                                        @elseif($log->face_match >= \App\Services\Hrm\FaceVerificationService::DEFAULT_MATCH_THRESHOLD)
                                            <span class="px-2 py-0.5 rounded text-[11px] bg-emerald-100 text-emerald-700">{{ $log->face_match_percentage }}</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded text-[11px] bg-rose-100 text-rose-700">{{ $log->face_match_percentage }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 font-bold">
                                        @if($log->is_geofenced)
                                            <span class="text-emerald-600 flex items-center space-x-1">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                <span>Sesuai Radius</span>
                                            </span>
                                        @else
                                            <span class="text-amber-600 flex items-center space-x-1">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                                <span>Luar Geofence</span>
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-8 text-center text-slate-400">
                                        Belum ada catatan presensi dalam 30 hari terakhir.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 1: AJUKAN KOREKSI PRESENSI                               -->
    <!-- ============================================================== -->
    <div x-show="showCorrectionModal" x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="showCorrectionModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] sm:max-w-[94vw] lg:max-w-3xl w-full p-5 sm:p-6 pb-24 sm:pb-6 shadow-2xl border border-slate-200 dark:border-zinc-800 space-y-4 max-h-[96vh] sm:max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-zinc-800">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Form Pengajuan Koreksi Presensi</h3>
                <button type="button" @click="showCorrectionModal = false" aria-label="Tutup modal koreksi presensi" class="text-slate-400 hover:text-slate-600 dark:hover:text-zinc-300 p-1 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('hrm.portal.corrections.store') }}" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tanggal yang Ingin Dikoreksi</label>
                    <input type="date" name="correction_date" value="{{ date('Y-m-d') }}" required
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-sky-500/20">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Usulan Jam Masuk</label>
                        <input type="time" name="proposed_clock_in" value="08:00"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-sky-500/20">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Usulan Jam Pulang</label>
                        <input type="time" name="proposed_clock_out" value="17:00"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-sky-500/20">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Alasan Koreksi Presensi</label>
                    <textarea name="reason" rows="3" required placeholder="Contoh: Terjadi kendala sinyal GPS saat tugas lapangan di TPS Tanjung Priok..."
                              class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-sky-500/20"></textarea>
                </div>

                <div class="flex justify-end space-x-2 pt-2">
                    <button type="button" @click="showCorrectionModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold shadow-sm cursor-pointer">
                        Kirim Permohonan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 2: AJUKAN CUTI MANDIRI                                   -->
    <!-- ============================================================== -->
    <div x-show="showLeaveModal" x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="showLeaveModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] sm:max-w-[94vw] lg:max-w-3xl w-full p-5 sm:p-6 pb-24 sm:pb-6 shadow-2xl border border-slate-200 dark:border-zinc-800 space-y-4 max-h-[96vh] sm:max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-zinc-800">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Form Pengajuan Permohonan Cuti</h3>
                    <p class="text-xs text-slate-500 dark:text-zinc-400">Sisa Kuota Cuti Tahunan Anda: <span class="font-bold text-emerald-600 dark:text-emerald-400">{{ $leaveBalance ? $leaveBalance->balance : 12 }} Hari</span></p>
                </div>
                <button type="button" @click="showLeaveModal = false" aria-label="Tutup modal permohonan cuti" class="text-slate-400 hover:text-slate-600 dark:hover:text-zinc-300 p-1 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('hrm.portal.leaves.store') }}" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Jenis Cuti</label>
                    <select name="kind" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-sky-500/20">
                        <option value="TAHUNAN">Cuti Tahunan (Potong Saldo Kuota)</option>
                        <option value="SAKIT">Izin Sakit (Wajib Surat Dokter)</option>
                        <option value="MELAHIRKAN">Cuti Melahirkan / Bersalin</option>
                        <option value="IZIN_KELUARGA">Izin Khusus / Keluarga Berduka / Menikah</option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Mulai Tanggal</label>
                        <input type="date" name="from_date" value="{{ date('Y-m-d') }}" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-sky-500/20">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Sampai Tanggal</label>
                        <input type="date" name="to_date" value="{{ date('Y-m-d') }}" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-sky-500/20">
                    </div>
                </div>

                <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-700/50 text-[11px] text-amber-800 dark:text-amber-200 leading-relaxed flex items-start gap-2">
                    <i data-lucide="lightbulb" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" aria-hidden="true"></i>
                    <span><strong>Otomasi Operasional:</strong> Apabila Anda bertindak sebagai PIC pada order pengiriman aktif, sistem GENIE secara otomatis mengalihkan tugas pengawasan ke PIC cadangan selama masa cuti.</span>
                </div>

                <div class="flex justify-end space-x-2 pt-2">
                    <button type="button" @click="showLeaveModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-sm cursor-pointer">
                        Ajukan Cuti
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 3: AJUKAN KASBON MANDIRI                                 -->
    <!-- ============================================================== -->
    <div x-show="showKasbonModal" x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="showKasbonModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] sm:max-w-[94vw] lg:max-w-3xl w-full p-5 sm:p-6 pb-24 sm:pb-6 shadow-2xl border border-slate-200 dark:border-zinc-800 space-y-4 max-h-[96vh] sm:max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-zinc-800">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Form Pengajuan Kasbon Mandiri</h3>
                    <p class="text-xs text-slate-500 dark:text-zinc-400">Pinjaman darurat karyawan dipotong otomatis dari slip gaji bulanan.</p>
                </div>
                <button type="button" @click="showKasbonModal = false" aria-label="Tutup modal pengajuan kasbon" class="text-slate-400 hover:text-slate-600 dark:hover:text-zinc-300 p-1 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('hrm.portal.cash-advances.store') }}" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nominal Pinjaman (Rp)</label>
                    <input type="number" name="amount" min="100000" step="any" placeholder="Contoh: 1500000" required
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-sky-500/20 font-mono font-bold">
                    <p class="text-[11px] text-slate-400 mt-1">Minimal pengajuan Rp 100.000.</p>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Skema Tenor Cicilan Potong Gaji</label>
                    <select name="installments" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-sky-500/20">
                        <option value="1">1 Bulan (Lunas pada payroll bulan berikutnya)</option>
                        <option value="2">2 Bulan Cicilan</option>
                        <option value="3" selected>3 Bulan Cicilan</option>
                        <option value="6">6 Bulan Cicilan</option>
                        <option value="12">12 Bulan Cicilan</option>
                    </select>
                </div>

                <div class="flex justify-end space-x-2 pt-2">
                    <button type="button" @click="showKasbonModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-bold shadow-sm cursor-pointer">
                        Kirim Pengajuan Kasbon
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 4: REGISTRASI WAJAH BIOMETRIK UU PDP                     -->
    <!-- ============================================================== -->
    <div x-show="showFaceRegisterModal" x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="showFaceRegisterModal = false; stopCamera()" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] sm:max-w-[94vw] md:max-w-xl w-full p-5 sm:p-6 pb-24 sm:pb-6 shadow-2xl border border-slate-200 dark:border-zinc-800 space-y-4 max-h-[96vh] sm:max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-zinc-800">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Registrasi Biometrik Wajah UU PDP</h3>
                <button type="button" @click="showFaceRegisterModal = false; stopCamera()" aria-label="Tutup modal registrasi wajah" class="text-slate-400 hover:text-slate-600 dark:hover:text-zinc-300 p-1 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <p class="text-xs text-slate-500 leading-relaxed">
                Sesuai ketentuan <span class="font-bold text-slate-700">UU Pelindungan Data Pribadi No. 27/2022</span>, data biometrik wajah hanya digunakan secara eksklusif untuk verifikasi absensi kehadiran karyawan PT Agung Trans Logistics.
            </p>

            <form method="POST" action="{{ route('hrm.portal.face-register') }}" class="space-y-4 text-xs">
                @csrf
                <input type="hidden" name="face_photo" :value="registerPhoto">
                <input type="hidden" name="face_descriptor" :value="registerDescriptor">
                <input type="hidden" name="return_tab" value="attendance">

                <div class="rounded-2xl border border-slate-200 bg-slate-900 text-white p-3.5 space-y-3">
                    <div class="relative w-full camera-viewport min-h-[300px] sm:min-h-[360px] max-h-[440px] bg-slate-950 rounded-2xl overflow-hidden flex items-center justify-center border border-slate-800">
                        <template x-if="cameraActive && cameraMode === 'register'">
                            <video id="portalVideoReg" class="w-full h-full object-cover camera-mirror" playsinline autoplay muted></video>
                        </template>
                        <template x-if="registerPhoto">
                            <img :src="registerPhoto" class="w-full h-full object-cover rounded-2xl" alt="Captured Face" />
                        </template>
                        <template x-if="!(cameraActive && cameraMode === 'register') && !registerPhoto">
                            <div class="text-center p-6 space-y-3">
                                <p class="text-xs text-slate-400">Kamera mirror siap memindai wajah Anda.</p>
                                <button type="button" @click="startCamera(true)"
                                        class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-xs font-bold cursor-pointer">
                                    Aktifkan Kamera
                                </button>
                            </div>
                        </template>

                        <!-- Oval Face Guide Overlay -->
                        <template x-if="cameraActive && cameraMode === 'register'">
                            <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                                <svg viewBox="0 0 240 180" class="w-full h-full face-guide-pulse" preserveAspectRatio="xMidYMid meet">
                                    <ellipse cx="120" cy="88" rx="54" ry="70" fill="none"
                                             :stroke="faceAligned && livenessPassed ? '#34d399' : (faceDetected ? '#38bdf8' : '#fbbf24')"
                                             stroke-width="2.5" stroke-dasharray="6 4" />
                                </svg>
                            </div>
                        </template>

                        <!-- Top-Left AI Mode Chip -->
                        <template x-if="cameraActive && cameraMode === 'register'">
                            <div class="pointer-events-none absolute top-2.5 left-2.5 px-2.5 py-1 rounded-full text-[10px] font-bold backdrop-blur-md bg-slate-900/75 border border-white/10 text-slate-200 flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full"
                                      :class="aiModelState === 'ready' ? 'bg-emerald-400' : (aiModelState === 'loading' ? 'bg-sky-400 animate-pulse' : 'bg-amber-400')"></span>
                                <span x-text="aiModelState === 'ready' ? 'AI 128-D Aktif (Mirror)' : (aiModelState === 'loading' ? 'Memuat AI...' : 'Mode Kamera Standar')"></span>
                            </div>
                        </template>

                        <!-- Quality Badge on Captured Face -->
                        <template x-if="registerPhoto && registerFaceReady">
                            <div class="absolute bottom-2.5 inset-x-2.5 px-3 py-1.5 rounded-xl backdrop-blur-md bg-emerald-950/85 border border-emerald-400/40 text-emerald-200 text-[11px] font-bold flex items-center justify-between">
                                <span>Template Biometrik Siap Disimpan</span>
                                <span class="font-mono" x-text="registerQualityScore ? 'Kualitas: ' + registerQualityScore + '%' : 'OK'"></span>
                            </div>
                        </template>
                    </div>

                    <div class="flex flex-wrap justify-between items-center gap-2 text-xs">
                        <span class="text-slate-300 flex-1 min-w-[180px]" x-text="livenessStatusText">Arahkan wajah tegak lurus</span>
                        <div class="flex items-center gap-2">
                            <template x-if="cameraActive && cameraMode === 'register'">
                                <button type="button" @click="snapRegisterPhoto()"
                                        :disabled="registerExtracting"
                                        class="px-3.5 py-2 rounded-xl bg-sky-500 hover:bg-sky-400 disabled:opacity-50 text-slate-950 font-bold transition cursor-pointer">
                                    <span x-text="registerExtracting ? 'Memindai...' : 'Ambil Foto Wajah'"></span>
                                </button>
                            </template>
                            <template x-if="registerPhoto">
                                <button type="button" @click="startCamera(true)"
                                        class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-semibold cursor-pointer">
                                    Foto Ulang
                                </button>
                            </template>
                        </div>
                    </div>

                    <canvas id="portalCanvasReg" class="hidden"></canvas>
                </div>

                <div class="flex items-start space-x-2.5">
                    <input type="checkbox" id="consent_agreed" name="consent_agreed" value="1" required
                           :checked="hasValidConsent"
                           class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                    <label for="consent_agreed" class="text-[11px] text-slate-600 leading-relaxed">
                        Saya secara sadar menyetujui pemrosesan data biometrik wajah saya untuk keperluan verifikasi kehadiran di lingkungan kerja GENIE ERP.
                    </label>
                </div>

                <div class="flex justify-end space-x-2 pt-2">
                    <button type="button" @click="showFaceRegisterModal = false; stopCamera()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" :disabled="!registerPhoto || registerExtracting || (aiModelState === 'ready' && !registerFaceReady)"
                            class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-sm disabled:opacity-50 cursor-pointer">
                        Simpan Biometrik
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script defer src="https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.14/dist/face-api.min.js" crossorigin="anonymous"></script>
@endpush
