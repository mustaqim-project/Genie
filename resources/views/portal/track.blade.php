<!DOCTYPE html>
<html lang="id" class="h-full" x-data="portalTrackApp()" :class="{ 'dark': darkMode }">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Pelacakan Proyek {{ $shipment->project_no }} - {{ $client->nama_perusahaan ?? $client->name ?? 'Portal Klien' }}</title>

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
                init() {
                    if (hash === '#billing-bpn' || hash === '#do-payment' || hash === '#pib-review') {
                        this.$nextTick(() => {
                            const target = document.querySelector(hash);
                            if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        });
                    }
                },
                copyToClipboard(text, label) {
                    navigator.clipboard.writeText(text);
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
    @php
        $structuredDraft = $structuredDraft ?? \App\Http\Controllers\DocumentReviewController::buildStructuredDraft($shipment);
        $portalReviewToken = $shipment->portal_token ?? 'preview';
        $channel = strtoupper($shipment->customs_channel ?? $shipment->ceisaDocument?->jalur ?? '');
        $statusLabels = [
            'DOC_COLLECTED' => 'Kumpul Berkas',
            'DRAFT_PIB' => 'Draft PIB Siap',
            'BILLING_ISSUED' => 'Billing MPN G3 Terbit',
            'BILLING_PAID' => 'Billing Lunas',
            'DO_PENDING' => 'Proses Tebus DO',
            'DO_RELEASED' => 'DO Rilis',
            'SPPB_ISSUED' => 'SPPB Bea Cukai Terbit',
            'GATE_OUT' => 'Kargo Keluar TPS',
            'ON_DELIVERY' => 'Truk Menuju Gudang',
            'DELIVERED' => 'Tiba di Gudang (Selesai)',
        ];
        $cleanStatus = $statusLabels[$shipment->status_tahap] ?? str_replace('_', ' ', (string) $shipment->status_tahap);
        $reviewStatus = $shipment->doc_review_status ?? 'PENDING';
        $billingCode = $shipment->ceisaDocument?->kode_billing ?: ($shipment->billing_code ?: null);
        $totalBilling = $shipment->ceisaDocument?->total_billing ?? ($shipment->estimated_taxes['total_billing'] ?? ($shipment->total_nilai_idr ? $shipment->total_nilai_idr * 0.11 : 0));
        $phases = [
            ['title' => 'Pengumpulan Dokumen', 'desc' => 'Invoice, Packing List & B/L diterima.'],
            ['title' => 'Pabean & Pajak', 'desc' => 'Draft diajukan & Billing MPN terbit.'],
            ['title' => 'DO Pelayaran', 'desc' => 'Penebusan Delivery Order agen.'],
            ['title' => 'Kedatangan & SPPB', 'desc' => 'Kapal sandar & SPPB resmi terbit.'],
            ['title' => 'Pengiriman Darat', 'desc' => 'Gate Out TPS & truk ke gudang.'],
            ['title' => 'Selesai & Lunas', 'desc' => 'Kargo tiba di gudang penerima.'],
        ];
    @endphp

    <!-- 1. STICKY FULL-WIDTH HEADER -->
    <header class="sticky top-0 z-30 bg-white/85 dark:bg-[#1C1C1E]/85 backdrop-blur-xl border-b border-black/[0.06] dark:border-white/[0.08]">
        <div class="max-w-[1920px] w-full mx-auto px-4 sm:px-6 lg:px-8 h-14 sm:h-16 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-[11px] bg-[#0284c7] flex items-center justify-center text-white font-semibold shrink-0">
                    <i data-lucide="ship" class="w-4 h-4 text-white"></i>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5 leading-none">
                        <span class="text-[12px] font-semibold text-[#0284c7] dark:text-[#0A84FF] truncate">{{ $client->nama_perusahaan ?? $client->name ?? 'Portal Pelacakan Kargo' }}</span>
                    </div>
                    <div class="text-[11px] text-slate-400 font-medium truncate mt-0.5 hidden sm:block">PT Agung Trans Solusindo - Forwarding &amp; Customs</div>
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
                    <svg x-show="!darkMode" class="w-4 h-4 text-slate-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
                    <svg x-show="darkMode" x-cloak class="w-4 h-4 text-[#FF9F0A]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>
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
        <section class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 sm:p-5 shadow-2xs space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white tracking-tight font-mono">{{ $shipment->project_no }}</h1>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold font-mono {{ $shipment->jenis_layanan === 'EKSPORT_BC30' ? 'bg-[#FF9500]/15 text-[#FF9500]' : 'bg-[#0284c7]/15 text-[#0284c7] dark:text-[#0A84FF]' }}">
                            {{ $shipment->jenis_layanan === 'EKSPORT_BC30' ? 'EKSPOR BC 3.0' : 'IMPOR BC 2.0' }}
                        </span>
                        @if($channel)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $channel === 'HIJAU' ? 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#32D74B]' : ($channel === 'KUNING' ? 'bg-[#FF9500]/15 text-[#B25E00] dark:text-[#FF9F0A]' : 'bg-[#FF3B30]/15 text-[#C41E17] dark:text-[#FF453A]') }}">
                            <span class="w-2 h-2 rounded-full {{ $channel === 'HIJAU' ? 'bg-[#34C759]' : ($channel === 'KUNING' ? 'bg-[#FF9500]' : 'bg-[#FF3B30]') }}"></span>
                            JALUR {{ $channel }}
                        </span>
                        @endif
                        <span class="px-2.5 py-0.5 rounded-full bg-slate-100 dark:bg-white/[0.08] text-slate-700 dark:text-slate-200 text-[11px] font-semibold font-mono">
                            {{ $cleanStatus }}
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500 dark:text-slate-400 mt-1">
                        <span>B/L: <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ $shipment->nomor_bl_awb ?? '-' }}</strong></span>
                        <span>·</span>
                        <span>Aju: <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ $shipment->nomor_aju ?: '-' }}</strong></span>
                        <span>·</span>
                        <span>Rute: <strong class="text-slate-800 dark:text-slate-200">{{ $shipment->pelabuhan_muat ?: '-' }} → {{ $shipment->pelabuhan_bongkar ?: '-' }}</strong></span>
                        @if($shipment->eta_date)
                        <span>·</span>
                        <span>ETA: <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ $shipment->eta_date->format('d/m/Y') }}</strong></span>
                        @endif
                    </div>
                </div>

                <!-- Segmented Navigation Tabs (1 tujuan per tab, sentuh min 44px) -->
                <div class="inline-flex p-1 rounded-xl bg-slate-100 dark:bg-white/[0.06] border border-black/[0.05] dark:border-white/[0.08] overflow-x-auto no-scrollbar shrink-0">
                    <button type="button"
                            @click="activeTab = 'tracking'"
                            :class="activeTab === 'tracking' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-medium'"
                            class="px-3.5 min-h-[38px] rounded-lg text-xs whitespace-nowrap transition-colors cursor-pointer inline-flex items-center gap-1.5">
                        <i data-lucide="route" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Pelacakan &amp; Rute</span>
                    </button>
                    <button type="button"
                            @click="activeTab = 'review'"
                            :class="activeTab === 'review' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF] shadow-xs font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-medium'"
                            class="px-3.5 min-h-[38px] rounded-lg text-xs whitespace-nowrap transition-colors cursor-pointer inline-flex items-center gap-1.5">
                        <i data-lucide="file-text" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Review Draft {{ $structuredDraft['docKind'] ?? 'PIB' }}</span>
                        @if($reviewStatus !== 'APPROVED')
                            <span class="w-2 h-2 rounded-full {{ $reviewStatus === 'CHANGES_REQUESTED' ? 'bg-amber-500' : 'bg-[#0284c7]' }}"></span>
                        @endif
                    </button>
                    <button type="button"
                            @click="activeTab = 'documents'"
                            :class="activeTab === 'documents' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-medium'"
                            class="px-3.5 min-h-[38px] rounded-lg text-xs whitespace-nowrap transition-colors cursor-pointer inline-flex items-center gap-1.5">
                        <i data-lucide="receipt" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Dokumen &amp; Tagihan</span>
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

        <!-- TAB 1: PELACAKAN & RUTE (Quiet Stepper + Horizontal Snap Metrics + Armada) -->
        <div x-show="activeTab === 'tracking'" class="space-y-5">
            <!-- Horizontal Snap KPI Slider (Mobile Swipe -> 4-Col Desktop) -->
            <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0">
                <div class="snap-start shrink-0 w-[230px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-2xs">
                    <div class="text-[11px] font-medium text-slate-400">Kontainer</div>
                    <div class="text-base font-bold text-slate-900 dark:text-white font-mono mt-0.5 tabular-nums">{{ (int) $shipment->total_kontainer }} x Kontainer</div>
                    <div class="text-[11px] text-slate-500 font-mono truncate mt-0.5">{{ $shipment->nomor_kontainer ?: 'FCL' }}</div>
                </div>
                <div class="snap-start shrink-0 w-[230px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-2xs">
                    <div class="text-[11px] font-medium text-slate-400">Berat &amp; Kemasan</div>
                    <div class="text-base font-bold text-slate-900 dark:text-white font-mono mt-0.5 tabular-nums">{{ number_format((float) $shipment->total_netto, 2) }} kg</div>
                    <div class="text-[11px] text-slate-500 truncate mt-0.5">{{ (int) $shipment->total_kemasan }} {{ $shipment->jenis_kemasan ?? 'Colli' }} · Bruto {{ number_format((float) $shipment->total_bruto, 2) }} kg</div>
                </div>
                <div class="snap-start shrink-0 w-[230px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-2xs">
                    <div class="text-[11px] font-medium text-slate-400">Nilai Pabean (CIF)</div>
                    <div class="text-base font-bold text-slate-900 dark:text-white font-mono mt-0.5 tabular-nums">{{ $shipment->kode_valuta ?? 'USD' }} {{ number_format((float) $shipment->total_nilai_valuta, 2) }}</div>
                    <div class="text-[11px] text-slate-500 font-mono truncate mt-0.5">Rp {{ number_format((float) $shipment->total_nilai_idr, 0, ',', '.') }}</div>
                </div>
                <div class="snap-start shrink-0 w-[230px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-2xs">
                    <div class="text-[11px] font-medium text-slate-400">Free Time Kontainer</div>
                    <div class="text-base font-bold text-slate-900 dark:text-white font-mono mt-0.5 tabular-nums">{{ $shipment->free_time_days ?? 7 }} Hari Bebas</div>
                    <div class="text-[11px] text-slate-500 font-mono truncate mt-0.5">Batas: {{ $shipment->free_time_expired_at ? $shipment->free_time_expired_at->format('d/m/Y') : '-' }}</div>
                </div>
            </div>

            <!-- Quiet 6-Phase Stepper + Voyage & Armada Details (Whitespace + Hairline Divider) -->
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6 shadow-2xs space-y-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Tahapan Perjalanan Kargo</h2>
                    <span class="text-[11px] font-bold font-mono text-[#0284c7] dark:text-[#0A84FF]">Fase {{ $activePhase + 1 }} / 6</span>
                </div>

                <!-- Quiet Stepper (Snap Swipe on Mobile, 6-Col on Desktop) -->
                <div class="flex gap-4 overflow-x-auto snap-x snap-mandatory no-scrollbar pb-1 lg:grid lg:grid-cols-6 lg:overflow-visible">
                    @foreach($phases as $pIdx => $phase)
                        @php
                            $isDone = $pIdx < $activePhase;
                            $isCurrent = $pIdx === $activePhase;
                        @endphp
                        <div class="snap-start shrink-0 w-[200px] lg:w-auto space-y-2 {{ !$isDone && !$isCurrent ? 'opacity-50' : '' }}">
                            <div class="flex items-center gap-2">
                                <span class="w-6 h-6 rounded-full flex items-center justify-center text-[11px] font-bold font-mono shrink-0 {{ $isCurrent ? 'bg-[#0284c7] text-white' : ($isDone ? 'bg-[#34C759] text-white' : 'bg-slate-100 dark:bg-white/10 text-slate-500') }}">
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
                        <h3 class="text-xs font-bold tracking-normal text-slate-400">Kapal &amp; Pelabuhan</h3>
                        <dl class="grid grid-cols-2 gap-3">
                            <div><dt class="text-[11px] text-slate-400">Pelabuhan Muat (POL)</dt><dd class="font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->pelabuhan_muat ?: '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">Pelabuhan Bongkar (POD)</dt><dd class="font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->pelabuhan_bongkar ?: '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">Kapal / Voyage</dt><dd class="font-mono font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->nama_kapal ?: '-' }} / {{ $shipment->voyage_no ?: '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">Pelayaran</dt><dd class="font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->shippingVendor?->name ?? '-' }}</dd></div>
                        </dl>
                    </div>

                    <div class="space-y-3">
                        <h3 class="text-xs font-bold tracking-normal text-slate-400">Armada Pengiriman &amp; Driver</h3>
                        <dl class="grid grid-cols-2 gap-3">
                            <div><dt class="text-[11px] text-slate-400">Vendor Trucking</dt><dd class="font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->trucking_vendor_name ?? '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">No. Polisi</dt><dd class="font-mono font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->truck_plate_number ?? '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">Nama Driver</dt><dd class="font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->driver_name ?? '-' }}</dd></div>
                            <div><dt class="text-[11px] text-slate-400">No. HP Driver</dt><dd class="font-mono font-semibold text-slate-900 dark:text-white mt-0.5">{{ $shipment->driver_phone ?? '-' }}</dd></div>
                        </dl>
                    </div>
                </div>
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

        <!-- TAB 3: DOKUMEN & TAGIHAN (Grouped Inset Lists, Tanpa Card Nesting Berlebih) -->
        <div x-show="activeTab === 'documents'" x-cloak class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <!-- Left 7 Cols: Billing G3 + Dokumen Resmi + Tagihan -->
            <div class="lg:col-span-7 space-y-5">
                @if($billingCode || $shipment->billing_email_sent_at || $shipment->billing_bpn_file_path || $shipment->billing_bpn_number)
                <div id="billing-bpn" class="p-4 sm:p-5 rounded-2xl bg-slate-900 text-white shadow-sm space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div>
                            <div class="text-[11px] tracking-normal text-slate-400 font-bold">Kode Billing Pabean G3 · {{ $shipment->isBillingPaid() ? 'LUNAS / BPN DITERIMA' : 'SIAP DISETOR' }}</div>
                            <div class="text-xl font-bold font-mono tracking-wider text-[#32D74B] mt-0.5">{{ $billingCode ?? 'MENUNGGU_KODE_BILLING' }}</div>
                            <div class="text-[11px] text-slate-300 mt-1 font-mono">Rp {{ number_format((float) $totalBilling, 0, ',', '.') }} · Batas {{ $shipment->ceisaDocument?->tgl_jatuh_tempo_billing ? \Carbon\Carbon::parse($shipment->ceisaDocument->tgl_jatuh_tempo_billing)->format('d/m/Y') : '3 Hari Kerja' }}</div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <button type="button"
                                    @click="copyToClipboard('{{ $billingCode }}', 'billing')"
                                    class="min-h-[44px] px-3.5 rounded-xl bg-white/10 dark:bg-[#1C1C1E] hover:bg-white/20 text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer">
                                <i data-lucide="copy" class="w-3.5 h-3.5 shrink-0"></i>
                                <span x-text="copiedText === 'billing' ? 'Tersalin!' : 'Salin Kode'">Salin Kode</span>
                            </button>
                            <a href="{{ route('pdf.billing', $shipment->id) }}" target="_blank"
                               class="min-h-[44px] px-3.5 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white text-xs font-semibold inline-flex items-center gap-1.5" rel="noopener noreferrer">
                                <i data-lucide="download" class="w-3.5 h-3.5 shrink-0"></i>
                                <span>PDF</span>
                            </a>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-white/10">
                        @if($shipment->billing_bpn_file_path || $shipment->billing_bpn_number)
                            <div class="text-xs text-[#32D74B] font-semibold flex flex-wrap items-center gap-2">
                                <i data-lucide="check-circle" class="w-4 h-4 shrink-0"></i>
                                <span>BPN Terunggah{{ $shipment->billing_bpn_number ? ' (NTPN: ' . $shipment->billing_bpn_number . ')' : '' }} · {{ $shipment->billing_paid_at?->format('d/m/Y H:i') }}</span>
                            </div>
                        @endif
                        <form action="{{ route('portal.bpn.store', $portalReviewToken) }}" method="POST" enctype="multipart/form-data" class="mt-2.5 flex flex-wrap items-center gap-2 text-xs">
                            @csrf
                            <input type="text" name="bpn_number" placeholder="No. NTPN / BPN (Opsional)" value="{{ $shipment->billing_bpn_number }}"
                                   class="h-10 px-3 rounded-xl bg-white/10 border border-white/15 text-white placeholder:text-slate-400 text-xs font-mono w-full sm:w-48">
                            <input type="file" name="bpn_file" required accept=".pdf,.jpg,.jpeg,.png"
                                   class="text-[11px] text-slate-300 flex-1 min-w-[180px]">
                            <button type="submit" class="min-h-[40px] px-4 rounded-xl bg-[#34C759] hover:bg-[#2EB84F] text-white text-xs font-bold cursor-pointer shrink-0">
                                Upload BPN Billing
                            </button>
                        </form>
                    </div>
                </div>
                @endif

                <!-- Grouped Inset List: Dokumen Resmi -->
                <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] divide-y divide-black/[0.05] dark:divide-white/[0.06] overflow-hidden shadow-2xs">
                    <div class="px-4 py-3 flex items-center justify-between">
                        <h2 class="text-xs font-bold tracking-normal text-slate-500">Dokumen Resmi Kepabeanan</h2>
                    </div>
                    <div class="p-4 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $shipment->jenis_layanan === 'EKSPORT_BC30' ? 'Dokumen PEB (BC 3.0)' : 'Dokumen PIB (BC 2.0)' }}</div>
                            <div class="text-[11px] text-slate-400 font-mono truncate">No. Aju: {{ $shipment->nomor_aju ?: '-' }}</div>
                        </div>
                        <a href="{{ $shipment->jenis_layanan === 'EKSPORT_BC30' ? route('pdf.peb', $shipment->id) : route('pdf.pib', $shipment->id) }}"
                           target="_blank"
                           class="min-h-[40px] px-3.5 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-white/5 text-[#0284c7] dark:text-[#0A84FF] hover:bg-[#0284c7] hover:text-white text-xs font-semibold inline-flex items-center gap-1.5 shrink-0 transition-colors" rel="noopener noreferrer">
                            <i data-lucide="printer" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Cetak PDF</span>
                        </a>
                    </div>
                    <div class="p-4 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 dark:text-white truncate">Delivery Order (DO) Pelayaran</div>
                            <div class="text-[11px] text-slate-400 truncate">{{ $shipment->status_do === 'DO_RELEASED' ? 'DO Telah Rilis Resmi' : 'Proses Penebusan DO' }}</div>
                        </div>
                        <a href="{{ route('pdf.do-request', $shipment->id) }}"
                           target="_blank"
                           class="min-h-[40px] px-3.5 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-white/5 text-slate-700 dark:text-slate-200 hover:bg-slate-900 hover:text-white text-xs font-semibold inline-flex items-center gap-1.5 shrink-0 transition-colors" rel="noopener noreferrer">
                            <i data-lucide="file-text" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Berkas DO</span>
                        </a>
                    </div>
                    <div class="p-4 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 dark:text-white truncate">Surat Jalan &amp; POD</div>
                            <div class="text-[11px] text-slate-400 truncate">{{ $shipment->pod_signed_at ? 'Diterima di Gudang Penerima' : 'Menunggu Pengiriman Armada' }}</div>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/5 text-[11px] font-semibold text-slate-500 shrink-0">
                            {{ $shipment->pod_signed_at ? 'Terverifikasi' : 'Menunggu' }}
                        </span>
                    </div>
                </div>

                <!-- Grouped Inset List: Tagihan Invoice & Pembayaran DO -->
                <div id="do-payment" class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] divide-y divide-black/[0.05] dark:divide-white/[0.06] overflow-hidden shadow-2xs">
                    <div class="px-4 py-3 flex items-center justify-between">
                        <h2 class="text-xs font-bold tracking-normal text-slate-500">Tagihan &amp; Pembayaran ({{ ($clientInvoices ?? collect())->count() }})</h2>
                    </div>
                    @forelse($clientInvoices ?? collect() as $inv)
                        <div class="p-4 flex items-center justify-between gap-3 text-xs">
                            <div class="min-w-0">
                                <div class="font-mono font-bold text-slate-900 dark:text-white truncate">{{ $inv->invoice_no }} <span class="font-normal text-slate-400">({{ $inv->invoice_type ?? 'JASA' }})</span></div>
                                <div class="text-[11px] text-slate-400">Jatuh Tempo: {{ $inv->jatuh_tempo?->format('d/m/Y') ?? '-' }}</div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="font-mono font-bold tabular-nums text-slate-900 dark:text-white">Rp {{ number_format((float) $inv->total_tagihan_idr, 0, ',', '.') }}</div>
                                <span class="text-[11px] font-bold {{ $inv->status === 'PAID' ? 'text-emerald-600' : 'text-amber-600' }}">{{ $inv->status }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="p-4 text-xs text-slate-400">Belum ada invoice diterbitkan untuk proyek ini.</div>
                    @endforelse

                    @foreach($doPaymentRequests ?? collect() as $dp)
                        <div class="p-4 bg-sky-50/40 dark:bg-sky-950/15 space-y-2 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono font-bold text-slate-900 dark:text-white">{{ $dp->request_no }} · Rp {{ number_format((float) $dp->amount_idr, 0, ',', '.') }}</span>
                                <span class="px-2 py-0.5 rounded bg-white dark:bg-black/30 text-[11px] font-bold">{{ $dp->status }}</span>
                            </div>
                            @if($dp->bank_account_info)
                                <div class="text-[11px] text-slate-600 dark:text-slate-300">Rekening Pelayaran: {{ $dp->bank_account_info }}</div>
                            @endif
                            @if($dp->status !== 'PAID' && $dp->status !== 'APPROVED')
                                <form action="{{ route('portal.do-payment.proof', [$portalReviewToken, $dp->id]) }}" method="POST" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2 pt-1">
                                    @csrf
                                    <input type="file" name="proof_file" required class="text-[11px] flex-1 min-w-[180px]">
                                    <button type="submit" class="min-h-[40px] px-4 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white text-xs font-bold cursor-pointer">Upload Bukti DO</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Right 5 Cols: Unggah Berkas + Daftar Berkas -->
            <div class="lg:col-span-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-4 shadow-2xs">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Unggah Berkas Tambahan</h2>

                <form action="{{ route('portal.upload-token', $portalReviewToken) }}" method="POST" enctype="multipart/form-data" class="space-y-3.5">
                    @csrf
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 tracking-normal mb-1">Jenis Dokumen</label>
                        <select name="document_type" required class="w-full h-11 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-xs text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-[#0284c7]/25">
                            <option value="BUKTI_BAYAR_BILLING">BPN / Bukti Bayar Billing Pabean</option>
                            <option value="PACKING_LIST">Packing List (Revisi)</option>
                            <option value="COMMERCIAL_INVOICE">Commercial Invoice (Revisi)</option>
                            <option value="CERTIFICATE_OF_ORIGIN">COO (Form E / Form D / AKFTA)</option>
                            <option value="LARTAS_PERMIT">Izin Teknis / Lartas (PI / LS)</option>
                            <option value="OTHER_SUPPORTING">Dokumen Pendukung Lainnya</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 tracking-normal mb-1">Berkas (PDF, JPG, PNG, XLS · Maks 15MB)</label>
                        <input type="file" name="document_file" required class="w-full p-2.5 rounded-xl border border-dashed border-black/15 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7] file:text-white file:cursor-pointer">
                    </div>

                    <button type="submit" class="w-full sm:w-auto px-6 min-h-[44px] inline-flex items-center justify-center gap-2 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white text-xs font-semibold transition-colors shadow-xs cursor-pointer">
                        <i data-lucide="upload" class="w-4 h-4 shrink-0"></i>
                        <span>Kirim Berkas</span>
                    </button>
                </form>

                @if($shipment->documents && $shipment->documents->count() > 0)
                    <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.06] space-y-2">
                        <div class="text-[11px] font-bold tracking-normal text-slate-400">Berkas Terlampir ({{ $shipment->documents->count() }})</div>
                        <div class="divide-y divide-black/[0.04] dark:divide-white/[0.05] max-h-56 overflow-y-auto">
                            @foreach($shipment->documents as $doc)
                                <div class="py-2 flex items-center justify-between gap-2 text-xs">
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $doc->nama_file ?? $doc->jenis_dokumen }}</div>
                                        <div class="text-[11px] text-slate-400">{{ $doc->created_at?->format('d/m/Y H:i') }}</div>
                                    </div>
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold font-mono shrink-0 {{ $doc->status === 'VERIFIED' ? 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#32D74B]' : 'bg-[#FF9500]/15 text-[#FF9500]' }}">
                                        {{ $doc->status ?? 'DITERIMA' }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

    </main>

    <!-- 3. COMPACT FOOTER & WHATSAPP SUPPORT -->
    <footer class="mt-auto border-t border-black/[0.06] dark:border-white/[0.08] bg-white/75 dark:bg-[#1C1C1E]/75">
        <div class="max-w-[1920px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
            <span class="text-[11px] text-slate-400 dark:text-slate-500 text-center sm:text-left">
                &copy; {{ date('Y') }} PT Agung Trans Solusindo - GENIE ERP Portal Terenkripsi
            </span>
            <a href="https://wa.me/6281234567890?text={{ urlencode('Halo Tim Agung Trans Solusindo, saya ingin menanyakan status pengapalan proyek ' . $shipment->project_no . ' (B/L: ' . $shipment->nomor_bl_awb . ').') }}"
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
