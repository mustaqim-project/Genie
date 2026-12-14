<!DOCTYPE html>
<html lang="id" class="h-full" x-data="portalTrackApp()" :class="{ 'dark': darkMode }">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Pelacakan Proyek {{ $shipment->project_no }} - {{ $client->nama_perusahaan ?? $client->name ?? 'Portal Klien' }}</title>

    @php
        $structuredDraft = $structuredDraft ?? \App\Http\Controllers\DocumentReviewController::buildStructuredDraft($shipment);
        $portalReviewToken = $shipment->portal_token ?? 'preview';
        $ps = $portalSummary ?? [];
        $isExport = (bool) ($ps['is_export'] ?? $shipment->is_export);
        $docKind = $ps['doc_kind'] ?? ($isExport ? 'PEB' : 'PIB');
        $bcLabel = $ps['bc_label'] ?? ($isExport ? 'EKSPOR BC 3.0' : 'IMPOR BC 2.0');
        $channel = (string) ($ps['channel'] ?? '');
        $cleanStatus = (string) ($ps['clean_status'] ?? str_replace('_', ' ', (string) $shipment->status_tahap));
        $reviewStatus = $shipment->doc_review_status ?? 'PENDING';
        $phases = $ps['phases'] ?? [];
        $billingCode = $ps['billing_code'] ?? null;
        $totalBilling = (float) ($ps['total_billing'] ?? 0);
        $isBillingOfficial = (bool) ($ps['is_billing_official'] ?? false);
        $billingDueDate = $ps['billing_due_date'] ?? null;
        $isBillingPaid = (bool) ($ps['is_billing_paid'] ?? $shipment->isBillingPaid());
        $galleryPhotos = $ps['gallery_photos'] ?? [];
        $timelineEvents = $ps['timeline_events'] ?? [];
        $documentsList = $ps['documents_list'] ?? [];
        $invoiceTotals = $ps['invoice_totals'] ?? ['count' => ($clientInvoices ?? collect())->count(), 'invoiced' => 0, 'paid' => 0, 'outstanding' => 0];
        $etaInfo = $ps['eta_info'] ?? $shipment->eta_status_info;
        $waNumber = $ps['support_whatsapp_number'] ?? \App\Http\Controllers\ClientPortalController::resolveSupportWhatsappNumber();
    @endphp

    <script>
        window.portalTrackApp = function () {
            const hash = window.location.hash;
            const params = new URLSearchParams(window.location.search);
            let initialTab = @json(($shipment->doc_review_sent_at !== null && ($shipment->doc_review_status ?? 'PENDING') !== 'APPROVED') ? 'review' : 'tracking');
            if (params.get('tab') === 'review' || hash === '#pib-review') initialTab = 'review';
            else if (params.get('tab') === 'documents' || hash === '#do-payment' || hash === '#billing-bpn') initialTab = 'documents';

            return {
                darkMode: localStorage.getItem('genie-portal-theme') === 'dark' || (!('genie-portal-theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches),
                copiedText: null,
                activeTab: initialTab,
                galleryPhotos: @json($galleryPhotos, JSON_UNESCAPED_SLASHES),
                photoModalOpen: false,
                activePhotoIndex: 0,
                touchStartX: 0,
                init() {
                    if (hash === '#billing-bpn' || hash === '#do-payment' || hash === '#pib-review') {
                        this.$nextTick(() => {
                            const target = document.querySelector(hash);
                            if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        });
                    }
                    window.addEventListener('keydown', (e) => {
                        if (!this.photoModalOpen) return;
                        if (e.key === 'Escape') this.closePhotoModal();
                        else if (e.key === 'ArrowRight') this.nextPhoto();
                        else if (e.key === 'ArrowLeft') this.prevPhoto();
                    });
                },
                get currentPhoto() {
                    if (!this.galleryPhotos || this.galleryPhotos.length === 0) return null;
                    return this.galleryPhotos[this.activePhotoIndex] || this.galleryPhotos[0];
                },
                openPhotoModal(index = 0) {
                    if (!this.galleryPhotos || this.galleryPhotos.length === 0) return;
                    this.activePhotoIndex = Math.max(0, Math.min(index, this.galleryPhotos.length - 1));
                    this.photoModalOpen = true;
                    this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
                },
                closePhotoModal() {
                    this.photoModalOpen = false;
                },
                nextPhoto() {
                    if (!this.galleryPhotos || this.galleryPhotos.length <= 1) return;
                    this.activePhotoIndex = (this.activePhotoIndex + 1) % this.galleryPhotos.length;
                },
                prevPhoto() {
                    if (!this.galleryPhotos || this.galleryPhotos.length <= 1) return;
                    this.activePhotoIndex = (this.activePhotoIndex - 1 + this.galleryPhotos.length) % this.galleryPhotos.length;
                },
                onTouchStart(e) {
                    if (e.changedTouches && e.changedTouches.length > 0) {
                        this.touchStartX = e.changedTouches[0].clientX;
                    }
                },
                onTouchEnd(e) {
                    if (!e.changedTouches || e.changedTouches.length === 0) return;
                    const dx = e.changedTouches[0].clientX - this.touchStartX;
                    if (Math.abs(dx) > 40) {
                        if (dx < 0) this.nextPhoto();
                        else this.prevPhoto();
                    }
                },
                copyToClipboard(text, label) {
                    if (!text) return;
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(text);
                    }
                    this.copiedText = label;
                    setTimeout(() => { if (this.copiedText === label) this.copiedText = null; }, 2500);
                },
                toggleTheme() {
                    this.darkMode = !this.darkMode;
                    localStorage.setItem('genie-portal-theme', this.darkMode ? 'dark' : 'light');
                    document.documentElement.classList.toggle('dark', this.darkMode);
                }
            };
        };
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <script src="https://cdn.jsdelivr.net/npm/lucide@0.475.0/dist/umd/lucide.min.js" integrity="sha384-prOTt12iGU6/k2uoXJ3az4BWS2qoxykgxJb6pjfmRK7MYOMnMe7bWWBMPZqxwVks" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js" integrity="sha384-X9kJyAubVxnP0hcA+AMMs21U445qsnqhnUF8EBlEpP3a42Kh/JwWjlv2ZcvGfphb" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "SF Pro Display", "Inter", sans-serif;
            background-color: #F2F2F7;
        }
        .dark body {
            background-color: #0E0E10;
        }
        .font-mono {
            font-family: "JetBrains Mono", "SF Mono", monospace;
        }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        [x-cloak] { display: none !important; }
    </style>
    <script defer src="{{ asset('js/genie-searchable-select.js') }}?v={{ @filemtime(public_path('js/genie-searchable-select.js')) }}"></script>
</head>
<body class="min-h-screen flex flex-col text-slate-800 dark:text-slate-100 transition-colors duration-200">

    <!-- 1. STICKY FULL-WIDTH HEADER -->
    <header class="sticky top-0 z-30 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.06] dark:border-white/[0.08]">
        <div class="max-w-[1920px] w-full mx-auto px-4 sm:px-6 lg:px-8 h-14 sm:h-16 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-[11px] bg-[#0284c7] flex items-center justify-center text-white font-semibold shrink-0">
                    <i data-lucide="{{ !empty($ps['is_air_freight']) ? 'plane' : 'ship' }}" class="w-4 h-4 text-white"></i>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5 leading-none">
                        <span class="text-[12px] font-semibold text-[#0284c7] dark:text-[#0A84FF] truncate">{{ $client->nama_perusahaan ?? $client->name ?? 'Portal Pelacakan Kargo' }}</span>
                    </div>
                    <div class="text-[11px] text-slate-400 font-medium truncate mt-0.5 hidden sm:block">{{ $ps['company_name'] ?? 'PT Agung Trans Solusindo' }} · Forwarding &amp; Customs</div>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                @if($shipment->portal_expires_at)
                <div x-data="{
                    expiresAt: new Date('{{ $shipment->portal_expires_at->toIso8601String() }}').getTime(),
                    timeRemaining: '',
                    updateTimer() {
                        const diff = this.expiresAt - Date.now();
                        if (diff <= 0) { this.timeRemaining = 'Kedaluwarsa'; return; }
                        const days = Math.floor(diff / 86400000);
                        const hours = Math.floor((diff % 86400000) / 3600000);
                        const mins = Math.floor((diff % 3600000) / 60000);
                        this.timeRemaining = days > 0 ? `${days}h ${hours}j` : `${hours}j ${mins}m`;
                    }
                }" x-init="updateTimer(); setInterval(() => updateTimer(), 30000);">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#34C759]/12 text-[#248A3D] dark:text-[#32D74B] text-[11px] font-mono font-medium border border-[#34C759]/20">
                        <span class="w-2 h-2 rounded-full bg-[#34C759]"></span>
                        <span class="hidden sm:inline">Tautan Aktif ·</span>
                        <span class="sm:hidden">Aktif:</span>
                        <strong x-text="timeRemaining" class="font-bold">...</strong>
                    </span>
                </div>
                @else
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#34C759]/12 text-[#248A3D] dark:text-[#32D74B] text-[11px] font-mono font-medium border border-[#34C759]/20">
                    <span class="w-2 h-2 rounded-full bg-[#34C759]"></span>
                    <span>Tautan Aktif</span>
                </span>
                @endif

                <button type="button"
                        @click="copyToClipboard(window.location.href, 'link')"
                        class="w-11 h-11 rounded-xl bg-black/[0.04] dark:bg-white/[0.06] text-slate-600 dark:text-slate-300 hover:bg-black/[0.08] dark:hover:bg-white/[0.1] flex items-center justify-center transition-colors relative cursor-pointer"
                        title="Salin Tautan Halaman"
                        aria-label="Salin Tautan Halaman">
                    <i data-lucide="share-2" class="w-4 h-4 shrink-0"></i>
                    <span x-show="copiedText === 'link'" x-cloak class="absolute -bottom-8 right-0 text-[11px] bg-slate-900 text-white px-2 py-0.5 rounded shadow whitespace-nowrap">Tersalin!</span>
                </button>

                <button type="button"
                        @click="toggleTheme()"
                        class="w-11 h-11 rounded-xl bg-black/[0.04] dark:bg-white/[0.06] text-slate-600 dark:text-slate-300 hover:bg-black/[0.08] dark:hover:bg-white/[0.1] flex items-center justify-center transition-colors cursor-pointer"
                        title="Ganti Tema"
                        aria-label="Ganti Tema Gelap atau Terang">
                    <i data-lucide="moon" x-show="!darkMode" class="w-4 h-4 text-slate-700" aria-hidden="true"></i>
                    <i data-lucide="sun" x-show="darkMode" x-cloak class="w-4 h-4 text-[#FF9F0A]" aria-hidden="true"></i>
                </button>
            </div>
        </div>
    </header>

    <!-- 2. FULL-WIDTH WORKSPACE CONTENT -->
    <main class="flex-1 max-w-[1920px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-5 space-y-5">

        @if(session('success'))
        <div class="p-3.5 rounded-2xl bg-[#34C759]/12 border border-[#34C759]/25 text-[#248A3D] dark:text-[#32D74B] text-xs font-medium flex items-center gap-2.5">
            <i data-lucide="check-circle" class="w-4 h-4 shrink-0"></i>
            <span>{{ session('success') }}</span>
        </div>
        @endif

        @if(session('error'))
        <div class="p-3.5 rounded-2xl bg-[#FF3B30]/12 border border-[#FF3B30]/25 text-[#C41E17] dark:text-[#FF453A] text-xs font-medium flex items-center gap-2.5">
            <i data-lucide="alert-triangle" class="w-4 h-4 shrink-0"></i>
            <span>{{ session('error') }}</span>
        </div>
        @endif

        <!-- COMPACT PROJECT SUMMARY STRIP -->
        <section class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 sm:p-5 space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white tracking-tight font-mono">{{ $shipment->project_no }}</h1>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold font-mono {{ $isExport ? 'bg-[#FF9500]/15 text-[#B25E00] dark:text-[#FF9F0A]' : 'bg-[#0284c7]/15 text-[#0284c7] dark:text-[#0A84FF]' }}">
                            {{ $bcLabel }}
                        </span>
                        @if($channel !== '')
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $channel === 'HIJAU' ? 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#32D74B]' : ($channel === 'KUNING' ? 'bg-[#FF9500]/15 text-[#B25E00] dark:text-[#FF9F0A]' : 'bg-[#FF3B30]/15 text-[#C41E17] dark:text-[#FF453A]') }}">
                            <span class="w-2 h-2 rounded-full {{ $channel === 'HIJAU' ? 'bg-[#34C759]' : ($channel === 'KUNING' ? 'bg-[#FF9500]' : 'bg-[#FF3B30]') }}"></span>
                            JALUR {{ $channel }}
                        </span>
                        @endif
                        <span class="px-2.5 py-0.5 rounded-full bg-slate-100 dark:bg-white/[0.08] text-slate-700 dark:text-slate-200 text-[11px] font-semibold">
                            {{ $cleanStatus }}
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500 dark:text-slate-400 mt-1.5">
                        <span>{{ !empty($ps['is_air_freight']) ? 'AWB' : 'B/L' }}: <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ $shipment->nomor_bl_awb ?: '-' }}</strong></span>
                        <span>·</span>
                        <span>No. Aju: <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ ($ps['nomor_aju'] ?? null) ?: 'Belum Terbit' }}</strong></span>
                        @if(!empty($ps['nomor_daftar']))
                        <span>·</span>
                        <span>Nopen: <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ $ps['nomor_daftar'] }}{{ !empty($ps['tanggal_daftar']) ? ' (' . $ps['tanggal_daftar'] . ')' : '' }}</strong></span>
                        @endif
                        @if(!empty($ps['nomor_sppb_npe']))
                        <span>·</span>
                        <span>{{ $isExport ? 'NPE' : 'SPPB' }}: <strong class="text-emerald-700 dark:text-emerald-400 font-mono">{{ $ps['nomor_sppb_npe'] }}</strong></span>
                        @endif
                        <span>·</span>
                        <span>Rute: <strong class="text-slate-800 dark:text-slate-200">{{ ($ps['pelabuhan_muat'] ?? '') !== '' ? $ps['pelabuhan_muat'] : '-' }} → {{ ($ps['pelabuhan_bongkar'] ?? '') !== '' ? $ps['pelabuhan_bongkar'] : '-' }}</strong></span>
                        @if($shipment->actual_arrival_date)
                        <span>·</span>
                        <span>ATA: <strong class="text-emerald-700 dark:text-emerald-400 font-mono">{{ $shipment->actual_arrival_date->format('d/m/Y H:i') }}</strong></span>
                        @elseif($isExport && $shipment->etd_date)
                        <span>·</span>
                        <span>ETD: <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ $shipment->etd_date->format('d/m/Y') }}</strong></span>
                        @elseif($shipment->eta_date)
                        <span>·</span>
                        <span>ETA: <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ $shipment->eta_date->format('d/m/Y') }}</strong></span>
                        @endif
                    </div>
                </div>

                <!-- Segmented Navigation Tabs -->
                <div class="inline-flex p-1 rounded-xl bg-slate-100 dark:bg-white/[0.06] border border-black/[0.05] dark:border-white/[0.08] overflow-x-auto no-scrollbar shrink-0">
                    <button type="button"
                            @click="activeTab = 'tracking'"
                            :class="activeTab === 'tracking' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white border border-black/[0.06] dark:border-white/[0.08] font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-medium'"
                            class="px-3.5 min-h-[38px] rounded-lg text-xs whitespace-nowrap transition-colors cursor-pointer inline-flex items-center gap-1.5">
                        <i data-lucide="route" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Pelacakan &amp; Rute</span>
                    </button>
                    <button type="button"
                            @click="activeTab = 'review'"
                            :class="activeTab === 'review' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF] border border-black/[0.06] dark:border-white/[0.08] font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-medium'"
                            class="px-3.5 min-h-[38px] rounded-lg text-xs whitespace-nowrap transition-colors cursor-pointer inline-flex items-center gap-1.5">
                        <i data-lucide="file-text" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Review Draft {{ $docKind }}</span>
                        @if($reviewStatus !== 'APPROVED')
                            <span class="w-2 h-2 rounded-full {{ $reviewStatus === 'CHANGES_REQUESTED' ? 'bg-amber-500' : 'bg-[#0284c7]' }}"></span>
                        @endif
                    </button>
                    <button type="button"
                            @click="activeTab = 'documents'"
                            :class="activeTab === 'documents' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white border border-black/[0.06] dark:border-white/[0.08] font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-medium'"
                            class="px-3.5 min-h-[38px] rounded-lg text-xs whitespace-nowrap transition-colors cursor-pointer inline-flex items-center gap-1.5">
                        <i data-lucide="receipt" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Dokumen &amp; Tagihan</span>
                        @if(($invoiceTotals['count'] ?? 0) > 0)
                            <span class="px-1.5 py-0.5 rounded-full bg-slate-200 dark:bg-white/15 text-[11px] font-mono">{{ $invoiceTotals['count'] }}</span>
                        @endif
                    </button>
                </div>
            </div>

            @if(!empty($shipment->catatan))
            <div class="pt-3 border-t border-black/[0.05] dark:border-white/[0.06] flex items-start gap-2.5 text-xs">
                <span class="px-2 py-0.5 rounded bg-[#0284c7]/10 text-[#0284c7] dark:text-[#0A84FF] font-bold text-[11px] tracking-normal shrink-0 mt-0.5">Update</span>
                <p class="text-slate-700 dark:text-slate-300 leading-relaxed min-w-0">{{ $shipment->catatan }}</p>
            </div>
            @endif
        </section>

        <!-- TAB 1: PELACAKAN & RUTE -->
        <div x-show="activeTab === 'tracking'" class="space-y-5">
            <!-- Unified Seamless Metric Strip (Real Consolidated Metrics) -->
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
                <!-- Metric 1: Kontainer / Muatan -->
                <div class="p-4">
                    <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">{{ !empty($ps['is_air_freight']) ? 'Moda Udara (AWB)' : 'Kontainer / Muatan' }}</div>
                    <div class="text-base font-bold text-slate-900 dark:text-white font-mono mt-0.5 tabular-nums">
                        @if((int) ($ps['total_kontainer'] ?? 0) > 0)
                            {{ (int) $ps['total_kontainer'] }} x Kontainer
                        @elseif(!empty($ps['is_air_freight']))
                            Air Cargo
                        @else
                            LCL / Non-Kontainer
                        @endif
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono truncate mt-0.5" title="{{ $ps['nomor_kontainer'] ?? '' }}">
                        {{ ($ps['nomor_kontainer'] ?? '') !== '' ? $ps['nomor_kontainer'] : ((int) ($ps['total_kontainer'] ?? 0) > 0 ? 'Nomor kontainer menyusul' : 'Sesuai Packing List') }}
                    </div>
                </div>

                <!-- Metric 2: Berat & Kemasan -->
                <div class="p-4">
                    <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Berat &amp; Kemasan</div>
                    <div class="text-base font-bold text-slate-900 dark:text-white font-mono mt-0.5 tabular-nums">
                        {{ number_format((float) ($ps['total_netto'] ?? 0), 2, ',', '.') }} kg
                        <span class="text-[11px] font-normal text-slate-500 dark:text-slate-400">Netto</span>
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate mt-0.5">
                        {{ number_format((int) ($ps['total_kemasan'] ?? 0), 0, ',', '.') }} {{ $ps['jenis_kemasan'] ?? 'PKG' }} · Bruto {{ number_format((float) ($ps['total_bruto'] ?? 0), 2, ',', '.') }} kg
                    </div>
                </div>

                <!-- Metric 3: Nilai Pabean / Ekspor -->
                <div class="p-4">
                    <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">{{ $isExport ? 'Nilai Ekspor (FOB)' : 'Nilai Pabean (CIF)' }}</div>
                    <div class="text-base font-bold text-slate-900 dark:text-white font-mono mt-0.5 tabular-nums">
                        {{ $ps['kode_valuta'] ?? 'USD' }} {{ number_format((float) ($ps['total_nilai_valuta'] ?? 0), 2, ',', '.') }}
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono truncate mt-0.5 tabular-nums">
                        @if((float) ($ps['total_nilai_idr'] ?? 0) > 0)
                            Rp {{ number_format((float) $ps['total_nilai_idr'], 0, ',', '.') }}
                        @else
                            Menunggu Kurs NDPBM
                        @endif
                    </div>
                </div>

                <!-- Metric 4: Free Time (Impor) atau Jadwal Keberangkatan / ETD (Ekspor) -->
                <div class="p-4">
                    @if($isExport)
                        <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Jadwal Kapal (ETD) &amp; CY</div>
                        <div class="text-base font-bold text-slate-900 dark:text-white font-mono mt-0.5 tabular-nums">
                            {{ $shipment->etd_date ? $shipment->etd_date->format('d/m/Y') : ($shipment->eta_date ? $shipment->eta_date->format('d/m/Y') : 'Belum Dijadwalkan') }}
                        </div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono truncate mt-0.5">
                            TPS/CY: {{ ($ps['tps_location'] ?? '') !== '' ? $ps['tps_location'] : '-' }}
                        </div>
                    @else
                        <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Free Time Kontainer</div>
                        <div class="text-base font-bold text-slate-900 dark:text-white font-mono mt-0.5 tabular-nums">
                            @if(!empty($ps['free_time_days']))
                                {{ (int) $ps['free_time_days'] }} Hari Bebas
                            @else
                                Belum Diatur
                            @endif
                        </div>
                        <div class="text-[11px] font-mono truncate mt-0.5 {{ isset($ps['days_left_free_time']) && $ps['days_left_free_time'] !== null && $ps['days_left_free_time'] <= 2 ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-500 dark:text-slate-400' }}">
                            @if(!empty($ps['free_time_expired_at']))
                                Batas: {{ $ps['free_time_expired_at']->format('d/m/Y') }}
                                @if($ps['days_left_free_time'] !== null)
                                    ({{ $ps['days_left_free_time'] < 0 ? 'Lewat ' . abs($ps['days_left_free_time']) . 'h' : 'Sisa ' . $ps['days_left_free_time'] . 'h' }})
                                @endif
                            @else
                                Batas: Belum ditetapkan
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            <!-- Quiet 6-Phase Stepper + Voyage & Armada Details -->
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6 space-y-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Tahapan Perjalanan Kargo ({{ $isExport ? 'Alur Ekspor BC 3.0' : 'Alur Impor BC 2.0' }})</h2>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Status terkini: <strong class="text-slate-800 dark:text-slate-200">{{ $cleanStatus }}</strong></p>
                    </div>
                    <span class="text-[11px] font-bold font-mono px-2.5 py-1 rounded-lg bg-[#0284c7]/10 text-[#0284c7] dark:text-[#0A84FF]">Fase {{ min(6, $activePhase + 1) }} / 6</span>
                </div>

                <!-- 6-Phase Stepper -->
                <div class="flex gap-4 overflow-x-auto snap-x snap-mandatory no-scrollbar pb-1 lg:grid lg:grid-cols-6 lg:overflow-visible">
                    @foreach($phases as $pIdx => $phase)
                        @php
                            $isDone = $pIdx < $activePhase || ($activePhase >= 5 && $shipment->stage_index >= 11);
                            $isCurrent = !$isDone && $pIdx === $activePhase;
                        @endphp
                        <div class="snap-start shrink-0 w-[200px] lg:w-auto space-y-2 {{ !$isDone && !$isCurrent ? 'opacity-50' : '' }}">
                            <div class="flex items-center gap-2">
                                <span class="w-6 h-6 rounded-full flex items-center justify-center text-[11px] font-bold font-mono shrink-0 {{ $isCurrent ? 'bg-[#0284c7] text-white ring-4 ring-[#0284c7]/15' : ($isDone ? 'bg-[#34C759] text-white' : 'bg-slate-100 dark:bg-white/10 text-slate-500') }}">
                                    @if($isDone)
                                        <i data-lucide="check" class="w-3.5 h-3.5"></i>
                                    @else
                                        {{ $pIdx + 1 }}
                                    @endif
                                </span>
                                <span class="h-[2px] flex-1 rounded-full {{ $isDone ? 'bg-[#34C759]' : ($isCurrent ? 'bg-[#0284c7]' : 'bg-slate-200 dark:bg-white/10') }}"></span>
                            </div>
                            <div>
                                <div class="text-xs font-bold text-slate-900 dark:text-white">{{ $phase['title'] }}</div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-snug mt-0.5">{{ $phase['desc'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>

                <hr class="border-black/[0.06] dark:border-white/[0.06]">

                <!-- Voyage & Armada Two-Column Flat Section -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-bold tracking-normal text-slate-400">Kapal, Pelabuhan &amp; Kepabeanan</h3>
                            @if(!empty($etaInfo['label']) && $etaInfo['status'] !== 'UNKNOWN')
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $etaInfo['badge_class'] ?? 'bg-slate-100 text-slate-600' }}">
                                    {{ $etaInfo['label'] }}
                                </span>
                            @endif
                        </div>
                        <dl class="grid grid-cols-2 gap-3">
                            <div><dt class="text-[11px] text-slate-400">Pelabuhan Muat (POL)</dt><dd class="font-semibold text-slate-900 dark:text-white mt-0.5">{{ ($ps['pelabuhan_muat'] ?? '') !== '' ? $ps['pelabuhan_muat'] : '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">Pelabuhan Tujuan (POD)</dt><dd class="font-semibold text-slate-900 dark:text-white mt-0.5">{{ ($ps['pelabuhan_bongkar'] ?? '') !== '' ? $ps['pelabuhan_bongkar'] : '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">{{ !empty($ps['is_air_freight']) ? 'Maskapai / Flight' : 'Kapal / Voyage' }}</dt><dd class="font-mono font-semibold text-slate-900 dark:text-white mt-0.5">{{ ($ps['nama_kapal'] ?? '') !== '' ? $ps['nama_kapal'] : '-' }} / {{ ($ps['voyage_no'] ?? '') !== '' ? $ps['voyage_no'] : '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">Pelayaran / Carrier</dt><dd class="font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->shippingVendor?->name ?? '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">TPS / Gudang Timbun</dt><dd class="font-mono font-semibold text-slate-900 dark:text-white mt-0.5">{{ ($ps['tps_location'] ?? '') !== '' ? $ps['tps_location'] : '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">{{ $isExport ? 'Nomor NPE' : 'Nomor SPPB' }}</dt><dd class="font-mono font-semibold text-slate-900 dark:text-white mt-0.5">{{ !empty($ps['nomor_sppb_npe']) ? $ps['nomor_sppb_npe'] . (!empty($ps['tanggal_sppb_npe']) ? ' (' . $ps['tanggal_sppb_npe'] . ')' : '') : 'Belum Terbit' }}</dd></div>
                        </dl>
                    </div>

                    <div class="space-y-3">
                        <h3 class="text-xs font-bold tracking-normal text-slate-400">Armada Pengiriman, Driver &amp; Serah Terima</h3>
                        <dl class="grid grid-cols-2 gap-3">
                            <div><dt class="text-[11px] text-slate-400">Vendor Trucking</dt><dd class="font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->trucking_vendor_name ?: '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">No. Polisi Armada</dt><dd class="font-mono font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->truck_plate_number ?: '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">Nama Driver</dt><dd class="font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->driver_name ?: '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">No. HP Driver</dt><dd class="font-mono font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->driver_phone ?: '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">No. Surat Jalan / Gate Out</dt><dd class="font-mono font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->surat_jalan_number ?: '-' }}{{ $shipment->gate_out_at ? ' · ' . $shipment->gate_out_at->format('d/m/Y H:i') : '' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">Status POD / Serah Terima</dt><dd class="font-semibold {{ $shipment->pod_signed_at ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-900 dark:text-white' }} mt-0.5">{{ $shipment->pod_signed_at ? 'Diterima ' . $shipment->pod_signed_at->format('d/m/Y H:i') : 'Belum POD' }}</dd></div>
                        </dl>
                    </div>
                </div>
            </div>

            <!-- Dokumentasi Foto Lapangan & POD + Riwayat Aktivitas -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <!-- Left: Dokumentasi Foto Lapangan & POD -->
                @if(count($galleryPhotos) > 0)
                <div class="{{ count($timelineEvents) > 0 ? 'lg:col-span-7' : 'lg:col-span-12' }} bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-3.5">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Dokumentasi Foto Lapangan &amp; POD</h2>
                            <p class="text-[11px] text-slate-400 mt-0.5">{{ count($galleryPhotos) }} foto dokumentasi real dari tim lapangan</p>
                        </div>
                        <button type="button"
                                @click="openPhotoModal(0)"
                                class="min-h-[36px] px-3.5 rounded-xl bg-[#0284c7]/10 hover:bg-[#0284c7] text-[#0284c7] dark:text-[#0A84FF] hover:text-white text-xs font-semibold inline-flex items-center gap-1.5 transition-colors cursor-pointer">
                            <i data-lucide="images" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Lihat Hasil Foto ({{ count($galleryPhotos) }})</span>
                        </button>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                        @foreach($galleryPhotos as $photoIdx => $gPhoto)
                            <button type="button"
                                    @click="openPhotoModal({{ $photoIdx }})"
                                    class="group relative aspect-[4/3] rounded-xl overflow-hidden border border-black/[0.08] dark:border-white/10 bg-slate-100 dark:bg-black/30 text-left cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                                <img src="{{ $gPhoto['url'] }}"
                                     alt="{{ $gPhoto['caption'] }}"
                                     loading="lazy"
                                     class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200">
                                <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 via-black/40 to-transparent p-2">
                                    <div class="text-[11px] font-bold text-white truncate">{{ $gPhoto['stage'] }}</div>
                                    <div class="text-[11px] text-white/80 font-mono truncate">{{ $gPhoto['taken_at'] }}</div>
                                </div>
                            </button>
                        @endforeach
                    </div>
                </div>
                @endif

                <!-- Right: Riwayat Aktivitas & Milestone Real-Time -->
                @if(count($timelineEvents) > 0)
                <div class="{{ count($galleryPhotos) > 0 ? 'lg:col-span-5' : 'lg:col-span-12' }} bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-3.5">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Riwayat Proses Terkini</h2>
                        <span class="text-[11px] font-mono text-slate-400">{{ count($timelineEvents) }} aktivitas</span>
                    </div>
                    <ol class="relative border-l border-slate-200 dark:border-white/10 ml-2 space-y-3.5 max-h-80 overflow-y-auto pr-1">
                        @foreach($timelineEvents as $evIdx => $ev)
                            <li class="pl-4 relative">
                                <span class="w-2.5 h-2.5 rounded-full absolute -left-[5.5px] top-1 {{ $evIdx === 0 ? 'bg-[#0284c7] ring-4 ring-[#0284c7]/15' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                                <div class="flex flex-wrap items-center justify-between gap-1 text-[11px]">
                                    <span class="font-bold text-slate-800 dark:text-slate-100">{{ $ev['status_label'] ?: $ev['code'] }}</span>
                                    <span class="font-mono text-slate-400">{{ $ev['created_at'] }}</span>
                                </div>
                                <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5 leading-snug">{{ $ev['note'] }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
                @endif
            </div>
        </div>

        <!-- TAB 2: FULL-WIDTH 3-PANEL REVIEW DRAFT PIB/PEB -->
        <section id="pib-review" x-show="activeTab === 'review'" x-cloak>
            @include('core.partials._pib_peb_split_review', [
                'shipment' => $shipment,
                'structuredDraft' => $structuredDraft,
                'isPortal' => true,
                'commentAction' => route('portal.review.comment', $portalReviewToken),
                'approveAction' => route('portal.review.approve', $portalReviewToken),
            ])
        </section>

        <!-- TAB 3: DOKUMEN & TAGIHAN -->
        <div x-show="activeTab === 'documents'" x-cloak class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <!-- Left 7 Cols: Billing G3 + Dokumen Resmi + Tagihan -->
            <div class="lg:col-span-7 space-y-5">
                @if($billingCode || $shipment->billing_email_sent_at || $shipment->billing_bpn_file_path || $shipment->billing_bpn_number)
                <div id="billing-bpn" class="p-4 sm:p-5 rounded-2xl bg-slate-900 text-white space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div>
                            <div class="text-[11px] tracking-normal text-slate-400 font-bold">
                                Kode Billing Pabean G3 · {{ $isBillingPaid ? 'LUNAS / BPN DITERIMA' : 'SIAP DISETOR' }}
                            </div>
                            <div class="text-xl font-bold font-mono tracking-wider text-[#32D74B] mt-0.5">
                                {{ $billingCode ?: 'Menunggu Kode Billing' }}
                            </div>
                            <div class="text-[11px] text-slate-300 mt-1 font-mono">
                                @if($totalBilling > 0)
                                    Rp {{ number_format($totalBilling, 0, ',', '.') }}{{ !$isBillingOfficial ? ' (Estimasi)' : '' }}
                                @else
                                    Nominal Menunggu Billing Resmi
                                @endif
                                · Batas {{ $billingDueDate ?: 'Sesuai Masa Berlaku SIMPONI' }}
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            @if($billingCode)
                            <button type="button"
                                    @click="copyToClipboard('{{ $billingCode }}', 'billing')"
                                    class="min-h-[44px] px-3.5 rounded-xl bg-white/10 dark:bg-[#1C1C1E] hover:bg-white/20 text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer">
                                <i data-lucide="copy" class="w-3.5 h-3.5 shrink-0"></i>
                                <span x-text="copiedText === 'billing' ? 'Tersalin!' : 'Salin Kode'">Salin Kode</span>
                            </button>
                            @endif
                            <a href="{{ route('portal.pdf', ['token' => $portalReviewToken, 'type' => 'billing', 'download' => 1]) }}"
                               target="_blank"
                               class="min-h-[44px] px-3.5 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white text-xs font-semibold inline-flex items-center gap-1.5" rel="noopener noreferrer">
                                <i data-lucide="download" class="w-3.5 h-3.5 shrink-0"></i>
                                <span>PDF Billing</span>
                            </a>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-white/10">
                        @if($shipment->billing_bpn_file_path || $shipment->billing_bpn_number)
                            <div class="text-xs text-[#32D74B] font-semibold flex flex-wrap items-center gap-2">
                                <i data-lucide="check-circle" class="w-4 h-4 shrink-0"></i>
                                <span>BPN Terunggah{{ $shipment->billing_bpn_number ? ' (NTPN: ' . $shipment->billing_bpn_number . ')' : '' }}{{ $shipment->billing_paid_at ? ' · ' . $shipment->billing_paid_at->format('d/m/Y H:i') : '' }}</span>
                            </div>
                        @endif
                        <form action="{{ route('portal.bpn.store', $portalReviewToken) }}" method="POST" enctype="multipart/form-data" class="mt-2.5 flex flex-wrap items-center gap-2 text-xs">
                            @csrf
                            <input type="text" name="bpn_number" aria-label="Nomor NTPN atau BPN" placeholder="No. NTPN / BPN (Opsional)" value="{{ $shipment->billing_bpn_number }}"
                                   class="h-10 px-3 rounded-xl bg-white/10 border border-white/15 text-white placeholder:text-slate-400 text-xs font-mono w-full sm:w-48">
                            <input type="file" name="bpn_file" aria-label="Berkas BPN Billing" required accept=".pdf,.jpg,.jpeg,.png"
                                   class="text-[11px] text-slate-300 flex-1 min-w-[180px]">
                            <button type="submit" class="min-h-[44px] sm:min-h-[40px] px-4 rounded-xl bg-[#34C759] hover:bg-[#2EB84F] text-white text-xs font-bold cursor-pointer shrink-0">
                                Upload BPN Billing
                            </button>
                        </form>
                    </div>
                </div>
                @endif

                <!-- Grouped Inset List: Dokumen Resmi -->
                <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] divide-y divide-black/[0.05] dark:divide-white/[0.06] overflow-hidden">
                    <div class="px-4 py-3 flex items-center justify-between">
                        <h2 class="text-xs font-bold tracking-normal text-slate-500 dark:text-slate-400">Dokumen Resmi Kepabeanan &amp; Operasional</h2>
                    </div>

                    <!-- Row 1: PIB / PEB -->
                    <div class="p-4 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $isExport ? 'Dokumen PEB (BC 3.0)' : 'Dokumen PIB (BC 2.0)' }}</div>
                            <div class="text-[11px] text-slate-400 font-mono truncate">
                                No. Aju: {{ ($ps['nomor_aju'] ?? null) ?: 'Belum Terbit' }}
                                @if(!empty($ps['nomor_daftar']))
                                    · Nopen: {{ $ps['nomor_daftar'] }}
                                @endif
                            </div>
                        </div>
                        <a href="{{ route('portal.pdf', ['token' => $portalReviewToken, 'type' => $isExport ? 'peb' : 'pib', 'download' => 1]) }}"
                           target="_blank"
                           class="min-h-[40px] px-3.5 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-white/5 text-[#0284c7] dark:text-[#0A84FF] hover:bg-[#0284c7] hover:text-white text-xs font-semibold inline-flex items-center gap-1.5 shrink-0 transition-colors" rel="noopener noreferrer">
                            <i data-lucide="printer" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Unduh PDF {{ $docKind }}</span>
                        </a>
                    </div>

                    <!-- Row 2: Delivery Order (Impor) atau Pengapalan Ekspor (Ekspor) -->
                    @if(!$isExport)
                    <div class="p-4 flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 dark:text-white truncate">Delivery Order (DO) Pelayaran</div>
                            <div class="text-[11px] text-slate-400 truncate">
                                @if(!empty($ps['do_is_released']))
                                    <span class="text-emerald-600 dark:text-emerald-400 font-semibold">DO Rilis Resmi</span>
                                    @if(!empty($ps['do_number'])) · No. {{ $ps['do_number'] }} @endif
                                    @if(!empty($ps['do_expired_at'])) · Berlaku s/d {{ $ps['do_expired_at']->format('d/m/Y') }} @endif
                                @else
                                    Proses Penebusan DO Pelayaran
                                @endif
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            @if(!empty($ps['valid_do_doc']))
                                <a href="{{ route('portal.do-doc', ['token' => $portalReviewToken, 'docId' => $ps['valid_do_doc']->id]) }}"
                                   target="_blank"
                                   class="min-h-[40px] px-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold inline-flex items-center gap-1.5 transition-colors" rel="noopener noreferrer">
                                    <i data-lucide="file-check" class="w-3.5 h-3.5 shrink-0"></i>
                                    <span>Valid DO</span>
                                </a>
                            @endif
                            <a href="{{ route('portal.pdf', ['token' => $portalReviewToken, 'type' => 'do-request', 'download' => 1]) }}"
                               target="_blank"
                               class="min-h-[40px] px-3.5 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-white/5 text-slate-700 dark:text-slate-200 hover:bg-slate-900 hover:text-white text-xs font-semibold inline-flex items-center gap-1.5 transition-colors" rel="noopener noreferrer">
                                <i data-lucide="file-text" class="w-3.5 h-3.5 shrink-0"></i>
                                <span>Permohonan DO</span>
                            </a>
                        </div>
                    </div>
                    @endif

                    <!-- Row 3: Surat Jalan & POD -->
                    <div class="p-4 flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 dark:text-white truncate">Surat Jalan &amp; Proof of Delivery (POD)</div>
                            <div class="text-[11px] text-slate-400 truncate">
                                @if($shipment->pod_signed_at)
                                    <span class="text-emerald-600 dark:text-emerald-400 font-semibold">POD Terverifikasi</span> · {{ $shipment->pod_signed_at->format('d/m/Y H:i') }}
                                @elseif($shipment->gate_out_at)
                                    Kargo Gate Out {{ $shipment->gate_out_at->format('d/m/Y H:i') }} · Dalam Pengiriman
                                @elseif($shipment->surat_jalan_number)
                                    Surat Jalan {{ $shipment->surat_jalan_number }}
                                @else
                                    Menunggu Pengiriman Armada
                                @endif
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            @if(!empty($ps['pod_doc']))
                                <a href="{{ route('portal.pod-file', $portalReviewToken) }}"
                                   target="_blank"
                                   class="min-h-[40px] px-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold inline-flex items-center gap-1.5 transition-colors" rel="noopener noreferrer">
                                    <i data-lucide="file-check-2" class="w-3.5 h-3.5 shrink-0"></i>
                                    <span>Lihat POD</span>
                                </a>
                            @endif
                            @if(!empty($ps['has_surat_jalan']))
                                <a href="{{ route('portal.pdf', ['token' => $portalReviewToken, 'type' => 'surat-jalan', 'download' => 1]) }}"
                                   target="_blank"
                                   class="min-h-[40px] px-3.5 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-white/5 text-slate-700 dark:text-slate-200 hover:bg-slate-900 hover:text-white text-xs font-semibold inline-flex items-center gap-1.5 transition-colors" rel="noopener noreferrer">
                                    <i data-lucide="truck" class="w-3.5 h-3.5 shrink-0"></i>
                                    <span>Surat Jalan</span>
                                </a>
                            @elseif(empty($ps['pod_doc']))
                                <span class="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/5 text-[11px] font-semibold text-slate-500 shrink-0">
                                    Menunggu
                                </span>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Grouped Inset List: Tagihan Invoice Aktif & Pembayaran DO -->
                <div id="do-payment" class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] divide-y divide-black/[0.05] dark:divide-white/[0.06] overflow-hidden">
                    <div class="px-4 py-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-xs font-bold tracking-normal text-slate-500">Tagihan &amp; Pembayaran ({{ ($clientInvoices ?? collect())->count() }})</h2>
                        @if(($invoiceTotals['count'] ?? 0) > 0)
                            <div class="text-[11px] font-mono">
                                @if(($invoiceTotals['outstanding'] ?? 0) > 0)
                                    <span class="text-amber-600 dark:text-amber-400 font-bold">Sisa: Rp {{ number_format((float) $invoiceTotals['outstanding'], 0, ',', '.') }}</span>
                                @else
                                    <span class="text-emerald-600 dark:text-emerald-400 font-bold">Seluruh Tagihan Lunas</span>
                                @endif
                            </div>
                        @endif
                    </div>

                    @forelse($clientInvoices ?? collect() as $inv)
                        @php
                            $isCreditNote = strtoupper((string) ($inv->note_type ?? '')) === 'CREDIT_NOTE';
                            $isDebitNote = strtoupper((string) ($inv->note_type ?? '')) === 'DEBIT_NOTE';
                            $invGross = (float) ($inv->total_tagihan_idr ?? 0);
                            $invPaid = (float) ($inv->paid_amount_idr ?? 0) + (float) ($inv->deposit_deducted_idr ?? 0);
                            $invSisa = $inv->status === 'PAID'
                                ? 0.0
                                : max(0.0, (float) ($inv->sisa_tagihan_idr ?? max(0.0, $invGross - $invPaid)));
                            $invStatusMeta = match ($inv->status) {
                                'PAID' => ['label' => 'LUNAS', 'class' => 'text-emerald-600 dark:text-emerald-400'],
                                'PARTIALLY_PAID' => ['label' => 'BAYAR SEBAGIAN', 'class' => 'text-sky-600 dark:text-sky-400'],
                                'OVERDUE' => ['label' => 'JATUH TEMPO', 'class' => 'text-rose-600 dark:text-rose-400'],
                                default => ['label' => 'BELUM LUNAS', 'class' => 'text-amber-600 dark:text-amber-400'],
                            };
                        @endphp
                        <div class="p-4 flex flex-wrap items-center justify-between gap-3 text-xs">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-mono font-bold text-slate-900 dark:text-white">{{ $inv->invoice_no }}</span>
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-[11px] font-semibold text-slate-600 dark:text-slate-300">{{ $inv->invoice_type ?? 'JASA' }}</span>
                                    @if($isCreditNote)
                                        <span class="px-1.5 py-0.5 rounded bg-rose-100 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 text-[11px] font-bold">CREDIT NOTE</span>
                                    @elseif($isDebitNote)
                                        <span class="px-1.5 py-0.5 rounded bg-amber-100 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 text-[11px] font-bold">DEBIT NOTE</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    Tgl: {{ $inv->tanggal?->format('d/m/Y') ?? '-' }} · Jatuh Tempo: {{ $inv->jatuh_tempo?->format('d/m/Y') ?? '-' }}
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center justify-end gap-2 shrink-0">
                                <div class="text-right">
                                    <div class="font-mono font-bold tabular-nums {{ $isCreditNote ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">
                                        {{ $isCreditNote ? '- ' : '' }}Rp {{ number_format($invGross, 0, ',', '.') }}
                                    </div>
                                    <div class="text-[11px] font-bold {{ $invStatusMeta['class'] }}">
                                        {{ $invStatusMeta['label'] }}
                                        @if(!$isCreditNote && $inv->status === 'PARTIALLY_PAID' && $invSisa > 0)
                                            · Sisa Rp {{ number_format($invSisa, 0, ',', '.') }}
                                        @endif
                                    </div>
                                </div>
                                @if($inv->hasJasaItems() && $inv->hasRembesItems())
                                    <a href="{{ route('portal.invoice-pdf', ['token' => $portalReviewToken, 'invoiceId' => $inv->id, 'scope' => 'jasa', 'download' => 1]) }}"
                                       target="_blank"
                                       class="min-h-[36px] px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-white/5 text-[#0284c7] dark:text-[#0A84FF] hover:bg-[#0284c7] hover:text-white text-[11px] font-semibold inline-flex items-center gap-1 transition-colors" rel="noopener noreferrer">
                                        <i data-lucide="download" class="w-3.5 h-3.5 shrink-0"></i>
                                        <span>Invoice Jasa</span>
                                    </a>
                                    <a href="{{ route('portal.invoice-pdf', ['token' => $portalReviewToken, 'invoiceId' => $inv->id, 'scope' => 'rembes', 'download' => 1]) }}"
                                       target="_blank"
                                       class="min-h-[36px] px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-white/5 text-amber-700 dark:text-amber-300 hover:bg-amber-600 hover:text-white text-[11px] font-semibold inline-flex items-center gap-1 transition-colors" rel="noopener noreferrer">
                                        <i data-lucide="download" class="w-3.5 h-3.5 shrink-0"></i>
                                        <span>Debit Note</span>
                                    </a>
                                @endif
                                <a href="{{ route('portal.invoice-pdf', ['token' => $portalReviewToken, 'invoiceId' => $inv->id, 'download' => 1]) }}"
                                   target="_blank"
                                   class="min-h-[36px] px-3 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-white/5 text-[#0284c7] dark:text-[#0A84FF] hover:bg-[#0284c7] hover:text-white text-[11px] font-semibold inline-flex items-center gap-1 transition-colors" rel="noopener noreferrer">
                                    <i data-lucide="download" class="w-3.5 h-3.5 shrink-0"></i>
                                    <span>PDF</span>
                                </a>
                            </div>
                        </div>
                    @empty
                        <div class="p-4 text-xs text-slate-400">Belum ada invoice aktif diterbitkan untuk proyek ini.</div>
                    @endforelse

                    @foreach($doPaymentRequests ?? collect() as $dp)
                        @php
                            $dpLabel = match ($dp->status) {
                                'PAID', 'APPROVED' => 'TERVERIFIKASI / LUNAS',
                                'PROOF_UPLOADED' => 'BUKTI DITERIMA · VERIFIKASI FINANCE',
                                default => 'MENUNGGU PEMBAYARAN',
                            };
                        @endphp
                        <div class="p-4 bg-sky-50/40 dark:bg-sky-950/15 space-y-2 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-mono font-bold text-slate-900 dark:text-white">{{ $dp->request_no }} · Rp {{ number_format((float) $dp->amount_idr, 0, ',', '.') }}</span>
                                <span class="px-2 py-0.5 rounded bg-white dark:bg-black/30 text-[11px] font-bold {{ in_array($dp->status, ['PAID', 'APPROVED'], true) ? 'text-emerald-600' : 'text-sky-700 dark:text-sky-300' }}">{{ $dpLabel }}</span>
                            </div>
                            @if($dp->bank_account_info)
                                <div class="text-[11px] text-slate-600 dark:text-slate-300">Rekening Pelayaran: {{ $dp->bank_account_info }}</div>
                            @endif
                            @if(!in_array($dp->status, ['PAID', 'APPROVED'], true))
                                <form action="{{ route('portal.do-payment.proof', [$portalReviewToken, $dp->id]) }}" method="POST" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2 pt-1">
                                    @csrf
                                    <input type="file" name="proof_file" aria-label="Unggah Bukti Pembayaran DO" required accept=".pdf,.jpg,.jpeg,.png" class="text-[11px] flex-1 min-w-[180px]">
                                    <button type="submit" class="min-h-[44px] sm:min-h-[40px] px-4 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white text-xs font-bold cursor-pointer">
                                        {{ $dp->status === 'PROOF_UPLOADED' ? 'Ganti Bukti DO' : 'Upload Bukti DO' }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Right 5 Cols: Unggah Berkas + Daftar Berkas Terlampir -->
            <div class="lg:col-span-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-4">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Unggah Berkas Tambahan</h2>

                <form action="{{ route('portal.upload-token', $portalReviewToken) }}" method="POST" enctype="multipart/form-data" class="space-y-3.5">
                    @csrf
                    <div>
                        <label for="portal_doc_type" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 tracking-normal mb-1">Jenis Dokumen</label>
                        <select id="portal_doc_type" name="document_type" required class="w-full h-11 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-xs text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-[#0284c7]/25">
                            <option value="BUKTI_BAYAR_BILLING">BPN / Bukti Bayar Billing Pabean</option>
                            <option value="INVOICE">Commercial Invoice</option>
                            <option value="PACKING_LIST">Packing List</option>
                            <option value="BL_AWB">Bill of Lading (B/L) / AWB</option>
                            <option value="COO_FORME">COO (Form E / Form D / AKFTA / SKA)</option>
                            <option value="PERIJINAN_LARTAS">Izin Teknis / Lartas (PI / LS / Karantina)</option>
                            <option value="ETC">Dokumen Pendukung Lainnya</option>
                        </select>
                    </div>

                    <div>
                        <label for="portal_doc_file" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 tracking-normal mb-1">Berkas (PDF, JPG, PNG, XLS · Maks 15MB)</label>
                        <input id="portal_doc_file" type="file" name="document_file" required class="w-full p-2.5 rounded-xl border border-dashed border-black/15 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7] file:text-white file:cursor-pointer">
                    </div>

                    <button type="submit" class="w-full sm:w-auto px-6 min-h-[44px] inline-flex items-center justify-center gap-2 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white text-xs font-semibold transition-colors cursor-pointer">
                        <i data-lucide="upload" class="w-4 h-4 shrink-0"></i>
                        <span>Kirim Berkas</span>
                    </button>
                </form>

                @if(count($documentsList) > 0)
                    <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.06] space-y-2">
                        <div class="text-[11px] font-bold tracking-normal text-slate-400">Berkas Terlampir ({{ count($documentsList) }})</div>
                        <div class="divide-y divide-black/[0.04] dark:divide-white/[0.05] max-h-64 overflow-y-auto">
                            @foreach($documentsList as $docItem)
                                <div class="py-2.5 flex items-center justify-between gap-2 text-xs">
                                    <div class="min-w-0">
                                        @if(!empty($docItem['preview_url']))
                                            <a href="{{ $docItem['preview_url'] }}" target="_blank" rel="noopener noreferrer"
                                               class="font-semibold text-[#0284c7] dark:text-[#0A84FF] hover:underline truncate block">
                                                {{ $docItem['nama_file'] }}
                                            </a>
                                        @else
                                            <div class="font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $docItem['nama_file'] }}</div>
                                        @endif
                                        <div class="text-[11px] text-slate-400">{{ $docItem['jenis_dokumen'] }} · {{ $docItem['created_at'] }}</div>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        @if(!empty($docItem['preview_url']))
                                            <a href="{{ $docItem['preview_url'] }}" target="_blank" rel="noopener noreferrer"
                                               class="px-2 py-0.5 rounded bg-slate-100 dark:bg-white/10 hover:bg-[#0284c7] hover:text-white text-[11px] font-semibold text-slate-600 dark:text-slate-300 transition-colors">
                                                Lihat
                                            </a>
                                        @endif
                                        <span class="px-2 py-0.5 rounded text-[11px] font-bold font-mono {{ $docItem['status'] === 'VERIFIED' ? 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#32D74B]' : 'bg-[#FF9500]/15 text-[#B25E00] dark:text-[#FF9F0A]' }}">
                                            {{ $docItem['status'] }}
                                        </span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

    </main>

    <!-- MODAL GALERI FOTO LAPANGAN & POD (Ukuran Maksimal Besar, Bukan Full Layout) -->
    <div id="modal-portal-photo-gallery"
         x-show="photoModalOpen"
         x-cloak
         class="fixed inset-0 z-[210] flex items-center justify-center p-4 sm:p-6"
         role="dialog"
         aria-modal="true"
         aria-label="Galeri Foto Lapangan">
        <div @click="closePhotoModal()" class="fixed inset-0 bg-black/75"></div>
        <div class="relative z-10 w-full max-w-4xl bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/10 dark:border-white/15 shadow-2xl overflow-hidden flex flex-col max-h-[88vh]">
            <div class="px-5 py-3.5 border-b border-black/[0.06] dark:border-white/10 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-xs font-bold text-slate-900 dark:text-white truncate" x-text="currentPhoto ? currentPhoto.stage : 'Dokumentasi Foto'"></div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono" x-text="(activePhotoIndex + 1) + ' / ' + galleryPhotos.length + (currentPhoto && currentPhoto.taken_at ? ' · ' + currentPhoto.taken_at : '')"></div>
                </div>
                <button type="button"
                        @click="closePhotoModal()"
                        class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white flex items-center justify-center cursor-pointer"
                        aria-label="Tutup Galeri Foto">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <div class="relative flex-1 bg-slate-950 flex items-center justify-center min-h-[280px] sm:min-h-[420px] max-h-[60vh] overflow-hidden select-none"
                 @touchstart="onTouchStart($event)"
                 @touchend="onTouchEnd($event)">
                <template x-if="currentPhoto">
                    <img :src="currentPhoto.url"
                         :alt="currentPhoto.caption"
                         class="max-h-[58vh] max-w-full object-contain">
                </template>

                <button type="button"
                        x-show="galleryPhotos.length > 1"
                        @click="prevPhoto()"
                        class="absolute left-3 top-1/2 -translate-y-1/2 w-11 h-11 rounded-full bg-black/65 hover:bg-black/85 text-white flex items-center justify-center cursor-pointer transition-colors"
                        aria-label="Foto Sebelumnya">
                    <i data-lucide="chevron-left" class="w-5 h-5" aria-hidden="true"></i>
                </button>
                <button type="button"
                        x-show="galleryPhotos.length > 1"
                        @click="nextPhoto()"
                        class="absolute right-3 top-1/2 -translate-y-1/2 w-11 h-11 rounded-full bg-black/65 hover:bg-black/85 text-white flex items-center justify-center cursor-pointer transition-colors"
                        aria-label="Foto Berikutnya">
                    <i data-lucide="chevron-right" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>

            <div class="px-5 py-3.5 border-t border-black/[0.06] dark:border-white/10 space-y-2.5 bg-white dark:bg-[#1C1C1E]">
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <p class="text-slate-700 dark:text-slate-200 font-medium" x-text="currentPhoto ? currentPhoto.caption : ''"></p>
                    <template x-if="currentPhoto && currentPhoto.seal_number">
                        <span class="px-2 py-0.5 rounded bg-slate-100 dark:bg-white/10 font-mono text-[11px] font-bold text-slate-700 dark:text-slate-200" x-text="'Ref/Segel: ' + currentPhoto.seal_number"></span>
                    </template>
                </div>

                <div x-show="galleryPhotos.length > 1" class="flex items-center gap-2 overflow-x-auto no-scrollbar pt-1">
                    <template x-for="(p, pIdx) in galleryPhotos" :key="p.id">
                        <button type="button"
                                @click="activePhotoIndex = pIdx"
                                aria-label="Pilih foto dokumentasi"
                                :class="activePhotoIndex === pIdx ? 'ring-2 ring-[#0284c7] opacity-100' : 'opacity-55 hover:opacity-90'"
                                class="w-14 h-10 rounded-lg overflow-hidden shrink-0 border border-black/10 dark:border-white/15 cursor-pointer transition-all">
                            <img :src="p.url" :alt="p.caption" class="w-full h-full object-cover">
                        </button>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. COMPACT FOOTER & WHATSAPP SUPPORT -->
    <footer class="mt-auto border-t border-black/[0.06] dark:border-white/[0.08] bg-white dark:bg-[#1C1C1E]">
        <div class="max-w-[1920px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
            <span class="text-[11px] text-slate-400 dark:text-slate-500 text-center sm:text-left">
                &copy; {{ date('Y') }} {{ $ps['company_name'] ?? 'PT Agung Trans Solusindo' }} - GENIE ERP Portal Terenkripsi
            </span>
            <a href="https://wa.me/{{ $waNumber }}?text={{ urlencode('Halo Tim Agung Trans Solusindo, saya ingin menanyakan status pengapalan proyek ' . $shipment->project_no . ' (B/L: ' . ($shipment->nomor_bl_awb ?: '-') . ').') }}"
               target="_blank"
               class="w-full sm:w-auto min-h-[44px] px-4 inline-flex items-center justify-center gap-2 rounded-xl bg-[#34C759] hover:bg-[#2EB84F] text-white text-xs font-semibold transition-colors shrink-0" rel="noopener noreferrer">
                <i data-lucide="message-circle" class="w-4 h-4 shrink-0"></i>
                <span>Hubungi Tim via WhatsApp</span>
            </a>
        </div>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (window.lucide) {
                lucide.createIcons();
            }
        });
    </script>
</body>
</html>
