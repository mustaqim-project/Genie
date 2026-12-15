@extends('layouts.app')

@section('title', 'Port Clearance & Trucking (Traffic)')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
<style>
    .leaflet-popup-content-wrapper {
        border-radius: 12px;
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.4);
    }
    .leaflet-container {
        font-family: inherit;
    }
    @keyframes radar-ping {
        75%, 100% {
            transform: scale(2.2);
            opacity: 0;
        }
    }
    .animate-radar-ping {
        animation: radar-ping 1.6s cubic-bezier(0, 0, 0.2, 1) infinite;
    }
</style>
@endpush

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="{{ asset('js/offline-behandle.js') }}"></script>
@endpush

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Port Clearance & Trucking"
        subtitle="Monitoring penjaluran CEISA, pemeriksaan fisik, pengeluaran armada, dan konfirmasi POD."
        badge="Gate Out & POD"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'Operasional'],
            ['label' => 'Traffic & Logistik'],
        ]"
    >
        <x-slot name="actions">
            <span id="offline-behandle-queue-badge" class="hidden inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-[10px] bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30 text-[11px] font-semibold">
                <i data-lucide="cloud-off" class="w-3.5 h-3.5"></i>
                <span>Antrean Foto Offline: <strong id="offline-behandle-queue-count" class="font-mono tabular-nums">0</strong></span>
            </span>
            <button type="button" id="btn-retry-offline-behandle" onclick="window.flushOfflineBehandleQueue && window.flushOfflineBehandleQueue()" class="hidden btn-apple-gray !h-9 !px-3 !text-xs text-[#0284c7]">
                <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                <span>Sinkronkan Antrean</span>
            </button>

            <x-contextual-email-trigger account-code="traffic" linked-module="traffic" linkable-type="App\Models\Shipment" label="Webmail Traffic" />
            <a href="{{ route('core.traffic.ops') }}" class="btn-apple-filled !h-9 !px-3.5 !text-xs">
                <i data-lucide="clipboard-list" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Surat Tugas &amp; Messenger</span>
            </a>

            <x-action-menu label="Lainnya" size="md" :width="220">
                @can('document.view')
                <a href="{{ route('core.document.index') }}" class="action-menu-item">
                    <i data-lucide="layers" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                    <span>Shipment Orders</span>
                </a>
                @endcan
                <a href="{{ route('email-center.index', ['account' => 'traffic', 'compose' => 1, 'linked_module' => 'traffic']) }}" class="action-menu-item">
                    <i data-lucide="mail" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0"></i>
                    <span>Email Center Traffic</span>
                </a>
                <a href="{{ route('core.tracking.index', ['mode' => 'tracking_ops']) }}" class="action-menu-item">
                    <i data-lucide="compass" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                    <span>Cockpit Tracking 11 Pos</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    <div id="offline-behandle-error-notice" role="alert" class="hidden rounded-[14px] bg-[#FF3B30]/10 border border-[#FF3B30]/25 px-4 py-3 text-[12px] text-[#C41E17] dark:text-[#FF453A] flex items-start justify-between gap-3">
        <div class="flex items-start gap-2.5">
            <i data-lucide="alert-circle" class="w-4 h-4 shrink-0 mt-0.5"></i>
            <div>
                <div class="font-bold">Sinkronisasi Foto Behandle Offline Ditolak</div>
                <div id="offline-behandle-error-message" class="mt-0.5 text-[11px]"></div>
            </div>
        </div>
        <button type="button" id="btn-dismiss-offline-behandle-error" onclick="window.clearOfflineBehandleError && window.clearOfflineBehandleError()" class="p-1 rounded-[8px] hover:bg-[#FF3B30]/15 transition-colors cursor-pointer shrink-0" aria-label="Tutup pesan error">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>

    @include('core.partials._eta_alert_panel', [
        'routeName' => 'core.traffic.index',
        'moduleLabel' => 'Tim Traffic',
        'etaAlertSummary' => $etaAlertSummary ?? [],
        'etaAlertShipments' => $etaAlertShipments ?? collect(),
    ])

    <!-- 2. ENTERPRISE KPI SUMMARY STRIP & 4 CUSTOMS CHANNEL FILTER CARDS -->
    @php
        $tsTotal = (int) ($trafficSummary['total'] ?? $shipments->total());
        $tsReady = (int) ($trafficSummary['ready_gate_out'] ?? 0);
        $tsGateOut = (int) ($trafficSummary['gate_out'] ?? 0);
        $tsDelivered = (int) ($trafficSummary['delivered'] ?? 0);
        $tsHijau = (int) ($trafficSummary['hijau'] ?? 0);
        $tsBelumPenjaluran = (int) ($trafficSummary['belum_penjaluran'] ?? 0);
        $tsKuning = (int) ($trafficSummary['kuning'] ?? 0);
        $tsMerah = (int) ($trafficSummary['merah'] ?? 0);
        $tsHold = (int) ($trafficSummary['hold'] ?? 0);
        $activeChannel = strtoupper((string) request('channel', ''));
        $activeStage = strtoupper((string) request('stage', ''));
        $activeTrafficWorkStatus = strtoupper((string) request('work_status', ''));
        $trafficCounts = $trafficWorkStatusCounts ?? [
            'all' => $tsTotal,
            'draft' => (int) ($trafficSummary['draft'] ?? 0),
            'proses' => (int) ($trafficSummary['proses'] ?? 0),
            'selesai' => (int) ($trafficSummary['selesai'] ?? $tsDelivered),
        ];
        $hasTrafficFilters = collect([
            'work_status', 'channel', 'stage', 'jenis', 'search', 'q', 'eta_alert',
            'filter_shipment', 'filter_client', 'filter_armada', 'filter_vessel',
            'eta_from', 'eta_to', 'filter_response', 'filter_do_status', 'filter_nomor_do',
            'filter_sj', 'filter_expense_status',
        ])->contains(fn ($k) => request()->filled($k));
        $trafficCurrentPerPage = (int) request('per_page', 10);
    @endphp

    <section aria-label="Ringkasan kargo traffic"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-[12px]">
            <a href="{{ route('core.traffic.index', request()->except('stage', 'page')) }}"
               class="p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block">
                <div class="text-slate-500 dark:text-slate-400 font-medium">Total Antrian Aktif</div>
                <div class="mt-1 text-[24px] font-semibold text-slate-900 dark:text-white font-mono tabular-nums tracking-tight">{{ number_format($tsTotal) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 truncate">Semua kargo operasional traffic</div>
            </a>
            <a href="{{ route('core.traffic.index', array_merge(request()->except('stage', 'page'), ['stage' => 'READY'])) }}"
               class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block {{ $activeStage === 'READY' ? 'bg-amber-500/[0.06]' : '' }}">
                <div class="text-slate-500 dark:text-slate-400 font-medium">Persiapan &amp; Siap Gate Out</div>
                <div class="mt-1 text-[24px] font-semibold font-mono tabular-nums tracking-tight {{ $tsReady > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($tsReady) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 truncate">Menunggu penugasan truk / SPPB</div>
            </a>
            <a href="{{ route('core.traffic.index', array_merge(request()->except('stage', 'page'), ['stage' => 'GATE_OUT'])) }}"
               class="p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block {{ $activeStage === 'GATE_OUT' ? 'bg-[#0284c7]/[0.06]' : '' }}">
                <div class="text-slate-500 dark:text-slate-400 font-medium">Sedang Jalan (Gate Out)</div>
                <div class="mt-1 text-[24px] font-semibold font-mono tabular-nums tracking-tight {{ $tsGateOut > 0 ? 'text-[#0284c7] dark:text-[#38bdf8]' : 'text-slate-900 dark:text-white' }}">{{ number_format($tsGateOut) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 truncate">Menunggu serah terima POD</div>
            </a>
            <a href="{{ route('core.traffic.index', array_merge(request()->except('stage', 'page'), ['stage' => 'DELIVERED'])) }}"
               class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block {{ $activeStage === 'DELIVERED' ? 'bg-emerald-500/[0.06]' : '' }}">
                <div class="text-slate-500 dark:text-slate-400 font-medium">Selesai Kirim (POD)</div>
                <div class="mt-1 text-[24px] font-semibold font-mono tabular-nums tracking-tight {{ $tsDelivered > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($tsDelivered) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 truncate">Terkonfirmasi gudang penerima</div>
            </a>
        </div>
        <div class="border-t border-black/[0.06] dark:border-white/[0.08] overflow-x-auto no-scrollbar">
            <div class="grid grid-cols-5 min-w-[820px] lg:min-w-0 divide-x divide-black/[0.06] dark:divide-white/[0.08] text-[12px] font-medium">
                <a href="{{ route('core.traffic.index', array_merge(request()->except('channel', 'page'), ['channel' => $activeChannel === 'BELUM_PENJALURAN' ? null : 'BELUM_PENJALURAN'])) }}"
                   class="px-4 py-2.5 flex items-center justify-between gap-2 transition-colors {{ $activeChannel === 'BELUM_PENJALURAN' ? 'bg-slate-500/12 text-slate-900 dark:text-white font-semibold' : 'text-slate-700 dark:text-slate-200 hover:bg-black/[0.02] dark:hover:bg-white/[0.02]' }}">
                    <span class="inline-flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-slate-400"></span>
                        <span>Belum Penjaluran</span>
                    </span>
                    <span class="inline-flex items-center gap-2 font-mono tabular-nums">
                        <span class="font-semibold">{{ $tsBelumPenjaluran }}</span>
                        <span class="text-[11px] font-sans text-slate-400 dark:text-slate-500">Menunggu</span>
                    </span>
                </a>
                <a href="{{ route('core.traffic.index', array_merge(request()->except('channel', 'page'), ['channel' => $activeChannel === 'HIJAU' ? null : 'HIJAU'])) }}"
                   class="px-4 py-2.5 flex items-center justify-between gap-2 transition-colors {{ $activeChannel === 'HIJAU' ? 'bg-[#34C759]/12 text-[#248A3D] dark:text-[#30D158] font-semibold' : 'text-slate-700 dark:text-slate-200 hover:bg-black/[0.02] dark:hover:bg-white/[0.02]' }}">
                    <span class="inline-flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-[#34C759]"></span>
                        <span>Jalur Hijau (SPPB)</span>
                    </span>
                    <span class="inline-flex items-center gap-2 font-mono tabular-nums">
                        <span class="font-semibold">{{ $tsHijau }}</span>
                        <span class="text-[11px] font-sans text-slate-400 dark:text-slate-500">Siap Gate Out</span>
                    </span>
                </a>
                <a href="{{ route('core.traffic.index', array_merge(request()->except('channel', 'page'), ['channel' => $activeChannel === 'KUNING' ? null : 'KUNING'])) }}"
                   class="px-4 py-2.5 flex items-center justify-between gap-2 transition-colors {{ $activeChannel === 'KUNING' ? 'bg-[#FF9500]/12 text-[#B25E00] dark:text-[#FF9F0A] font-semibold' : 'text-slate-700 dark:text-slate-200 hover:bg-black/[0.02] dark:hover:bg-white/[0.02]' }}">
                    <span class="inline-flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-[#FF9500]"></span>
                        <span>Jalur Kuning (SPJK)</span>
                    </span>
                    <span class="inline-flex items-center gap-2 font-mono tabular-nums">
                        <span class="font-semibold">{{ $tsKuning }}</span>
                        <span class="text-[11px] font-sans text-slate-400 dark:text-slate-500">Periksa Dok</span>
                    </span>
                </a>
                <a href="{{ route('core.traffic.index', array_merge(request()->except('channel', 'page'), ['channel' => $activeChannel === 'MERAH' ? null : 'MERAH'])) }}"
                   class="px-4 py-2.5 flex items-center justify-between gap-2 transition-colors {{ $activeChannel === 'MERAH' ? 'bg-[#FF3B30]/12 text-[#C41E17] dark:text-[#FF453A] font-semibold' : 'text-slate-700 dark:text-slate-200 hover:bg-black/[0.02] dark:hover:bg-white/[0.02]' }}">
                    <span class="inline-flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-[#FF3B30]"></span>
                        <span>Jalur Merah (SPJM)</span>
                    </span>
                    <span class="inline-flex items-center gap-2 font-mono tabular-nums">
                        <span class="font-semibold">{{ $tsMerah }}</span>
                        <span class="text-[11px] font-sans text-slate-400 dark:text-slate-500">Behandle Fisik</span>
                    </span>
                </a>
                <a href="{{ route('core.traffic.index', array_merge(request()->except('channel', 'page'), ['channel' => $activeChannel === 'HOLD' ? null : 'HOLD'])) }}"
                   class="px-4 py-2.5 flex items-center justify-between gap-2 transition-colors {{ $activeChannel === 'HOLD' ? 'bg-[#AF52DE]/12 text-[#8E44AD] dark:text-[#BF5AF2] font-semibold' : 'text-slate-700 dark:text-slate-200 hover:bg-black/[0.02] dark:hover:bg-white/[0.02]' }}">
                    <span class="inline-flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-[#AF52DE]"></span>
                        <span>Sengketa / Notul</span>
                    </span>
                    <span class="inline-flex items-center gap-2 font-mono tabular-nums">
                        <span class="font-semibold">{{ $tsHold }}</span>
                        <span class="text-[11px] font-sans text-slate-400 dark:text-slate-500">SPTNP / NPD</span>
                    </span>
                </a>
            </div>
        </div>
    </section>

    <!-- 3. TABLE TRAFFIC WORKFLOW -->
    @php
        $trafficAdvancedFilterKeys = [
            'filter_shipment', 'jenis', 'filter_client', 'filter_armada', 'filter_vessel',
            'eta_from', 'eta_to', 'channel', 'filter_response', 'filter_do_status',
            'filter_nomor_do', 'stage', 'filter_sj', 'filter_expense_status',
        ];
        $trafficActiveAdvCount = collect($trafficAdvancedFilterKeys)->filter(fn ($k) => request()->filled($k))->count();
    @endphp
    <div x-data="{ filtersOpen: {{ $trafficActiveAdvCount > 0 ? 'true' : 'false' }} }"
         class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden flex flex-col">
        {{-- Header & Toolbar Seamless --}}
        <div class="p-4 sm:px-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0">
                <h2 class="font-semibold text-[15px] text-slate-900 dark:text-white truncate">Antrian Pergerakan Kargo &amp; Armada Truk</h2>
                <span class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-white/[0.06] text-[11px] text-slate-600 dark:text-slate-300 font-mono tabular-nums shrink-0">{{ number_format($shipments->total()) }} Kargo</span>
            </div>
            <form id="traffic-filter-form" method="GET" action="{{ route('core.traffic.index') }}" class="flex flex-wrap items-center gap-2 text-[12px]">
                @if(request()->filled('eta_alert'))
                    <input type="hidden" name="eta_alert" value="{{ request('eta_alert') }}">
                @endif
                @if(request()->filled('work_status'))
                    <input type="hidden" name="work_status" value="{{ request('work_status') }}">
                @endif
                <div class="relative min-w-[210px] sm:w-[260px]">
                    <i data-lucide="search" aria-hidden="true" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="text"
                           name="search"
                           aria-label="Cari traffic, nomor AJU, atau kontainer"
                           value="{{ request('search', request('q')) }}"
                           placeholder="Cari proyek, B/L, nopol, supir, HP..."
                           class="w-full min-h-[40px] sm:min-h-[36px] pl-8 pr-3 py-1.5 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <button type="button"
                        @click="filtersOpen = !filtersOpen"
                        :aria-expanded="filtersOpen.toString()"
                        class="inline-flex items-center gap-1.5 min-h-[40px] sm:min-h-[36px] px-3 rounded-xl border text-[12px] font-medium transition-colors cursor-pointer whitespace-nowrap {{ $trafficActiveAdvCount > 0 ? 'bg-[#0284c7]/10 border-[#0284c7]/30 text-[#0284c7] dark:text-[#38bdf8]' : 'bg-slate-50 dark:bg-[#2C2C2E] border-black/10 dark:border-white/15 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/[0.08]' }}">
                    <i data-lucide="sliders-horizontal" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Filter</span>
                    @if($trafficActiveAdvCount > 0)
                        <span class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-[#0284c7] text-white font-mono text-[10px] font-bold tabular-nums">{{ $trafficActiveAdvCount }}</span>
                    @endif
                </button>
                <select name="per_page" aria-label="Baris per halaman" onchange="this.form.submit()" class="min-h-[40px] sm:min-h-[36px] px-2.5 py-1.5 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] font-mono tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    @foreach([10, 25, 50, 100] as $pp)
                        <option value="{{ $pp }}" {{ $trafficCurrentPerPage === $pp ? 'selected' : '' }}>{{ $pp }} / hal</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-apple-tinted !min-h-[36px] !px-3 !text-[12px] cursor-pointer">
                    <i data-lucide="search" aria-hidden="true" class="w-3.5 h-3.5"></i>
                    <span>Cari</span>
                </button>
                @if($hasTrafficFilters)
                    <a href="{{ route('core.traffic.index') }}" class="inline-flex items-center gap-1 min-h-[36px] px-2.5 rounded-xl text-[12px] font-medium text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/[0.08] transition-colors whitespace-nowrap">
                        <i data-lucide="rotate-ccw" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Reset</span>
                    </a>
                @endif
            </form>
        </div>

        {{-- Segmented Tab Status Pekerjaan Traffic --}}
        <div class="px-4 sm:px-5 py-2.5 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-3">
            <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar text-[12px] font-semibold">
                <a href="{{ route('core.traffic.index', request()->except('work_status', 'page')) }}"
                   class="inline-flex items-center gap-1.5 min-h-[36px] sm:min-h-[32px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeTrafficWorkStatus === '' ? 'bg-[#0284c7] text-white border-[#0284c7]' : 'bg-black/[0.02] dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 border-black/[0.08] dark:border-white/12 hover:bg-black/[0.05] dark:hover:bg-white/10' }}">
                    <span>Semua</span>
                    <span class="font-mono tabular-nums text-[11px] {{ $activeTrafficWorkStatus === '' ? 'text-white/90' : 'text-slate-500 dark:text-slate-400' }}">{{ number_format((int) ($trafficCounts['all'] ?? 0)) }}</span>
                </a>
                <a href="{{ route('core.traffic.index', array_merge(request()->except('work_status', 'page'), ['work_status' => 'DRAFT'])) }}"
                   class="inline-flex items-center gap-1.5 min-h-[36px] sm:min-h-[32px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeTrafficWorkStatus === 'DRAFT' ? 'bg-slate-800 dark:bg-slate-100 text-white dark:text-slate-900 border-slate-800 dark:border-slate-100' : 'bg-black/[0.02] dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 border-black/[0.08] dark:border-white/12 hover:bg-black/[0.05] dark:hover:bg-white/10' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeTrafficWorkStatus === 'DRAFT' ? 'bg-slate-300 dark:bg-slate-600' : 'bg-slate-400' }}"></span>
                    <span>Draft</span>
                    <span class="font-mono tabular-nums text-[11px] {{ $activeTrafficWorkStatus === 'DRAFT' ? 'opacity-80' : 'text-slate-500 dark:text-slate-400' }}">{{ number_format((int) ($trafficCounts['draft'] ?? 0)) }}</span>
                </a>
                <a href="{{ route('core.traffic.index', array_merge(request()->except('work_status', 'page'), ['work_status' => 'PROSES'])) }}"
                   class="inline-flex items-center gap-1.5 min-h-[36px] sm:min-h-[32px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeTrafficWorkStatus === 'PROSES' ? 'bg-amber-600 text-white border-amber-600' : 'bg-black/[0.02] dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 border-black/[0.08] dark:border-white/12 hover:bg-amber-50 dark:hover:bg-amber-950/30' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeTrafficWorkStatus === 'PROSES' ? 'bg-white' : 'bg-amber-500' }}"></span>
                    <span>Di Proses</span>
                    <span class="font-mono tabular-nums text-[11px] {{ $activeTrafficWorkStatus === 'PROSES' ? 'text-white/90' : 'text-amber-700 dark:text-amber-300' }}">{{ number_format((int) ($trafficCounts['proses'] ?? 0)) }}</span>
                </a>
                <a href="{{ route('core.traffic.index', array_merge(request()->except('work_status', 'page'), ['work_status' => 'SELESAI'])) }}"
                   class="inline-flex items-center gap-1.5 min-h-[36px] sm:min-h-[32px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeTrafficWorkStatus === 'SELESAI' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-black/[0.02] dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 border-black/[0.08] dark:border-white/12 hover:bg-emerald-50 dark:hover:bg-emerald-950/30' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeTrafficWorkStatus === 'SELESAI' ? 'bg-white' : 'bg-emerald-500' }}"></span>
                    <span>Selesai</span>
                    <span class="font-mono tabular-nums text-[11px] {{ $activeTrafficWorkStatus === 'SELESAI' ? 'text-white/90' : 'text-emerald-700 dark:text-emerald-300' }}">{{ number_format((int) ($trafficCounts['selesai'] ?? 0)) }}</span>
                </a>
            </div>
        </div>

        {{-- Collapsible Filter Lanjutan Panel (Seamless, Tanpa Tumpuk di Header Tabel) --}}
        <div x-show="filtersOpen"
             x-cloak
             class="px-4 sm:px-5 py-4 bg-slate-50/70 dark:bg-white/[0.02] border-b border-black/[0.06] dark:border-white/[0.08] space-y-3 text-[12px]">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div>
                    <label for="trf_filter_shipment" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Proyek / B/L / Kontainer</label>
                    <input id="trf_filter_shipment" type="text" name="filter_shipment" form="traffic-filter-form" value="{{ request('filter_shipment') }}" placeholder="No. Proyek, B/L, Kontainer..."
                           class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label for="trf_filter_jenis" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Jenis Layanan</label>
                    <select id="trf_filter_jenis" name="jenis" form="traffic-filter-form"
                            class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="">PIB &amp; PEB</option>
                        <option value="IMPORT" {{ request('jenis') === 'IMPORT' ? 'selected' : '' }}>BC 2.0 PIB</option>
                        <option value="EXPORT" {{ request('jenis') === 'EXPORT' ? 'selected' : '' }}>BC 3.0 PEB</option>
                    </select>
                </div>
                <div>
                    <label for="trf_filter_client" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Importir / Alamat Tujuan</label>
                    <input id="trf_filter_client" type="text" name="filter_client" form="traffic-filter-form" value="{{ request('filter_client') }}" placeholder="Nama importir atau alamat..."
                           class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label for="trf_filter_armada" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Armada / Supir / No. HP</label>
                    <input id="trf_filter_armada" type="text" name="filter_armada" form="traffic-filter-form" value="{{ request('filter_armada') }}" placeholder="Nopol, Trucking, Supir, HP..."
                           class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label for="trf_filter_vessel" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Kapal / Carrier / TPS</label>
                    <input id="trf_filter_vessel" type="text" name="filter_vessel" form="traffic-filter-form" value="{{ request('filter_vessel') }}" placeholder="Kapal, Voy, Carrier, TPS..."
                           class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Rentang Tanggal ETA</label>
                    <div class="grid grid-cols-2 gap-1.5">
                        <input type="date" name="eta_from" form="traffic-filter-form" value="{{ request('eta_from') }}" title="ETA Dari" aria-label="ETA Dari"
                               class="w-full h-8 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <input type="date" name="eta_to" form="traffic-filter-form" value="{{ request('eta_to') }}" title="ETA Sampai" aria-label="ETA Sampai"
                               class="w-full h-8 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                </div>
                <div>
                    <label for="trf_filter_channel" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Jalur Pabean</label>
                    <select id="trf_filter_channel" name="channel" form="traffic-filter-form"
                            class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="">Semua Jalur</option>
                        <option value="BELUM_PENJALURAN" {{ $activeChannel === 'BELUM_PENJALURAN' ? 'selected' : '' }}>Belum Penjaluran</option>
                        <option value="HIJAU" {{ $activeChannel === 'HIJAU' ? 'selected' : '' }}>HIJAU (SPPB)</option>
                        <option value="KUNING" {{ $activeChannel === 'KUNING' ? 'selected' : '' }}>KUNING (SPJK)</option>
                        <option value="MERAH" {{ $activeChannel === 'MERAH' ? 'selected' : '' }}>MERAH (SPJM)</option>
                        <option value="HOLD" {{ $activeChannel === 'HOLD' ? 'selected' : '' }}>HOLD / NOTUL</option>
                    </select>
                </div>
                <div>
                    <label for="trf_filter_response" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Respon Bea Cukai &amp; Foto</label>
                    <select id="trf_filter_response" name="filter_response" form="traffic-filter-form"
                            class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="">Semua Respon</option>
                        <option value="SPJM" {{ strtoupper((string) request('filter_response')) === 'SPJM' ? 'selected' : '' }}>SPJM</option>
                        <option value="SPPB" {{ strtoupper((string) request('filter_response')) === 'SPPB' ? 'selected' : '' }}>SPPB</option>
                        <option value="NPD" {{ strtoupper((string) request('filter_response')) === 'NPD' ? 'selected' : '' }}>NPD</option>
                        <option value="DNP" {{ strtoupper((string) request('filter_response')) === 'DNP' ? 'selected' : '' }}>DNP</option>
                        <option value="NHI" {{ strtoupper((string) request('filter_response')) === 'NHI' ? 'selected' : '' }}>NHI</option>
                        <option value="HAS_PHOTOS" {{ strtoupper((string) request('filter_response')) === 'HAS_PHOTOS' ? 'selected' : '' }}>Sudah Ada Foto</option>
                        <option value="NO_PHOTOS" {{ strtoupper((string) request('filter_response')) === 'NO_PHOTOS' ? 'selected' : '' }}>Belum Ada Foto</option>
                    </select>
                </div>
                <div>
                    <label for="trf_filter_do_status" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Status Rilis DO</label>
                    <select id="trf_filter_do_status" name="filter_do_status" form="traffic-filter-form"
                            class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="">Semua Status DO</option>
                        <option value="RELEASED" {{ strtoupper((string) request('filter_do_status')) === 'RELEASED' ? 'selected' : '' }}>DO Rilis</option>
                        <option value="NOT_RELEASED" {{ strtoupper((string) request('filter_do_status')) === 'NOT_RELEASED' ? 'selected' : '' }}>DO Proses / Paralel</option>
                    </select>
                </div>
                <div>
                    <label for="trf_filter_nomor_do" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nomor DO</label>
                    <input id="trf_filter_nomor_do" type="text" name="filter_nomor_do" form="traffic-filter-form" value="{{ request('filter_nomor_do') }}" placeholder="Nomor DO pelayaran..."
                           class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label for="trf_filter_stage" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Tahap Pengiriman</label>
                    <select id="trf_filter_stage" name="stage" form="traffic-filter-form"
                            class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="">Semua Tahap</option>
                        <option value="READY" {{ $activeStage === 'READY' ? 'selected' : '' }}>Siap / Proses Gate Out</option>
                        <option value="GATE_OUT" {{ $activeStage === 'GATE_OUT' ? 'selected' : '' }}>Sudah Gate Out (Jalan)</option>
                        <option value="DELIVERED" {{ $activeStage === 'DELIVERED' ? 'selected' : '' }}>Selesai POD (Terkirim)</option>
                        <option value="SPJM" {{ $activeStage === 'SPJM' ? 'selected' : '' }}>SPJM / Jalur Merah</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label for="trf_filter_sj" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">No. Surat Jalan</label>
                        <input id="trf_filter_sj" type="text" name="filter_sj" form="traffic-filter-form" value="{{ request('filter_sj') }}" placeholder="No. SJ..."
                               class="w-full h-8 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                    <div>
                        <label for="trf_filter_expense" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Req Biaya</label>
                        <select id="trf_filter_expense" name="filter_expense_status" form="traffic-filter-form"
                                class="w-full h-8 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                            <option value="">Semua</option>
                            <option value="HAS_EXPENSE" {{ strtoupper((string) request('filter_expense_status')) === 'HAS_EXPENSE' ? 'selected' : '' }}>Ada Req</option>
                            <option value="NONE" {{ strtoupper((string) request('filter_expense_status')) === 'NONE' ? 'selected' : '' }}>Belum</option>
                            <option value="PENDING" {{ strtoupper((string) request('filter_expense_status')) === 'PENDING' ? 'selected' : '' }}>PENDING</option>
                            <option value="APPROVED" {{ strtoupper((string) request('filter_expense_status')) === 'APPROVED' ? 'selected' : '' }}>APPROVED</option>
                            <option value="PAID" {{ strtoupper((string) request('filter_expense_status')) === 'PAID' ? 'selected' : '' }}>PAID</option>
                            <option value="REJECTED" {{ strtoupper((string) request('filter_expense_status')) === 'REJECTED' ? 'selected' : '' }}>REJECTED</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 pt-2 border-t border-black/[0.05] dark:border-white/[0.06]">
                @if($hasTrafficFilters)
                    <a href="{{ route('core.traffic.index') }}" class="inline-flex items-center justify-center h-8 px-3 rounded-xl bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-600 dark:text-slate-300 text-[12px] font-medium hover:bg-slate-100 whitespace-nowrap">
                        Reset
                    </a>
                @endif
                <button type="submit" form="traffic-filter-form" class="btn-apple-filled !min-h-[32px] !px-4 !text-[12px] cursor-pointer whitespace-nowrap">
                    <i data-lucide="filter" aria-hidden="true" class="w-3.5 h-3.5"></i>
                    <span>Terapkan Filter</span>
                </button>
            </div>
        </div>

        <div class="table-responsive overflow-x-auto flex-1">
            <table class="w-full min-w-[900px] text-left text-[13px]">
                <thead class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400 bg-slate-50/80 dark:bg-white/[0.03] border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Shipment &amp; Importir</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Kapal &amp; ETA</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Jalur &amp; Status DO</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Armada &amp; Pengiriman</th>
                        <th scope="col" class="py-3 px-4 text-right whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.06] dark:divide-white/[0.06]">
                    @forelse($shipments as $shp)
                        @php
                            $trafficExpensesSummary = ($shp->expenseRequests ?? collect())->sortByDesc('created_at')->map(fn ($er) => [
                                'id' => (string) $er->id,
                                'request_no' => (string) $er->request_no,
                                'category' => (string) $er->category,
                                'description' => (string) $er->description,
                                'amount_idr' => (float) $er->amount_idr,
                                'status' => (string) $er->status,
                                'payee_name' => (string) ($er->payee_name ?? ''),
                                'payee_account' => (string) ($er->payee_account ?? ''),
                                'attachment_url' => !empty($er->attachment_path) ? route('finance.expenses.file', ['id' => $er->id, 'type' => 'attachment']) : '',
                                'proof_url' => !empty($er->payment_proof_path) ? route('finance.expenses.file', ['id' => $er->id, 'type' => 'proof']) : '',
                            ])->values()->all();
                            $trafficExpensePayload = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->shipment_number ?? $shp->project_no ?? '-'),
                                'bl' => (string) ($shp->nomor_bl_awb ?? $shp->bl_number ?? '-'),
                                'client_name' => (string) ($shp->client->name ?? '-'),
                                'vendor_name' => (string) ($shp->trucking_vendor_name ?: ($shp->shippingVendor?->name ?? '')),
                                'finance_email' => (string) ($financeEmail ?? ''),
                                'expenses' => $trafficExpensesSummary,
                            ];
                            $trafficExpensePayloadJson = htmlspecialchars(json_encode($trafficExpensePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');

                            $canDeleteTrafficPhoto = auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['traffic.process', 'traffic.manage']);
                            $canUploadTrafficPhoto = auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['traffic.behandle', 'traffic.process', 'traffic.manage']);

                            $galleryItems = ($shp->inspectionPhotos ?? collect())
                                ->sortBy(fn ($p) => ($p->taken_at ?? $p->created_at)?->timestamp ?? 0)
                                ->values()
                                ->map(function ($photo) use ($shp, $canDeleteTrafficPhoto) {
                                    $fileName = (string) ($photo->file_name ?: basename((string) $photo->file_path));
                                    $mime = strtolower((string) ($photo->mime_type ?? ''));
                                    $isPdf = str_ends_with(strtolower($fileName), '.pdf') || str_contains($mime, 'pdf');

                                    return [
                                        'id' => (string) $photo->id,
                                        'source' => 'INSPECTION',
                                        'url' => route('core.traffic.inspection-photos.show', ['id' => $shp->id, 'photoId' => $photo->id]),
                                        'stage' => (string) ($photo->stage ?? ''),
                                        'stage_label' => (string) ($photo->stage_label ?? 'Dokumentasi Lapangan'),
                                        'flow_type' => (string) ($photo->flow_type ?: ($shp->type === 'EXPORT' ? 'EXPORT' : 'IMPORT')),
                                        'caption' => trim((string) ($photo->caption ?? '')),
                                        'seal_number' => trim((string) ($photo->seal_number ?? '')),
                                        'file_name' => $fileName,
                                        'is_pdf' => $isPdf,
                                        'taken_at' => ($photo->taken_at ?? $photo->created_at)?->format('d/m/Y') ?? '-',
                                        'uploader' => (string) ($photo->uploader?->name ?? 'Tim Lapangan'),
                                        'delete_url' => $canDeleteTrafficPhoto ? route('core.traffic.inspection-photos.destroy', ['id' => $shp->id, 'photoId' => $photo->id]) : '',
                                    ];
                                })
                                ->all();

                            $podDoc = ($shp->documents ?? collect())->firstWhere('jenis_dokumen', 'POD_SURAT_JALAN');
                            $podFilePath = $podDoc?->file_path ?: ($shp->pod_file_path ?? null);
                            if (!empty($podFilePath)) {
                                $podFileName = (string) ($podDoc?->nama_file ?: basename((string) $podFilePath));
                                $podExt = strtolower(pathinfo((string) $podFilePath, PATHINFO_EXTENSION));
                                $podIsPdf = $podExt !== '' ? ($podExt === 'pdf') : str_ends_with(strtolower($podFileName), '.pdf');
                                $galleryItems[] = [
                                    'id' => 'pod-' . $shp->id,
                                    'source' => 'POD',
                                    'url' => route('core.traffic.pod-file.show', $shp->id),
                                    'stage' => 'POD',
                                    'stage_label' => 'Bukti Serah Terima (POD)',
                                    'flow_type' => $shp->type === 'EXPORT' ? 'EXPORT' : 'IMPORT',
                                    'caption' => trim((string) ($podDoc?->catatan ?: ('Bukti serah terima barang (POD)' . ($shp->pod_signed_at ? ' — diterima ' . $shp->pod_signed_at->format('d/m/Y') : '')))),
                                    'seal_number' => trim((string) ($shp->new_seal_number ?? '')),
                                    'file_name' => $podFileName,
                                    'is_pdf' => $podIsPdf,
                                    'taken_at' => ($shp->pod_signed_at ?? $podDoc?->verified_at ?? $podDoc?->updated_at)?->format('d/m/Y') ?? '-',
                                    'uploader' => 'Konfirmasi POD',
                                    'delete_url' => '',
                                ];
                            }

                            $totalGalleryPhotos = count($galleryItems);
                            $trafficPhotoGalleryPayload = [
                                'shipment_id' => (string) $shp->id,
                                'shipment_number' => (string) ($shp->shipment_number ?? $shp->project_no ?? '-'),
                                'bl_number' => (string) ($shp->bl_number ?? $shp->nomor_bl_awb ?? '-'),
                                'container_no' => (string) ($shp->nomor_kontainer ?? ''),
                                'seal_no' => (string) ($shp->new_seal_number ?? ''),
                                'client_name' => (string) ($shp->client->name ?? '-'),
                                'can_upload' => (bool) $canUploadTrafficPhoto,
                                'photos' => $galleryItems,
                            ];
                            $trafficPhotoGalleryJson = htmlspecialchars(json_encode($trafficPhotoGalleryPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');

                            $trafficWorkMeta = $shp->traffic_work_status_meta;
                            $rawDriverPhone = trim((string) ($shp->driver_phone ?? ''));
                            $waDigits = preg_replace('/\D+/', '', $rawDriverPhone);
                            if ($waDigits !== '' && str_starts_with($waDigits, '0')) {
                                $waDigits = '62' . substr($waDigits, 1);
                            }
                            $driverWaUrl = $waDigits !== '' ? ('https://wa.me/' . $waDigits) : '';

                            $isAir = $shp->is_air_freight;
                            $etaInfo = $shp->eta_status_info;
                            $rawChannel = strtoupper(trim((string) ($shp->customs_channel ?: ($shp->ceisaDocument?->jalur ?? ''))));
                            $channel = in_array($rawChannel, ['HIJAU', 'KUNING', 'MERAH', 'HOLD'], true) ? $rawChannel : '';
                            $isDeliveredState = $shp->traffic_work_status === \App\Models\Shipment::WORK_STATUS_SELESAI;
                            $isGateOutState = !$isDeliveredState && in_array($shp->status, ['GATE_OUT', 'TRAFFIC_GATE_OUT'], true);
                            $shipmentNumberLabel = (string) ($shp->shipment_number ?? $shp->project_no ?? '-');
                            $clientNameLabel = (string) ($shp->client->name ?? '-');
                            $totalOpCosts = (float) $shp->operationCosts->sum('amount');
                            $opCostsJson = htmlspecialchars(json_encode($shp->operationCosts->values(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');

                            $trafficDetailPayload = [
                                'id' => (string) $shp->id,
                                'shipment_number' => $shipmentNumberLabel,
                                'show_url' => route('core.document.show', $shp->id),
                                'service_label' => $shp->jenis_layanan === 'EKSPORT_BC30' ? 'BC 3.0 PEB' : 'BC 2.0 PIB',
                                'work_status_label' => (string) ($trafficWorkMeta['label'] ?? 'Draft'),
                                'work_status_badge' => (string) ($trafficWorkMeta['badge_class'] ?? ''),
                                'work_status_dot' => (string) ($trafficWorkMeta['dot_class'] ?? ''),
                                'status_tahap' => (string) ($shp->status_tahap ?? 'DRAFT'),
                                'bl_number' => (string) ($shp->bl_number ?? $shp->nomor_bl_awb ?? '-'),
                                'container_no' => (string) ($shp->nomor_kontainer ?? '-'),
                                'client_name' => $clientNameLabel,
                                'client_address' => (string) ($shp->client?->address ?? 'Tujuan: Gudang Pabrik'),
                                'is_air' => (bool) $isAir,
                                'vessel_name' => (string) ($shp->nama_kapal ?? ''),
                                'voyage_no' => (string) ($shp->voyage_no ?? ''),
                                'vendor_id' => (string) ($shp->shipping_vendor_id ?? ''),
                                'vendor_name' => (string) ($shp->shippingVendor?->name ?? 'Carrier Belum Ditautkan'),
                                'pol' => (string) ($shp->pelabuhan_muat ?? ''),
                                'pod' => (string) ($shp->pelabuhan_bongkar ?? ''),
                                'tps_location' => (string) ($shp->tps_location ?? ''),
                                'eta_input' => $shp->eta_date ? $shp->eta_date->format('Y-m-d') : '',
                                'ata_input' => $shp->actual_arrival_date ? $shp->actual_arrival_date->format('Y-m-d') : '',
                                'eta_detail' => (string) ($etaInfo['detail'] ?? '-'),
                                'eta_badge_class' => (string) ($etaInfo['badge_class'] ?? ''),
                                'eta_alert_level' => (string) ($etaInfo['alert_level'] ?? ''),
                                'todos_url' => route('todos.index', ['division' => 'TRAFFIC']),
                                'notes' => (string) ($shp->catatan ?? ''),
                                'tracking_links' => $shp->tracking_links ?? [],
                                'channel' => (string) $channel,
                                'spjm' => (bool) $shp->spjm_received,
                                'npd' => (bool) $shp->npd_received,
                                'dnp' => (bool) $shp->dnp_received,
                                'seal_no' => (string) ($shp->new_seal_number ?? ''),
                                'customs_action_url' => route('core.traffic.customs-status', $shp->id),
                                'do_is_released' => (bool) $shp->do_is_released,
                                'do_number' => (string) ($shp->do_number ?? ''),
                                'photo_count' => $totalGalleryPhotos,
                                'is_delivered' => (bool) $isDeliveredState,
                                'is_gate_out' => (bool) $isGateOutState,
                                'shipping_status' => (string) ($shp->status ?? 'DRAFT'),
                                'surat_jalan_number' => (string) ($shp->surat_jalan_number ?? ''),
                                'trucking_vendor_name' => (string) ($shp->trucking_vendor_name ?? ''),
                                'truck_plate_number' => (string) ($shp->truck_plate_number ?? ''),
                                'driver_name' => (string) ($shp->driver_name ?? ''),
                                'driver_phone' => $rawDriverPhone,
                                'driver_wa_url' => $driverWaUrl,
                                'total_operation_costs' => $totalOpCosts,
                                'operation_costs' => $shp->operationCosts->values()->all(),
                                'sj_fcl' => route('pdf.surat-jalan', $shp->id) . '?template=fcl',
                                'sj_lcl' => route('pdf.surat-jalan', $shp->id) . '?template=lcl',
                                'sj_inter_factory' => route('pdf.surat-jalan', $shp->id) . '?template=inter_factory',
                                'sj_empty_depo' => route('pdf.surat-jalan', $shp->id) . '?template=empty_depo',
                                'expense_payload' => $trafficExpensePayload,
                                'gallery_payload' => $trafficPhotoGalleryPayload,
                            ];
                            $trafficDetailPayloadJson = htmlspecialchars(json_encode($trafficDetailPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                        @endphp
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors align-middle">
                            {{-- Col 1: Shipment & Importir (2 baris ringkas) --}}
                            <td class="py-3 px-4 min-w-[215px]">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <a href="{{ route('core.document.show', $shp->id) }}" class="font-mono font-bold text-[#0284c7] dark:text-[#38bdf8] hover:underline tabular-nums">{{ $shipmentNumberLabel }}</a>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10.5px] font-semibold {{ $trafficWorkMeta['badge_class'] }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $trafficWorkMeta['dot_class'] }}"></span>
                                        <span>{{ $trafficWorkMeta['label'] }}</span>
                                    </span>
                                </div>
                                <div class="text-[12px] text-slate-600 dark:text-slate-300 mt-0.5 flex items-center gap-1.5 min-w-0">
                                    <span class="font-medium truncate max-w-[165px]" title="{{ $clientNameLabel }}">{{ $clientNameLabel }}</span>
                                    <span class="text-slate-300 dark:text-slate-600" aria-hidden="true">&middot;</span>
                                    <span class="font-mono text-[11.5px] text-slate-500 dark:text-slate-400 truncate tabular-nums">BL: {{ $shp->bl_number ?? '-' }}</span>
                                </div>
                            </td>

                            {{-- Col 2: Kapal & ETA (2 baris ringkas) --}}
                            <td class="py-3 px-4 min-w-[195px]">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <i data-lucide="{{ $isAir ? 'plane' : 'anchor' }}" aria-hidden="true" class="w-3.5 h-3.5 {{ $isAir ? 'text-indigo-600 dark:text-indigo-400' : 'text-[#0284c7]' }} shrink-0"></i>
                                    <span class="font-medium text-slate-900 dark:text-white text-[12.5px] truncate max-w-[160px]" title="{{ $shp->nama_kapal ?: ($isAir ? 'Penerbangan' : 'Kapal Belum Diset') }}">
                                        {{ $shp->nama_kapal ?: ($isAir ? 'Penerbangan' : 'Kapal Belum Diset') }}
                                    </span>
                                    @if($shp->voyage_no)
                                        <span class="px-1.5 py-0.5 rounded bg-black/5 dark:bg-white/10 font-mono text-[10.5px] text-slate-600 dark:text-slate-300 shrink-0">{{ $shp->voyage_no }}</span>
                                    @endif
                                </div>
                                <div class="mt-0.5 flex items-center gap-1.5 flex-wrap">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold font-mono {{ $etaInfo['badge_class'] }}">
                                        <span>{{ $etaInfo['detail'] }}</span>
                                    </span>
                                    @if($shp->tps_location)
                                        <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400 truncate max-w-[110px]" title="{{ $shp->tps_location }}">{{ $shp->tps_location }}</span>
                                    @endif
                                </div>
                            </td>

                            {{-- Col 3: Jalur & Status DO (2 baris ringkas) --}}
                            <td class="py-3 px-4 min-w-[180px]">
                                <div class="flex flex-wrap items-center gap-1">
                                    @if($channel !== '')
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold font-mono {{ $channel === 'HIJAU' ? 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158]' : ($channel === 'MERAH' ? 'bg-[#FF3B30]/15 text-[#C41E17] dark:text-[#FF453A]' : ($channel === 'HOLD' ? 'bg-[#AF52DE]/15 text-[#8E44AD] dark:text-[#BF5AF2]' : 'bg-[#FF9500]/15 text-[#B25E00] dark:text-[#FF9F0A]')) }}">
                                            JALUR {{ $channel }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300">
                                            Belum Penjaluran
                                        </span>
                                    @endif
                                    @if($shp->spjm_received)
                                        <span class="px-1.5 py-0.5 rounded text-[10.5px] font-bold bg-[#FF3B30]/15 text-[#FF3B30]">SPJM</span>
                                    @endif
                                    @if($shp->npd_received)
                                        <span class="px-1.5 py-0.5 rounded text-[10.5px] font-bold bg-[#FF9500]/15 text-[#FF9500]">NPD</span>
                                    @endif
                                    @if($shp->dnp_received)
                                        <span class="px-1.5 py-0.5 rounded text-[10.5px] font-bold bg-[#FF9500]/15 text-[#FF9500]">DNP</span>
                                    @endif
                                </div>
                                <div class="mt-0.5 font-mono text-[11px]">
                                    @if($shp->do_is_released)
                                        <span class="text-[#248A3D] dark:text-[#30D158] font-bold inline-flex items-center gap-1">
                                            <i data-lucide="check" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                            <span>RILIS ({{ $shp->do_number ?: 'DO Valid' }})</span>
                                        </span>
                                    @else
                                        <span class="text-amber-600 dark:text-amber-400 font-semibold inline-flex items-center gap-1" title="Tim DO &amp; Traffic berjalan paralel tanpa saling mengunci">
                                            <i data-lucide="clock" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                            <span>PARALEL (DO PROSES)</span>
                                        </span>
                                    @endif
                                </div>
                            </td>

                            {{-- Col 4: Armada & Pengiriman (2 baris ringkas) --}}
                            <td class="py-3 px-4 min-w-[195px]">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    @if($isDeliveredState)
                                        <span class="inline-flex items-center gap-1 text-[#248A3D] dark:text-[#30D158] font-semibold text-[11px] bg-[#34C759]/15 px-2 py-0.5 rounded-full">
                                            <i data-lucide="check-circle" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                            <span>Kargo Selesai (POD)</span>
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold font-mono {{ $isGateOutState ? 'bg-[#0284c7]/15 text-[#0284c7] dark:text-[#38bdf8]' : 'bg-black/[0.06] dark:bg-white/[0.08] text-black/70 dark:text-white/70' }}">
                                            {{ $shp->status }}
                                        </span>
                                    @endif
                                    @if($totalGalleryPhotos > 0)
                                        <span class="inline-flex items-center gap-1 text-[11px] font-mono text-sky-600 dark:text-sky-400">
                                            <i data-lucide="images" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                            <span>{{ $totalGalleryPhotos }}</span>
                                        </span>
                                    @endif
                                </div>
                                <div class="mt-0.5 text-[11.5px] text-slate-600 dark:text-slate-300 truncate max-w-[220px]">
                                    @if($shp->truck_plate_number || $shp->driver_name)
                                        <span class="font-mono font-semibold text-slate-800 dark:text-slate-100">{{ $shp->truck_plate_number ?: '-' }}</span>
                                        <span class="text-slate-400">&middot;</span>
                                        <span>{{ $shp->driver_name ?: 'Supir belum diset' }}</span>
                                    @else
                                        <span class="text-slate-400 dark:text-slate-500">Armada belum diset</span>
                                    @endif
                                </div>
                            </td>

                            {{-- Col 5: Aksi (Detail + 1 Primary + Contextual Menu) --}}
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            data-traffic-detail="{!! $trafficDetailPayloadJson !!}"
                                            onclick="openTrafficDetailModalFromBtn(this)"
                                            class="btn-apple-gray !h-8 !px-2.5 !text-[12px] cursor-pointer">
                                        <i data-lucide="eye" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                        <span>Detail</span>
                                    </button>

                                    @if($isGateOutState && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['traffic.process', 'traffic.manage'])))
                                        <button type="button"
                                                data-shipment-id="{{ $shp->id }}"
                                                data-shipment-number="{{ $shipmentNumberLabel }}"
                                                onclick="openPodModal(this.dataset.shipmentId, this.dataset.shipmentNumber)"
                                                class="btn-apple-filled !bg-[#34C759] hover:!bg-[#248A3D] !h-8 !px-3 !text-[11px] cursor-pointer">
                                            <i data-lucide="check" aria-hidden="true" class="w-3.5 h-3.5"></i>
                                            <span>Konfirmasi POD</span>
                                        </button>
                                    @elseif(!$isDeliveredState && !$isGateOutState && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['traffic.gateout', 'traffic.manage'])))
                                        <button type="button"
                                                data-shipment-id="{{ $shp->id }}"
                                                data-shipment-number="{{ $shipmentNumberLabel }}"
                                                data-client="{{ $clientNameLabel }}"
                                                data-destination="{{ $shp->client?->address ?? '' }}"
                                                data-vendor="{{ $shp->trucking_vendor_name ?? '' }}"
                                                data-plate="{{ $shp->truck_plate_number ?? '' }}"
                                                data-driver-name="{{ $shp->driver_name ?? '' }}"
                                                data-driver-phone="{{ $shp->driver_phone ?? '' }}"
                                                data-surat-jalan="{{ $shp->surat_jalan_number ?? '' }}"
                                                onclick="openGateOutModalFromBtn(this)"
                                                class="btn-apple-filled !h-8 !px-3 !text-[11px] cursor-pointer">
                                            <i data-lucide="truck" aria-hidden="true" class="w-3.5 h-3.5"></i>
                                            <span>Gate Out</span>
                                        </button>
                                    @else
                                        <button type="button"
                                                data-traffic-photos="{!! $trafficPhotoGalleryJson !!}"
                                                onclick="openTrafficPhotoGalleryFromBtn(this)"
                                                class="btn-apple-tinted !h-8 !px-2.5 !text-[11px] cursor-pointer">
                                            <i data-lucide="images" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Foto ({{ $totalGalleryPhotos }})</span>
                                        </button>
                                    @endif

                                    <x-action-menu :width="264" title="Opsi Traffic & Surat Jalan">
                                        <button type="button"
                                                data-traffic-detail="{!! $trafficDetailPayloadJson !!}"
                                                onclick="openTrafficDetailModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="eye" aria-hidden="true" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                                            <span>Lihat Detail Lengkap</span>
                                        </button>
                                        @canany(['traffic.process', 'traffic.manage'])
                                        <button type="button"
                                                data-traffic-detail="{!! $trafficDetailPayloadJson !!}"
                                                onclick="openVesselTrackingFromDetailBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item text-[#0284c7] dark:text-[#38bdf8]">
                                            <i data-lucide="radar" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Live Radar &amp; Atur ETA</span>
                                        </button>
                                        <button type="button"
                                                onclick="openCustomsStatusModal('{{ route('core.traffic.customs-status', $shp->id) }}', '{{ $shipmentNumberLabel }}', '{{ $channel }}')"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="shield" aria-hidden="true" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i>
                                            <span>Atur Jalur Pabean</span>
                                        </button>
                                        @endcanany
                                        <button type="button"
                                                data-traffic-photos="{!! $trafficPhotoGalleryJson !!}"
                                                onclick="openTrafficPhotoGalleryFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="images" aria-hidden="true" class="w-3.5 h-3.5 text-sky-600 shrink-0"></i>
                                            <span>Lihat Hasil Foto ({{ $totalGalleryPhotos }})</span>
                                        </button>
                                        @if($isGateOutState && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['traffic.gateout', 'traffic.manage'])))
                                            <button type="button"
                                                    data-shipment-id="{{ $shp->id }}"
                                                    data-shipment-number="{{ $shipmentNumberLabel }}"
                                                    data-client="{{ $clientNameLabel }}"
                                                    data-destination="{{ $shp->client?->address ?? '' }}"
                                                    data-vendor="{{ $shp->trucking_vendor_name ?? '' }}"
                                                    data-plate="{{ $shp->truck_plate_number ?? '' }}"
                                                    data-driver-name="{{ $shp->driver_name ?? '' }}"
                                                    data-driver-phone="{{ $shp->driver_phone ?? '' }}"
                                                    data-surat-jalan="{{ $shp->surat_jalan_number ?? '' }}"
                                                    onclick="openGateOutModalFromBtn(this)"
                                                    @click="open = false"
                                                    class="action-menu-item">
                                                <i data-lucide="truck" aria-hidden="true" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                                                <span>Update Armada &amp; No. HP Supir</span>
                                            </button>
                                        @endif
                                        @canany(['traffic.process', 'traffic.manage', 'traffic.gateout'])
                                        <button type="button"
                                                data-traffic-expense="{!! $trafficExpensePayloadJson !!}"
                                                onclick="openTrafficExpenseModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item text-sky-600 dark:text-sky-400">
                                            <i data-lucide="wallet" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Req Biaya ke Finance</span>
                                        </button>
                                        @endcanany
                                        <button type="button"
                                                data-shipment-id="{{ $shp->id }}"
                                                data-shipment-number="{{ $shipmentNumberLabel }}"
                                                data-costs="{!! $opCostsJson !!}"
                                                data-vendor="{{ $shp->trucking_vendor_name ?? '' }}"
                                                onclick="openCostRecapModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="receipt" aria-hidden="true" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                                            <span>Biaya: Rp {{ number_format($totalOpCosts, 0, ',', '.') }}</span>
                                        </button>
                                        @canany(['traffic.behandle', 'traffic.process', 'traffic.manage'])
                                        <button type="button"
                                                data-shipment-id="{{ $shp->id }}"
                                                data-shipment-number="{{ $shipmentNumberLabel }}"
                                                data-container="{{ $shp->nomor_kontainer ?? '' }}"
                                                data-seal="{{ $shp->new_seal_number ?? '' }}"
                                                onclick="openPhotoInspectionModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="camera" aria-hidden="true" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                                            <span>Foto SPJM / Segel</span>
                                        </button>
                                        @endcanany

                                        <div class="action-menu-divider"></div>

                                        <div class="px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                            Cetak Surat Jalan
                                        </div>
                                        <a href="{{ route('pdf.surat-jalan', $shp->id) }}?template=fcl" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="container" aria-hidden="true" class="w-3.5 h-3.5 text-blue-500 shrink-0"></i>
                                            <span>Template 1: Kontainer FCL</span>
                                        </a>
                                        <a href="{{ route('pdf.surat-jalan', $shp->id) }}?template=lcl" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="package" aria-hidden="true" class="w-3.5 h-3.5 text-amber-500 shrink-0"></i>
                                            <span>Template 2: LCL / Air Freight</span>
                                        </a>
                                        <a href="{{ route('pdf.surat-jalan', $shp->id) }}?template=inter_factory" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="factory" aria-hidden="true" class="w-3.5 h-3.5 text-emerald-500 shrink-0"></i>
                                            <span>Template 3: Antar Pabrik KB</span>
                                        </a>
                                        <a href="{{ route('pdf.surat-jalan', $shp->id) }}?template=empty_depo" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="archive-restore" aria-hidden="true" class="w-3.5 h-3.5 text-purple-500 shrink-0"></i>
                                            <span>Template 4: Pengembalian Empty</span>
                                        </a>
                                    </x-action-menu>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-12 text-center text-black/40 dark:text-white/40 text-[13px]">
                                <i data-lucide="truck" class="w-8 h-8 mx-auto mb-2 opacity-50"></i>
                                <div>Belum ada shipment pada antrian Tim Traffic.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-black/5 dark:border-white/5">
            {{ $shipments->links() }}
        </div>
    </div>

</div>

<!-- Modal Live Tracking Pelayaran & Penerbangan (Monitoring ETA Pos 5) -->
<div id="modal-vessel-tracking" role="dialog" aria-modal="true" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-vessel-tracking').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-lg w-full sm:max-w-[94vw] lg:max-w-4xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px] space-y-4">
        
        <!-- Modal Header -->
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center shrink-0">
                    <i data-lucide="radar" class="w-5 h-5 text-[#0284c7]"></i>
                </div>
                <div>
                    <h3 class="text-[16px] font-bold text-black dark:text-white flex items-center gap-2">
                        <span>Live Tracking Pelayaran &amp; Penerbangan</span>
                    </h3>
                    <p class="text-[11px] text-black/50 dark:text-white/50" id="trk_modal_subtitle">
                        Monitoring posisi armada, konfirmasi jadwal kedatangan (ETA) &amp; waktu sandar (ATA)
                    </p>
                </div>
            </div>
            <button type="button" onclick="document.getElementById('modal-vessel-tracking').classList.add('hidden')" class="p-1 rounded-[8px] text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors cursor-pointer">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <!-- 1. LIVE RADAR SATELLITE INTERACTIVE MAP (LEAFLET ENGINE) -->
        <div class="space-y-2">
            <div class="relative rounded-2xl overflow-hidden border border-slate-700/70 shadow-lg bg-slate-950">
                <!-- Map Leaflet Canvas -->
                <div id="vessel_live_leaflet_map" class="w-full h-[250px] bg-slate-950" style="z-index: 1;"></div>
                
                <!-- Map Top-Left Overlay Pill: Status Live Sensor -->
                <div class="absolute top-2.5 left-2.5 z-[10] flex items-center gap-2 px-3 py-1 rounded-full bg-slate-900/90 backdrop-blur-md border border-white/10 text-white shadow-sm">
                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                    <span class="font-mono text-[11px] font-semibold text-emerald-300" id="radar_overlay_mode_badge">LIVE AIS RADAR</span>
                </div>

                <!-- Map Top-Right Button: Re-Ping Transponder -->
                <div class="absolute top-2.5 right-2.5 z-[10]">
                    <button type="button" 
                            id="btn_live_detect_arrival" 
                            onclick="triggerLiveArrivalDetection()" 
                            class="px-3 py-1 rounded-full bg-slate-900/90 hover:bg-slate-800 text-sky-400 hover:text-white backdrop-blur-md border border-white/10 text-[11px] font-semibold flex items-center gap-1.5 transition-colors cursor-pointer shadow-lg active:scale-95">
                        <i data-lucide="radio" class="w-3.5 h-3.5" id="icon_live_detect_btn"></i>
                        <span id="text_live_detect_btn">Re-Ping Posisi</span>
                    </button>
                </div>

                <!-- Map Bottom Overlay: Lokasi Terkini & Koordinat Geografis -->
                <div class="absolute bottom-2.5 left-2.5 right-2.5 z-[10] flex items-center justify-between px-3.5 py-1.5 rounded-xl bg-slate-900/95 backdrop-blur-md border border-white/10 text-white text-[11px] shadow-lg">
                    <div class="flex items-center gap-2 truncate">
                        <i data-lucide="map-pin" class="w-3.5 h-3.5 text-rose-400 shrink-0"></i>
                        <span class="font-semibold text-slate-200 truncate" id="radar_overlay_location_label">Mendeteksi koordinat kapal/pesawat...</span>
                    </div>
                    <div class="font-mono text-[11px] text-sky-300 shrink-0 ml-2 font-bold" id="radar_overlay_coordinates">Scanning transponder...</div>
                </div>
            </div>
        </div>

        <!-- 2. KARTU TELEMETRI STATUS SARANA PENGANGKUT (Apple HIG Neutral Dark Telemetry) -->
        <div id="box_live_detect_result" class="p-4 rounded-2xl bg-[#1C1C1E] text-white space-y-3.5 border border-white/10 shadow-sm">
            <!-- Header Kartu: Status Operasional & Badge -->
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <div id="res_live_icon_container" class="w-9 h-9 rounded-xl bg-sky-500/20 text-sky-400 flex items-center justify-center shrink-0 border border-sky-400/20">
                        <i data-lucide="ship" class="w-4 h-4" id="res_live_type_icon"></i>
                    </div>
                    <div>
                        <div class="font-bold text-[13px] sm:text-sm text-white flex items-center gap-2" id="res_live_status_title">
                            <span>Mendeteksi Lokasi &amp; Status Armada...</span>
                        </div>
                        <div class="text-[11px] text-slate-300" id="res_live_explanation">
                            Menghubungi satelit AIS &amp; transponder pelayaran internasional...
                        </div>
                    </div>
                </div>
                <span id="res_live_badge" class="px-2.5 py-1 rounded-full text-[11px] font-bold font-mono bg-sky-500/20 text-sky-300 border border-sky-500/40">
                    Scanning Radar
                </span>
            </div>

            <!-- Progress Perjalanan: Origin -> Current Position -> Destination -->
            <div class="space-y-1.5 pt-0.5">
                <div class="flex items-center justify-between text-[11px] font-medium text-slate-300">
                    <span class="flex items-center gap-1.5" id="res_live_origin_label">
                        <i data-lucide="anchor" class="w-3 h-3 text-sky-400"></i>
                        <span class="truncate max-w-[130px] sm:max-w-[200px]" id="res_origin_text">POL (Pelabuhan Muat)</span>
                    </span>
                    <span class="font-mono text-emerald-400 font-bold" id="res_live_progress_text">Progress --%</span>
                    <span class="flex items-center gap-1.5 justify-end" id="res_live_dest_label">
                        <span class="truncate max-w-[130px] sm:max-w-[200px]" id="res_dest_text">POD (Tujuan)</span>
                        <i data-lucide="map-pin" class="w-3 h-3 text-emerald-400"></i>
                    </span>
                </div>
                <div class="w-full h-2 rounded-full bg-slate-800/90 overflow-hidden border border-white/10">
                    <div id="res_live_progress_bar" class="h-full bg-[#0A84FF] transition-[width] duration-700 rounded-full" style="width: 0%"></div>
                </div>
            </div>

            <!-- 4 Indikator Telemetri Kunci -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-0.5 font-mono text-[11px]">
                <div class="p-2.5 rounded-xl bg-white/[0.04] border border-white/5">
                    <div class="text-slate-400 text-[11px]">Sarana Pengangkut</div>
                    <div id="res_live_vessel_name" class="font-bold text-white truncate">-</div>
                </div>
                <div class="p-2.5 rounded-xl bg-white/[0.04] border border-white/5">
                    <div class="text-slate-400 text-[11px]">Kecepatan Terkini</div>
                    <div id="res_live_speed" class="font-bold text-sky-300">-</div>
                </div>
                <div class="p-2.5 rounded-xl bg-white/[0.04] border border-white/5">
                    <div class="text-slate-400 text-[11px]">Sisa Jarak ke Tujuan</div>
                    <div id="res_live_dist" class="font-bold text-indigo-300">-</div>
                </div>
                <div class="p-2.5 rounded-xl bg-white/[0.04] border border-white/5">
                    <div class="text-slate-400 text-[11px]">Estimasi Tiba (ETA)</div>
                    <div id="res_live_eta" class="font-bold text-emerald-400 truncate">-</div>
                </div>
            </div>
        </div>

        <!-- 3. TAUTAN CADANGAN RADAR SATELLITE (MarineTraffic, VesselFinder, dll) -->
        <details class="group rounded-xl border border-black/10 dark:border-white/10 bg-slate-50/60 dark:bg-white/[0.02] p-3 text-xs">
            <summary class="font-semibold text-black dark:text-white cursor-pointer flex items-center justify-between select-none">
                <span class="flex items-center gap-1.5 text-sky-600 dark:text-sky-400">
                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                    <span>Tautan Satelit Eksternal (MarineTraffic, VesselFinder, Official Carrier)</span>
                </span>
                <span class="text-[11px] text-black/40 dark:text-white/40 group-open:rotate-180 transition-transform">▼</span>
            </summary>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 pt-2.5" id="trk_radar_buttons_container">
                <!-- Dynamic Radar Buttons generated by JS -->
            </div>
        </details>

        <!-- Form Update Data Tracking & Tanggal ETA/ATA -->
        <form id="form-vessel-tracking" action="" method="POST" class="space-y-4">
            @csrf

            <!-- Toggle Pilihan Moda: Pelayaran (Sea) vs Penerbangan (Air) -->
            <div>
                <label class="block font-semibold text-black dark:text-white mb-1.5 text-[12px]">Moda Pengangkutan Utama</label>
                <div class="grid grid-cols-2 gap-2 text-xs font-semibold">
                    <button type="button" id="trk_btn_mode_sea" onclick="switchTrkMode(false)" class="p-2.5 rounded-xl border flex items-center justify-center gap-2 transition-colors cursor-pointer">
                        <i data-lucide="anchor" class="w-4 h-4"></i>
                        <span>Pelayaran (Laut / Kapal)</span>
                    </button>
                    <button type="button" id="trk_btn_mode_air" onclick="switchTrkMode(true)" class="p-2.5 rounded-xl border flex items-center justify-center gap-2 transition-colors cursor-pointer">
                        <i data-lucide="plane" class="w-4 h-4"></i>
                        <span>Penerbangan (Udara / Pesawat)</span>
                    </button>
                </div>
            </div>

            <!-- Identitas Sarana Pengangkut -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]" id="trk_lbl_vessel">Nama Kapal / Sarana Pengangkut</label>
                    <input type="text" name="nama_kapal" id="trk_input_vessel" required placeholder="Contoh: MV WAN HAI 315 atau EVER GIVEN" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                </div>
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]" id="trk_lbl_voyage">Nomor Voyage / Flight No</label>
                    <input type="text" name="voyage_no" id="trk_input_voyage" placeholder="Contoh: 042N atau GA-872" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] font-mono focus:outline-none focus:border-[#0284c7]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Pelayaran / Maskapai (Carrier)</label>
                    <select name="shipping_vendor_id" id="trk_input_vendor_id" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                        <option value="">-- Pilih Vendor Pelayaran / Airline --</option>
                        @if(isset($shippingVendors))
                            @foreach($shippingVendors->where('vendor_type', 'SHIPPING_LINE') as $v)
                                <option value="{{ $v->id }}">{{ $v->name }} {{ $v->code ? '[' . $v->code . ']' : '' }}</option>
                            @endforeach
                        @endif
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Nomor B/L atau Master AWB</label>
                    <input type="text" name="nomor_bl_awb" id="trk_input_bl" placeholder="Contoh: WHS1029384 atau 126-98765432" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] font-mono focus:outline-none focus:border-[#0284c7]">
                </div>
            </div>

            <!-- Rute Muat & Bongkar + Lokasi Terminal TPS -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Pelabuhan Muat (POL)</label>
                    <input type="text" name="pelabuhan_muat" id="trk_input_pol" placeholder="Misal: SHANGHAI (CNSHA)" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                </div>
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Pelabuhan Bongkar (POD)</label>
                    <input type="text" name="pelabuhan_bongkar" id="trk_input_pod" placeholder="Misal: TANJUNG PRIOK (IDTPP)" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                </div>
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Terminal TPS / Dermaga</label>
                    <input type="text" name="tps_location" id="trk_input_tps" placeholder="Misal: JICT 1, Koja, NPCT 1, Soetta Cargo" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                </div>
            </div>

            <!-- Jadwal Kedatangan: ETA & ATA -->
            <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/10 dark:border-white/10 space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="font-bold text-black dark:text-white text-[12px] flex items-center gap-1.5">
                                <i data-lucide="calendar" class="w-3.5 h-3.5 text-[#0284c7]"></i>
                                <span>Perkiraan Waktu Tiba (ETA)</span>
                            </label>
                            <span class="text-[11px] text-slate-400">Jadwal Est.</span>
                        </div>
                        <input type="date" name="eta_date" id="trk_input_eta" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] font-mono focus:outline-none focus:border-[#0284c7]">
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="font-bold text-black dark:text-white text-[12px] flex items-center gap-1.5">
                                <i data-lucide="check-circle" class="w-3.5 h-3.5 text-emerald-600"></i>
                                <span>Kedatangan Aktual (ATA / Sandar)</span>
                            </label>
                            <button type="button" onclick="setArrivalNow()" class="text-[11px] font-semibold text-emerald-600 hover:text-emerald-700 hover:underline cursor-pointer">
                                + Tiba / Sandar Hari Ini
                            </button>
                        </div>
                        <input type="date" name="actual_arrival_date" id="trk_input_ata" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] font-mono focus:outline-none focus:border-[#0284c7]">
                    </div>
                </div>
            </div>

            <!-- Catatan Lapangan / Posisi Terakhir -->
            <div>
                <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Catatan Posisi Kargo / Info Pelayaran</label>
                <textarea name="catatan" id="trk_input_notes" rows="2" placeholder="Catatan posisi kargo (misal: Kapal lego jangkar di Teluk Jakarta, rencana sandar dermaga 02 JICT pukul 20:00 WIB)..." class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[12px] focus:outline-none focus:border-[#0284c7]"></textarea>
            </div>

            <!-- Modal Action Buttons -->
            <div class="pt-3 border-t border-black/5 dark:border-white/5 flex items-center justify-end space-x-2">
                <button type="button" onclick="document.getElementById('modal-vessel-tracking').classList.add('hidden')" class="btn-apple-gray !h-9 text-[12px]">
                    Batal
                </button>
                @canany(['traffic.process', 'traffic.manage'])
                <button type="submit" class="btn-apple-filled !bg-[#0284c7] hover:!bg-[#0066D6] !h-9 text-[12px] inline-flex items-center gap-1.5">
                    <i data-lucide="check" class="w-4 h-4"></i>
                    <span>Simpan Jadwal ETA &amp; Data Tracking</span>
                </button>
                @endcanany
            </div>
        </form>
    </div>
</div>

<!-- Modal Gate Out TPS & Pemilihan Vendor Trucking (Apple HIG) -->
<div id="modal-gate-out" role="dialog" aria-modal="true" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-gate-out').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="w-12 h-1.5 bg-black/10 dark:bg-white/10 rounded-full mx-auto mb-4 sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <div>
                <h3 class="text-[16px] font-bold text-black dark:text-white">Pilih Vendor Trucking &amp; Gate Out TPS</h3>
                <p class="text-[11px] text-black/50 dark:text-white/50">Penugasan armada pengiriman dari pelabuhan menuju gudang klien</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-gate-out').classList.add('hidden')" class="p-1 rounded-[8px] text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors cursor-pointer">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <form id="form-gate-out" action="" method="POST" class="space-y-3.5">
            @csrf
            <!-- 1. Vendor Trucking -->
            <div>
                <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Vendor Trucking / Ekspedisi <span class="text-[#FF3B30]">*</span></label>
                <input type="text" id="gateout_trucking_vendor" name="trucking_vendor_name" list="trucking_vendor_list" required placeholder="Pilih atau ketik vendor trucking..." class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                <datalist id="trucking_vendor_list">
                    @foreach(($truckingVendors ?? $shippingVendors ?? collect()) as $v)
                        <option value="{{ $v->name }}">{{ $v->code ? '[' . $v->code . '] ' . ($v->fleet_types ?: '') : '' }}</option>
                    @endforeach
                    <option value="PT Agung Trans Logistik">Armada Internal ATS</option>
                    <option value="PT Samudera Logistik Nusantara"></option>
                    <option value="PT Dunex Trans Express"></option>
                </datalist>
            </div>

            <!-- 2. Gudang / Pabrik Tujuan -->
            <div>
                <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Gudang / Alamat Tujuan Pengiriman <span class="text-[#FF3B30]">*</span></label>
                <input type="text" id="gateout_destination" name="destination_address" required placeholder="Contoh: Gudang MM2100 Blok C-4 Cikarang Barat" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <!-- 3. No Polisi Truk -->
                <div>
                    <label for="gateout_truck_plate" class="block font-semibold text-black dark:text-white mb-1 text-[12px]">No. Polisi Truk Trailer <span class="text-[#FF3B30]">*</span></label>
                    <input type="text" id="gateout_truck_plate" name="truck_plate_number" required placeholder="Contoh: B 9281 UEM" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono uppercase text-[13px] focus:outline-none focus:border-[#0284c7]">
                </div>

                <!-- 4. Nama Supir -->
                <div>
                    <label for="gateout_driver_name" class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Nama Pengemudi / Supir <span class="text-[#FF3B30]">*</span></label>
                    <input type="text" id="gateout_driver_name" name="driver_name" required placeholder="Contoh: Joko Susilo" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                </div>

                <!-- 5. Nomor HP Supir -->
                <div>
                    <label for="gateout_driver_phone" class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Nomor HP / WA Supir <span class="text-[#FF3B30]">*</span></label>
                    <input type="tel" id="gateout_driver_phone" name="driver_phone" required placeholder="Contoh: 0812-3456-7890" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-[13px] focus:outline-none focus:border-[#0284c7]">
                    <span class="text-[11px] text-black/40 dark:text-white/40">Tercetak di Surat Jalan &amp; link WA</span>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <!-- 6. No Surat Jalan -->
                <div>
                    <label for="gateout_surat_jalan" class="block font-semibold text-black dark:text-white mb-1 text-[12px]">No. Surat Jalan Ekspedisi <span class="text-[#FF3B30]">*</span></label>
                    <input type="text" id="gateout_surat_jalan" name="surat_jalan_number" required placeholder="Contoh: SJ-ATS-202611-0081" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-[13px] focus:outline-none focus:border-[#0284c7]">
                </div>

                <!-- 7. Ongkos Angkut / Biaya Trucking (Otomatis masuk Rekap Biaya) -->
                <div>
                    <label for="gateout_trucking_cost" class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Biaya Trucking (IDR)</label>
                    <input type="number" step="any" id="gateout_trucking_cost" name="trucking_cost" placeholder="Contoh: 3500000" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-[13px] focus:outline-none focus:border-[#0284c7]">
                    <span class="text-[11px] text-black/40 dark:text-white/40">Otomatis dicatat ke rekapan biaya</span>
                </div>
            </div>

            <div>
                <label for="gateout_gate_out_at" class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Tanggal Gate Out Aktual (Opsional)</label>
                <input type="date" id="gateout_gate_out_at" name="gate_out_at" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-[13px] focus:outline-none focus:border-[#0284c7]">
                <span class="text-[11px] text-black/40 dark:text-white/40">Kosongkan untuk menggunakan stempel waktu TPS Online / saat ini</span>
            </div>

            <div class="pt-3 border-t border-black/5 dark:border-white/5 flex items-center justify-end space-x-2">
                <button type="button" onclick="document.getElementById('modal-gate-out').classList.add('hidden')" class="btn-apple-gray !h-9 text-[12px]">Batal</button>
                @canany(['traffic.gateout', 'traffic.manage'])
                <button type="submit" class="btn-apple-filled !h-9 text-[12px] !bg-[#0284c7] hover:!bg-[#0066D6]">
                    <i data-lucide="check" class="w-4 h-4"></i>
                    <span>Tugaskan Trucking &amp; Gate Out</span>
                </button>
                @endcanany
            </div>
        </form>
    </div>
</div>

<!-- Modal Rekap Biaya Operasional Lapangan & Pelabuhan (DO, Storage, LOLO, Trucking) -->
<div id="modal-cost-recap" role="dialog" aria-modal="true" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-cost-recap').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-lg w-full sm:max-w-[94vw] lg:max-w-4xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px] space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
            <div>
                <h3 class="text-[16px] font-bold text-black dark:text-white flex items-center gap-2">
                    <i data-lucide="receipt" class="w-5 h-5 text-emerald-600"></i>
                    <span>Rekapan Biaya Operasional Kargo</span>
                </h3>
                <p class="text-[11px] text-black/50 dark:text-white/50" id="cost_recap_shipment_label">Rincian biaya D/O, Behandle, Storage/Penumpukan, LOLO, dan Trucking</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-cost-recap').classList.add('hidden')" class="p-1 rounded-[8px] text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors cursor-pointer">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <!-- Tabel Rincian Biaya Tersimpan -->
        <div class="rounded-xl border border-black/10 dark:border-white/10 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-white/[0.03] text-black/60 dark:text-white/60 font-semibold border-b border-black/10 dark:border-white/10 text-[11px]">
                    <tr>
                        <th class="py-2.5 px-3">Kategori</th>
                        <th class="py-2.5 px-3">Vendor / Penerima</th>
                        <th class="py-2.5 px-3">No. Kwitansi / INV</th>
                        <th class="py-2.5 px-3 text-right">Nominal (IDR)</th>
                    </tr>
                </thead>
                <tbody id="cost_recap_tbody" class="divide-y divide-black/5 dark:divide-white/5">
                    <!-- Dynamic Rows via JS -->
                </tbody>
                <tfoot class="bg-slate-50 dark:bg-white/[0.03] border-t border-black/10 dark:border-white/10 font-bold">
                    <tr>
                        <td colspan="3" class="py-2.5 px-3 text-right text-xs">TOTAL BIAYA OPERASIONAL:</td>
                        <td class="py-2.5 px-3 text-right font-mono text-emerald-600 dark:text-emerald-400 text-xs font-bold" id="cost_recap_total_amount">Rp 0</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Form Tambah Biaya Operasional Cepat -->
        @canany(['traffic.process', 'traffic.manage'])
        <div class="p-4 rounded-xl bg-slate-50 dark:bg-white/[0.02] border border-black/10 dark:border-white/10 space-y-3">
            <h4 class="font-bold text-xs text-black dark:text-white flex items-center gap-1.5">
                <i data-lucide="plus-circle" class="w-4 h-4 text-[#0284c7]"></i>
                <span>Catat Biaya Operasional Baru</span>
            </h4>
            <form id="form-store-operation-cost" action="" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                @csrf
                <div>
                    <label class="block font-semibold text-black/70 dark:text-white/70 mb-1 text-[11px]">Kategori Biaya <span class="text-[#FF3B30]">*</span></label>
                    <select name="cost_category" required class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                        @foreach(\App\Models\ShipmentOperationCost::CATEGORIES as $cKey => $cLabel)
                            <option value="{{ $cKey }}">{{ $cLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-black/70 dark:text-white/70 mb-1 text-[11px]">Nama Vendor / Pelayaran</label>
                    <input type="text" name="vendor_name" id="cost_input_vendor_name" placeholder="Contoh: PT Samudera / Dunex" class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                </div>
                <div>
                    <label class="block font-semibold text-black/70 dark:text-white/70 mb-1 text-[11px]">No. Kwitansi / Faktur / DO</label>
                    <input type="text" name="invoice_number" placeholder="Contoh: INV-DO-0091" class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono">
                </div>
                <div>
                    <label class="block font-semibold text-black/70 dark:text-white/70 mb-1 text-[11px]">Nominal Biaya (IDR) <span class="text-[#FF3B30]">*</span></label>
                    <input type="number" step="any" name="amount" required placeholder="Contoh: 1500000" class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono font-bold">
                </div>
                <div class="sm:col-span-2 flex justify-end pt-1">
                    <button type="submit" class="btn-apple-filled !h-8 !px-4 text-xs !bg-[#0284c7] hover:!bg-[#0066D6] cursor-pointer">
                        <span>+ Simpan Biaya ke Rekapan</span>
                    </button>
                </div>
            </form>
        </div>
        @endcanany
    </div>
</div>

<!-- Modal POD Delivery (Apple HIG z-[200] Standalone Modal Architecture) -->
<div id="modal-pod" role="dialog" aria-modal="true" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-pod').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="w-12 h-1.5 bg-black/10 dark:bg-white/10 rounded-full mx-auto mb-4 sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <h3 class="text-[16px] font-bold text-black dark:text-white">Konfirmasi Bukti Terima (POD)</h3>
            <button type="button" onclick="document.getElementById('modal-pod').classList.add('hidden')" class="p-1 rounded-[8px] text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors cursor-pointer">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <form id="form-pod" action="" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div>
                <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Nama Penerima Barang di Gudang Klien <span class="text-[#FF3B30]">*</span></label>
                <input type="text" name="receiver_name" required placeholder="Contoh: Bpk. Bambang Pamungkas (Warehouse Head)" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
            </div>

            <div>
                <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Unggah Foto Surat Jalan Basah & Serah Terima (POD)</label>
                <input type="file" name="pod_file" class="w-full text-[12px] text-black/60 dark:text-white/60 file:mr-2 file:py-1.5 file:px-3 file:rounded-[8px] file:border-0 file:bg-black/[0.05] dark:file:bg-white/[0.08] file:text-black dark:file:text-white">
            </div>

            <p class="text-[11px] text-black/50 dark:text-white/50 bg-black/[0.02] dark:bg-white/[0.02] p-2.5 rounded-[10px] border border-black/5 dark:border-white/5">
                *Konfirmasi serah terima kargo akan otomatis mengubah status menjadi <strong>DELIVERED</strong> dan menerbitkan draf <strong>Invoice Penagihan Klien</strong> pada modul Finance & Accounting.
            </p>

            <div class="pt-3 border-t border-black/5 dark:border-white/5 flex items-center justify-end space-x-2">
                <button type="button" onclick="document.getElementById('modal-pod').classList.add('hidden')" class="btn-apple-gray !h-9 text-[12px]">Batal</button>
                <button type="submit" class="btn-apple-filled !bg-[#34C759] hover:!bg-[#248A3D] !h-9 text-[12px]">
                    <i data-lucide="check-circle" class="w-4 h-4"></i>
                    <span>Simpan POD & Terbitkan Invoice</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
let currentTrkLinks = {};
let currentTrackingShipmentId = null;
window.__genieOfflineCapabilities = {
    serviceWorker: typeof navigator !== 'undefined' && 'serviceWorker' in navigator,
    indexedDB: typeof window !== 'undefined' && 'indexedDB' in window,
};
let leafletRadarMap = null;
let leafletRadarMarkers = [];
let leafletRadarPolyline = null;

function renderLeafletRadar(pos, isAir, vesselName, statusText, locationLabel) {
    const mapContainer = document.getElementById('vessel_live_leaflet_map');
    if (!mapContainer || typeof L === 'undefined') return;

    const currLat = pos.lat || (isAir ? -6.12 : -6.05);
    const currLon = pos.lon || (isAir ? 106.65 : 106.88);

    if (!leafletRadarMap) {
        leafletRadarMap = L.map('vessel_live_leaflet_map', {
            zoomControl: true,
            attributionControl: false
        }).setView([currLat, currLon], 5);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 18,
            subdomains: ['a', 'b', 'c']
        }).addTo(leafletRadarMap);
    }

    // Bersihkan marker lama
    leafletRadarMarkers.forEach(m => {
        try { leafletRadarMap.removeLayer(m); } catch(e){}
    });
    leafletRadarMarkers = [];
    if (leafletRadarPolyline) {
        try { leafletRadarMap.removeLayer(leafletRadarPolyline); } catch(e){}
        leafletRadarPolyline = null;
    }

    const boundsPoints = [];

    // 1. Marker Asal (Origin / POL / Origin Airport)
    if (pos.origin_lat && pos.origin_lon) {
        const originHtml = `
            <div style="background: rgba(28,28,30,0.94); color: #cbd5e1; padding: 2px 8px; border-radius: 8px; font-size: 11px; font-weight: 600; border: 1px solid rgba(255,255,255,0.16); white-space: nowrap; box-shadow: 0 4px 10px rgba(0,0,0,0.4); display: flex; align-items: center; gap: 4px;">
                <span style="color:#38bdf8;font-family:monospace;">POL</span>
                <span>${pos.origin || 'Asal'}</span>
            </div>
        `;
        const mOrigin = L.marker([pos.origin_lat, pos.origin_lon], {
            icon: L.divIcon({ className: 'custom-radar-origin', html: originHtml, iconSize: [90, 24], iconAnchor: [45, 12] })
        }).addTo(leafletRadarMap);
        mOrigin.bindPopup(`<b>Asal / Muat:</b><br>${pos.origin || '-'}`);
        leafletRadarMarkers.push(mOrigin);
        boundsPoints.push([pos.origin_lat, pos.origin_lon]);
    }

    // 2. Marker Tujuan (POD / Dest Airport)
    if (pos.dest_lat && pos.dest_lon) {
        const destHtml = `
            <div style="background: rgba(28,28,30,0.94); color: #34d399; padding: 2px 8px; border-radius: 8px; font-size: 11px; font-weight: 600; border: 1px solid rgba(52,211,153,0.3); white-space: nowrap; box-shadow: 0 4px 10px rgba(0,0,0,0.4); display: flex; align-items: center; gap: 4px;">
                <span style="font-family:monospace;">POD</span>
                <span>${pos.destination || 'Tujuan'}</span>
            </div>
        `;
        const mDest = L.marker([pos.dest_lat, pos.dest_lon], {
            icon: L.divIcon({ className: 'custom-radar-dest', html: destHtml, iconSize: [90, 24], iconAnchor: [45, 12] })
        }).addTo(leafletRadarMap);
        mDest.bindPopup(`<b>Tujuan / Bongkar:</b><br>${pos.destination || '-'}`);
        leafletRadarMarkers.push(mDest);
        boundsPoints.push([pos.dest_lat, pos.dest_lon]);
    }

    // 3. Live Marker Kapal / Pesawat
    const vesselSymbol = isAir ? 'AIR' : 'AIS';
    const vesselColor = isAir ? '#818cf8' : '#38bdf8';
    const vesselHtml = `
        <div style="position: relative; display: flex; align-items: center; justify-content: center; width: 44px; height: 44px;">
            <div style="position: absolute; width: 42px; height: 42px; border-radius: 50%; background: ${isAir ? 'rgba(129,140,248,0.28)' : 'rgba(56,189,248,0.28)'}; animation: radar-ping 1.6s cubic-bezier(0,0,0.2,1) infinite;"></div>
            <div style="width: 32px; height: 32px; border-radius: 50%; background: #1C1C1E; color: #fff; border: 2px solid ${vesselColor}; display: flex; align-items: center; justify-content: center; font-size: 10px; font-weight: 700; font-family: monospace; box-shadow: 0 6px 16px rgba(0,0,0,0.5); z-index: 2;">
                ${vesselSymbol}
            </div>
        </div>
    `;
    const mVessel = L.marker([currLat, currLon], {
        icon: L.divIcon({ className: 'custom-radar-vessel', html: vesselHtml, iconSize: [44, 44], iconAnchor: [22, 22] }),
        zIndexOffset: 1000
    }).addTo(leafletRadarMap);

    mVessel.bindPopup(`
        <div style="font-size: 12px; line-height: 1.4;">
            <div style="font-weight: 600; color: #0284c7;">${vesselName || 'Armada Kargo'}</div>
            <div style="color: #64748b; font-size: 11px;">Status: <b>${statusText || 'Dalam Pelayaran'}</b></div>
            <div style="color: #64748b; font-size: 11px;">Lokasi: ${locationLabel || '-'}</div>
            <div style="font-family: monospace; font-size: 11px; color: #94a3b8; margin-top: 3px;">${currLat.toFixed(4)}, ${currLon.toFixed(4)}</div>
        </div>
    `);
    leafletRadarMarkers.push(mVessel);
    boundsPoints.push([currLat, currLon]);

    // 4. Polyline Lintasan
    if (pos.origin_lat && pos.origin_lon && pos.dest_lat && pos.dest_lon) {
        leafletRadarPolyline = L.polyline([
            [pos.origin_lat, pos.origin_lon],
            [currLat, currLon],
            [pos.dest_lat, pos.dest_lon]
        ], {
            color: isAir ? '#818cf8' : '#0284c7',
            weight: 3.5,
            opacity: 0.85,
            dashArray: '7, 9'
        }).addTo(leafletRadarMap);
    }

    if (boundsPoints.length > 1) {
        try {
            leafletRadarMap.fitBounds(boundsPoints, { padding: [40, 40], maxZoom: 7 });
        } catch(e) {}
    } else {
        leafletRadarMap.setView([currLat, currLon], 6);
    }

    setTimeout(() => {
        if (leafletRadarMap) leafletRadarMap.invalidateSize();
    }, 200);
}

function switchTrkMode(isAir) {
    const btnSea = document.getElementById('trk_btn_mode_sea');
    const btnAir = document.getElementById('trk_btn_mode_air');
    const lblVessel = document.getElementById('trk_lbl_vessel');
    const lblVoyage = document.getElementById('trk_lbl_voyage');
    const inputVessel = document.getElementById('trk_input_vessel');
    const inputVoyage = document.getElementById('trk_input_voyage');

    if (isAir) {
        btnAir.className = 'p-2.5 rounded-xl border border-indigo-500 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 flex items-center justify-center gap-2 transition-colors cursor-pointer font-bold';
        btnSea.className = 'p-2.5 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black/60 dark:text-white/60 flex items-center justify-center gap-2 transition-colors cursor-pointer';
        lblVessel.textContent = 'Nama Maskapai / Pesawat Udara';
        lblVoyage.textContent = 'Nomor Penerbangan (Flight No)';
        inputVessel.placeholder = 'Contoh: GARUDA INDONESIA atau SINGAPORE AIRLINES';
        inputVoyage.placeholder = 'Contoh: GA-872 atau SQ-951';
    } else {
        btnSea.className = 'p-2.5 rounded-xl border border-[#0284c7] bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center gap-2 transition-colors cursor-pointer font-bold';
        btnAir.className = 'p-2.5 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black/60 dark:text-white/60 flex items-center justify-center gap-2 transition-colors cursor-pointer';
        lblVessel.textContent = 'Nama Kapal / Sarana Pengangkut';
        lblVoyage.textContent = 'Nomor Voyage Kapal';
        inputVessel.placeholder = 'Contoh: MV WAN HAI 315 atau EVER GIVEN';
        inputVoyage.placeholder = 'Contoh: 042N atau 082W';
    }
}

function openVesselTrackingModal(shipmentId, shipmentNumber, vessel = '', voyage = '', vendorId = '', blNo = '', pol = '', pod = '', tps = '', eta = '', ata = '', notes = '', isAir = false, trackingLinks = {}) {
    currentTrackingShipmentId = shipmentId;
    const modal = document.getElementById('modal-vessel-tracking');
    const form = document.getElementById('form-vessel-tracking');
    form.action = `/core/traffic/${shipmentId}/tracking`;

    document.getElementById('trk_modal_subtitle').textContent = `Shipment: ${shipmentNumber} | BL/AWB: ${blNo || '-'}`;
    document.getElementById('trk_input_vessel').value = vessel || '';
    document.getElementById('trk_input_voyage').value = voyage || '';
    document.getElementById('trk_input_vendor_id').value = vendorId || '';
    document.getElementById('trk_input_bl').value = blNo || '';
    document.getElementById('trk_input_pol').value = pol || '';
    document.getElementById('trk_input_pod').value = pod || '';
    document.getElementById('trk_input_tps').value = tps || '';
    document.getElementById('trk_input_eta').value = eta || '';
    document.getElementById('trk_input_ata').value = ata || '';
    document.getElementById('trk_input_notes').value = notes || '';

    // Set Default Placeholder State pada Telemetri
    document.getElementById('radar_overlay_mode_badge').textContent = isAir ? 'LIVE ADS-B RADAR' : 'LIVE AIS RADAR';
    document.getElementById('radar_overlay_location_label').textContent = 'Menginisialisasi transponder radar satelit...';
    document.getElementById('radar_overlay_coordinates').textContent = 'Scanning...';
    document.getElementById('res_live_vessel_name').textContent = vessel || (isAir ? 'Pesawat Udara' : 'Kapal Laut');
    document.getElementById('res_live_speed').textContent = 'Mengukur...';
    document.getElementById('res_live_dist').textContent = 'Menghitung...';
    document.getElementById('res_live_eta').textContent = eta || 'Menghitung...';
    document.getElementById('res_origin_text').textContent = pol || 'Origin (POL)';
    document.getElementById('res_dest_text').textContent = pod || 'Destination (POD)';
    document.getElementById('res_live_progress_bar').style.width = '10%';
    document.getElementById('res_live_progress_text').textContent = 'Scanning...';

    switchTrkMode(isAir);

    // Render Quick Radar Links
    const container = document.getElementById('trk_radar_buttons_container');
    container.innerHTML = '';
    currentTrkLinks = trackingLinks || {};

    const keys = Object.keys(currentTrkLinks);
    if (keys.length > 0) {
        const esc = window.escapeHtml || ((v) => String(v ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m])));
        keys.forEach(k => {
            const item = currentTrkLinks[k];
            const safeUrl = (typeof item.url === 'string' && /^https?:\/\//i.test(item.url.trim())) ? item.url.trim() : '#';
            const a = document.createElement('a');
            a.href = safeUrl;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            a.className = 'p-2 rounded-xl bg-black/[0.03] dark:bg-white/[0.05] hover:bg-black/[0.06] dark:hover:bg-white/[0.1] border border-black/10 dark:border-white/10 text-black dark:text-white flex items-center justify-between gap-1.5 transition-colors text-xs font-semibold group';
            a.innerHTML = `
                <div class="truncate">
                    <div class="truncate font-bold">${esc(item.name)}</div>
                    <div class="text-[11px] text-[#0284c7] font-mono">${esc(item.badge)}</div>
                </div>
                <i data-lucide="external-link" class="w-3.5 h-3.5 text-[#0284c7] group-hover:translate-x-0.5 transition-transform shrink-0"></i>
            `;
            container.appendChild(a);
        });
    } else {
        container.innerHTML = `<div class="col-span-full text-center text-slate-400 text-xs py-2 italic">Masukkan nama kapal/pesawat untuk memunculkan tautan radar AIS otomatis.</div>`;
    }

    modal.classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();

    // Langsung picu deteksi real-time saat modal dibuka
    setTimeout(() => {
        triggerLiveArrivalDetection();
    }, 100);
}

function triggerLiveArrivalDetection() {
    if (!currentTrackingShipmentId) return;

    const btn = document.getElementById('btn_live_detect_arrival');
    const icon = document.getElementById('icon_live_detect_btn');
    const text = document.getElementById('text_live_detect_btn');

    if (btn) btn.disabled = true;
    if (text) text.textContent = 'Mendeteksi Posisi...';
    if (icon) {
        icon.setAttribute('data-lucide', 'loader-2');
        icon.classList.add('animate-spin');
    }
    if (window.lucide) window.lucide.createIcons();

    fetch(`/core/traffic/${currentTrackingShipmentId}/live-detect`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        }
    })
    .then(r => r.json())
    .then(res => {
        if (res.success && res.data) {
            const d = res.data;
            const pos = d.position || {};
            const isAir = (d.mode === 'AIR');

            // 1. Overlay Map Info
            const badgeModeEl = document.getElementById('radar_overlay_mode_badge');
            if (badgeModeEl) {
                const isEstimated = d.source && /Estimated/i.test(d.source);
                badgeModeEl.textContent = isEstimated
                    ? (isAir ? 'ESTIMATED FLIGHT MODEL' : 'ESTIMATED ROUTE MODEL')
                    : (isAir ? 'LIVE ADS-B RADAR' : 'LIVE AIS RADAR');
            }

            const locLabel = pos.location_label || (isAir ? 'Ruang Udara Kargo Internasional' : 'Perairan Terbuka');
            const overlayLocEl = document.getElementById('radar_overlay_location_label');
            if (overlayLocEl) overlayLocEl.textContent = locLabel;

            const overlayCoordsEl = document.getElementById('radar_overlay_coordinates');
            if (overlayCoordsEl) {
                overlayCoordsEl.textContent = pos.lat && pos.lon ? `${pos.lat.toFixed(3)}, ${pos.lon.toFixed(3)}` : 'Terdeteksi';
            }

            // 2. Status Title & Explanation
            const titleEl = document.getElementById('res_live_status_title');
            if (titleEl) {
                titleEl.textContent = d.status || '';
            }

            const expEl = document.getElementById('res_live_explanation');
            if (expEl) expEl.textContent = d.explanation || '';

            const badgeEl = document.getElementById('res_live_badge');
            if (badgeEl) {
                badgeEl.textContent = d.badge || d.status;
                badgeEl.className = d.is_arrived 
                    ? 'px-2.5 py-1 rounded-full text-[11px] font-bold font-mono bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' 
                    : 'px-2.5 py-1 rounded-full text-[11px] font-bold font-mono bg-sky-500/20 text-sky-300 border border-sky-500/40';
            }

            // 3. Progress Perjalanan
            const pct = typeof pos.progress_pct !== 'undefined' ? pos.progress_pct : (d.is_arrived ? 100 : 50);
            const pBar = document.getElementById('res_live_progress_bar');
            if (pBar) pBar.style.width = `${Math.min(100, Math.max(0, pct))}%`;

            const pText = document.getElementById('res_live_progress_text');
            if (pText) pText.textContent = `${pct}% Perjalanan Selesai`;

            const origText = document.getElementById('res_origin_text');
            if (origText) origText.textContent = pos.origin || 'Asal (POL)';

            const destText = document.getElementById('res_dest_text');
            if (destText) destText.textContent = pos.destination || 'Tujuan (POD)';

            // 4. 4 Kotak Telemetri
            const nameEl = document.getElementById('res_live_vessel_name');
            if (nameEl) nameEl.textContent = d.flight_or_vessel || '-';

            const speedEl = document.getElementById('res_live_speed');
            if (speedEl) {
                if (pos.speed_knots) speedEl.textContent = `${pos.speed_knots} Knots`;
                else if (pos.speed_kmh) speedEl.textContent = `${pos.speed_kmh} km/h`;
                else if (pos.speed) speedEl.textContent = `${pos.speed} ${pos.speed_unit || ''}`;
                else speedEl.textContent = d.is_arrived ? '0 Knots (Sandar)' : 'Estimasi Rute (N/A)';
            }

            const distEl = document.getElementById('res_live_dist');
            if (distEl) {
                if (pos.distance_nm) distEl.textContent = `${pos.distance_nm} NM (${pos.distance_km || Math.round(pos.distance_nm * 1.852)} km)`;
                else if (pos.distance_km) distEl.textContent = `${pos.distance_km} km`;
                else distEl.textContent = d.is_arrived ? '0 km (Tiba)' : '-';
            }

            const etaEl = document.getElementById('res_live_eta');
            if (etaEl) {
                etaEl.textContent = d.eta_display || (d.actual_arrival_date || d.eta_date || '-');
            }

            // 5. Render / Update Leaflet Interactive Map
            renderLeafletRadar(pos, isAir, d.flight_or_vessel, d.status, locLabel);

            // 6. Isi nilai form input otomatis (tanggal saja)
            if (d.eta_date) {
                const etaInput = document.getElementById('trk_input_eta');
                if (etaInput) etaInput.value = String(d.eta_date).slice(0, 10);
            }
            if (d.actual_arrival_date) {
                const ataInput = document.getElementById('trk_input_ata');
                if (ataInput) ataInput.value = String(d.actual_arrival_date).slice(0, 10);
            }
            if (d.explanation) {
                const notesInput = document.getElementById('trk_input_notes');
                if (notesInput && !notesInput.value) {
                    notesInput.value = d.explanation;
                }
            }
        } else {
            console.warn(res.message || 'Gagal memproses posisi radar.');
        }
    })
    .catch(err => {
        console.error(err);
    })
    .finally(() => {
        if (btn) btn.disabled = false;
        if (text) text.textContent = 'Re-Ping Posisi';
        if (icon) {
            icon.setAttribute('data-lucide', 'radio');
            icon.classList.remove('animate-spin');
        }
        if (window.lucide) window.lucide.createIcons();
    });
}

function setArrivalNow() {
    const now = new Date();
    now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
    document.getElementById('trk_input_ata').value = now.toISOString().slice(0, 10);
}

function openGateOutModal(shipmentId, shipmentNumber, clientName = '', existingVendor = '', existingData = {}) {
    const modal = document.getElementById('modal-gate-out');
    const form = document.getElementById('form-gate-out');
    form.action = `/core/traffic/${shipmentId}/gate-out`;

    const destInput = document.getElementById('gateout_destination');
    if (destInput) {
        destInput.value = existingData.destination || (clientName ? `Gudang Pabrik ${clientName}` : '');
    }
    const vendorInput = document.getElementById('gateout_trucking_vendor');
    if (vendorInput) {
        vendorInput.value = existingVendor || '';
    }
    const plateInput = document.getElementById('gateout_truck_plate');
    if (plateInput) {
        plateInput.value = existingData.plate || '';
    }
    const driverNameInput = document.getElementById('gateout_driver_name');
    if (driverNameInput) {
        driverNameInput.value = existingData.driverName || '';
    }
    const driverPhoneInput = document.getElementById('gateout_driver_phone');
    if (driverPhoneInput) {
        driverPhoneInput.value = existingData.driverPhone || '';
    }
    const sjInput = document.getElementById('gateout_surat_jalan');
    if (sjInput) {
        sjInput.value = existingData.suratJalan || '';
    }
    const costInput = document.getElementById('gateout_trucking_cost');
    if (costInput) costInput.value = '';
    const gateOutAtInput = document.getElementById('gateout_gate_out_at');
    if (gateOutAtInput) gateOutAtInput.value = '';

    modal.classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}

function openCostRecapModalFromBtn(btn) {
    let parsedCosts = [];
    try {
        parsedCosts = JSON.parse(btn.dataset.costs || '[]');
    } catch (e) {
        parsedCosts = [];
    }
    openCostRecapModal(btn.dataset.shipmentId, btn.dataset.shipmentNumber, parsedCosts, btn.dataset.vendor || '');
}

function openPhotoInspectionModalFromBtn(btn) {
    openPhotoInspectionModal(btn.dataset.shipmentId, btn.dataset.shipmentNumber, btn.dataset.container || '', btn.dataset.seal || '');
}

function openGateOutModalFromBtn(btn) {
    openGateOutModal(btn.dataset.shipmentId, btn.dataset.shipmentNumber, btn.dataset.client || '', btn.dataset.vendor || '', {
        plate: btn.dataset.plate || '',
        driverName: btn.dataset.driverName || '',
        driverPhone: btn.dataset.driverPhone || '',
        suratJalan: btn.dataset.suratJalan || '',
        destination: btn.dataset.destination || '',
    });
}

function openCostRecapModal(shipmentId, shipmentNumber, costs = [], vendorName = '') {
    const esc = window.escapeHtml || ((v) => String(v ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m])));
    const modal = document.getElementById('modal-cost-recap');
    const form = document.getElementById('form-store-operation-cost');
    form.action = `/core/traffic/${shipmentId}/operation-costs`;
    
    const label = document.getElementById('cost_recap_shipment_label');
    if (label) label.textContent = `Shipment No: ${shipmentNumber} - Rincian D/O, Behandle, Storage, LOLO & Trucking`;
    
    const vendorInput = document.getElementById('cost_input_vendor_name');
    if (vendorInput) vendorInput.value = vendorName || '';
    
    const tbody = document.getElementById('cost_recap_tbody');
    tbody.innerHTML = '';
    let total = 0;
    
    if (costs && costs.length > 0) {
        costs.forEach(c => {
            const amt = parseFloat(c.amount) || 0;
            total += amt;
            const tr = document.createElement('tr');
            tr.className = 'hover:bg-slate-50/50 dark:hover:bg-white/[0.02] transition-colors';
            tr.innerHTML = `
                <td class="py-2 px-3 font-semibold text-slate-800 dark:text-slate-200">
                    <span class="px-2 py-0.5 rounded bg-black/5 dark:bg-white/10 font-mono text-[11px]">${esc(c.cost_category)}</span>
                    <span class="ml-1">${esc(c.category_label || c.cost_category)}</span>
                </td>
                <td class="py-2 px-3 text-slate-600 dark:text-slate-400">${esc(c.vendor_name || '-')}</td>
                <td class="py-2 px-3 font-mono text-[11px] text-slate-700 dark:text-slate-300">${esc(c.invoice_number || '-')}</td>
                <td class="py-2 px-3 text-right font-mono font-bold text-slate-900 dark:text-white">Rp ${amt.toLocaleString('id-ID')}</td>
            `;
            tbody.appendChild(tr);
        });
    } else {
        tbody.innerHTML = `<tr><td colspan="4" class="py-5 text-center text-slate-400 dark:text-slate-500 italic">Belum ada rincian biaya operasional yang dicatat untuk shipment ini.</td></tr>`;
    }
    
    const totalEl = document.getElementById('cost_recap_total_amount');
    if (totalEl) totalEl.textContent = `Rp ${total.toLocaleString('id-ID')}`;
    
    modal.classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}

function openPodModal(shipmentId, shipmentNumber) {
    const modal = document.getElementById('modal-pod');
    const form = document.getElementById('form-pod');
    form.action = `/core/traffic/${shipmentId}/deliver-pod`;
    modal.classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}

function openPhotoInspectionModal(shipmentId, shipmentNumber, containerNo, sealNo) {
    const modal = document.getElementById('modal-inspection-photo');
    document.getElementById('form-inspection-photo').action = `/core/traffic/${shipmentId}/inspection-photos`;
    document.getElementById('ip-subtitle').textContent = shipmentNumber;
    document.getElementById('ip-container').value = containerNo || '';
    document.getElementById('ip-seal').value = sealNo || '';
    modal.classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}
</script>

<!-- Modal Foto Pemeriksaan Fisik SPJM & Segel Kembali -->
<div id="modal-inspection-photo" role="dialog" aria-modal="true" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-inspection-photo').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[92vh] overflow-y-auto rounded-t-[28px] sm:rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-xl p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <div>
                <h3 class="text-[16px] font-bold text-black dark:text-white">Upload Foto Pemeriksaan Fisik / Segel Kembali</h3>
                <p id="ip-subtitle" class="text-[11px] font-mono text-black/50 dark:text-white/50"></p>
            </div>
            <button type="button" onclick="document.getElementById('modal-inspection-photo').classList.add('hidden')" class="p-1 rounded-[8px] text-black/40 hover:text-black cursor-pointer">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <form id="form-inspection-photo" method="POST" enctype="multipart/form-data" class="space-y-3.5">
            @csrf
            <div>
                <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Tahapan Pemeriksaan</label>
                <select name="stage" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-[13px]">
                    @foreach(\App\Models\InspectionPhoto::IMPORT_STAGES as $k => $lbl)
                        <option value="{{ $k }}">{{ $lbl }}</option>
                    @endforeach
                    @foreach(\App\Models\InspectionPhoto::EXPORT_STAGES as $k => $lbl)
                        <option value="{{ $k }}">{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Nomor Kontainer <span class="text-[10.5px] font-normal text-slate-500">(Terkunci)</span></label>
                    <input type="text" name="container_no" id="ip-container" readonly tabindex="-1" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-slate-100 dark:bg-white/[0.06] text-slate-600 dark:text-slate-300 font-mono text-[13px] cursor-not-allowed">
                </div>
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Nomor Segel Baru</label>
                    <input type="text" name="seal_number" id="ip-seal" placeholder="BC-SEAL-8821" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-[13px]">
                </div>
            </div>
            <div>
                <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Foto Lapangan (Bisa Multi-File)</label>
                <input type="file" name="photos[]" multiple required accept=".jpg,.jpeg,.png,.webp,.pdf" class="w-full text-[12px]">
            </div>
            <div>
                <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Catatan Lapangan</label>
                <input type="text" name="caption" placeholder="Kondisi barang, pemeriksa DJBC, penyegelan ulang..." class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-[13px]">
            </div>
            <div id="offline-behandle-modal-notice" class="hidden p-2.5 rounded-[10px] bg-amber-500/10 border border-amber-500/25 text-amber-800 dark:text-amber-300 text-[11px]">
                Mode Offline Aktif (Service Worker + IndexedDB): Foto akan disimpan ke antrean lokal dan otomatis diunggah saat koneksi pulih.
            </div>
            <div class="pt-3 border-t border-black/5 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-inspection-photo').classList.add('hidden')" class="btn-apple-gray !h-9 text-[12px]">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9 text-[12px]">Simpan Foto Pemeriksaan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Atur Jalur Pabean (Hijau / Kuning / Merah / Hold) -->
<div id="modalCustomsStatus" role="dialog" aria-modal="true" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modalCustomsStatus').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[92vh] overflow-y-auto rounded-t-[28px] sm:rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-xl p-6 pb-24 sm:pb-6 text-[13px] space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
            <div>
                <h3 class="text-[16px] font-bold text-black dark:text-white">Atur Jalur Kepabeanan</h3>
                <p id="customs_status_project_label" class="text-[11px] font-mono text-black/50 dark:text-white/50"></p>
            </div>
            <button type="button" onclick="document.getElementById('modalCustomsStatus').classList.add('hidden')" class="p-1 rounded-[8px] text-black/40 hover:text-black dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <form id="form-customs-status" action="" method="POST" class="space-y-3.5">
            @csrf
            <div>
                <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Jalur Pabean *</label>
                <select name="channel" id="customs_status_channel" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] font-semibold">
                    <option value="HIJAU">HIJAU (SPPB Langsung)</option>
                    <option value="KUNING">KUNING (SPJK / Pemeriksaan Dokumen)</option>
                    <option value="MERAH">MERAH (SPJM / Behandle Fisik)</option>
                    <option value="HOLD">HOLD (Sengketa / Notul / SPTNP)</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Catatan Penjaluran</label>
                <textarea name="notes" rows="2" placeholder="Nomor SPJM/SPJK, instruksi pemeriksa, atau keterangan hold..." class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[12px]"></textarea>
            </div>
            <div class="pt-3 border-t border-black/5 dark:border-white/5 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('modalCustomsStatus').classList.add('hidden')" class="btn-apple-gray !h-9 text-[12px]">Batal</button>
                @canany(['traffic.process', 'traffic.manage'])
                <button type="submit" class="btn-apple-filled !h-9 text-[12px]">Simpan Jalur</button>
                @endcanany
            </div>
        </form>
    </div>
</div>

<!-- Modal Pengajuan Biaya Operasional Traffic ke Finance (Tercatat sbg Pengeluaran & Approval Finance) -->
<div id="modal-traffic-expense-request" role="dialog" aria-modal="true" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-traffic-expense-request').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[94vh] overflow-y-auto rounded-t-[28px] sm:rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px] space-y-4">
        <div class="w-12 h-1.5 bg-black/10 dark:bg-white/10 rounded-full mx-auto mb-2 sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
            <div>
                <h3 class="text-[16px] font-bold text-black dark:text-white flex items-center gap-2">
                    <i data-lucide="wallet" class="w-5 h-5 text-[#0284c7]"></i>
                    <span>Ajukan Biaya Operasional Traffic ke Finance</span>
                </h3>
                <p id="traffic_exp_proj_label" class="text-[11px] text-black/50 dark:text-white/50 mt-0.5">-</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-traffic-expense-request').classList.add('hidden')" class="p-1 rounded-[8px] text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <div id="traffic_exp_history" class="space-y-2 empty:hidden"></div>

        <form id="form-traffic-expense" action="" method="POST" enctype="multipart/form-data" class="space-y-3.5 pt-2 border-t border-black/5 dark:border-white/5">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Kategori Biaya Operasional *</label>
                    <select id="traffic_exp_category" name="category" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
                        <option value="TRUCKING">Trucking / Armada Angkut</option>
                        <option value="LOLO">LOLO (Lift On / Lift Off)</option>
                        <option value="STG">STG (Storage / Penumpukan TPS)</option>
                        <option value="BHDL">BHDL (Behandle / Pemeriksaan Fisik)</option>
                        <option value="TKC">TKC / Gerak Kontainer</option>
                        <option value="UANG_JALAN">Uang Jalan Supir / Lapangan</option>
                        <option value="DEMURRAGE">Demurrage / Detention Pelayaran</option>
                        <option value="KARANTINA">Biaya Karantina / Instansi</option>
                        <option value="OTHER">Biaya Operasional Traffic Lainnya</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Nominal Pengajuan (IDR) *</label>
                    <input type="number" step="any" min="1" id="traffic_exp_amount" name="amount_idr" required placeholder="Contoh: 850000" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-xs">
                </div>
            </div>

            <div>
                <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Uraian / Keterangan Pengeluaran *</label>
                <input type="text" id="traffic_exp_description" name="description" required placeholder="Contoh: Biaya LOLO & Penumpukan TPS Pelabuhan Priok 1x40HC" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Vendor / Supir / Penerima Transfer</label>
                    <input type="text" id="traffic_exp_payee" name="payee_name" placeholder="Contoh: PT Depo Nusantara / Supir Budi" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
                </div>
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Bank &amp; No. Rekening Tujuan</label>
                    <input type="text" id="traffic_exp_account" name="payee_account" placeholder="Contoh: BCA 1234567890 a.n PT Depo" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-xs">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">Lampiran Bon / Invoice TPS / SJ (PDF/JPG/PNG)</label>
                    <input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs text-black/70 dark:text-white/70">
                </div>
                <div>
                    <label class="block font-semibold text-black dark:text-white mb-1 text-[12px]">CC Email Tambahan (Opsional)</label>
                    <input type="text" name="cc_emails" placeholder="ops@perusahaan.co.id" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-xs">
                </div>
            </div>

            <div class="pt-3 border-t border-black/5 dark:border-white/5 flex items-center justify-between gap-2">
                <span class="text-[11px] text-black/50 dark:text-white/50">Otomatis masuk antrian Finance &rarr; Jurnal &rarr; Rekap Pengeluaran Proyek &amp; PnL setelah dicairkan.</span>
                <div class="flex gap-2 shrink-0">
                    <button type="button" onclick="document.getElementById('modal-traffic-expense-request').classList.add('hidden')" class="btn-apple-gray !h-9 text-[12px] cursor-pointer">Batal</button>
                    @canany(['traffic.process', 'traffic.manage', 'traffic.gateout'])
                    <button type="submit" class="btn-apple-filled !h-9 text-[12px] cursor-pointer">Kirim Req Biaya ke Finance</button>
                    @endcanany
                </div>
            </div>
        </form>
    </div>
</div>

<script>
function openTrafficExpenseModalFromBtn(btn) {
    const raw = btn.getAttribute('data-traffic-expense');
    if (!raw) return;
    openTrafficExpenseModal(JSON.parse(raw));
}

function openTrafficExpenseModal(payload) {
    const p = payload || {};
    const form = document.getElementById('form-traffic-expense');
    const modal = document.getElementById('modal-traffic-expense-request');
    if (!form || !modal) return;

    form.action = `/core/traffic/${p.id}/expense-request`;
    const labelEl = document.getElementById('traffic_exp_proj_label');
    if (labelEl) {
        const finInfo = p.finance_email ? ` • Email Finance: ${p.finance_email}` : '';
        labelEl.textContent = `Proyek: ${p.project_no || '-'} • B/L: ${p.bl || '-'} • Importir: ${p.client_name || '-'}${finInfo}`;
    }

    const payeeEl = document.getElementById('traffic_exp_payee');
    const amountEl = document.getElementById('traffic_exp_amount');
    const descEl = document.getElementById('traffic_exp_description');
    const accEl = document.getElementById('traffic_exp_account');
    if (payeeEl) payeeEl.value = p.vendor_name || '';
    if (amountEl) amountEl.value = '';
    if (descEl) descEl.value = '';
    if (accEl) accEl.value = '';

    const histEl = document.getElementById('traffic_exp_history');
    if (histEl) {
        histEl.replaceChildren();
        const items = Array.isArray(p.expenses) ? p.expenses : [];
        if (items.length > 0) {
            const title = document.createElement('div');
            title.className = 'text-xs font-bold text-slate-800 dark:text-slate-100';
            title.textContent = 'Riwayat Pengajuan Biaya Traffic ke Finance';
            histEl.appendChild(title);

            items.forEach((item) => {
                const row = document.createElement('div');
                row.className = 'rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] p-2.5 flex flex-wrap items-center justify-between gap-2 text-xs';

                const left = document.createElement('div');
                const topLine = document.createElement('div');
                topLine.className = 'font-mono font-bold text-slate-800 dark:text-slate-100';
                topLine.textContent = `${item.request_no} (${item.category}) • Rp ${Number(item.amount_idr || 0).toLocaleString('id-ID')}`;
                const subLine = document.createElement('div');
                subLine.className = 'text-[11px] text-slate-500 dark:text-slate-400';
                const payeeTxt = item.payee_name ? ` • Penerima: ${item.payee_name}` : '';
                subLine.textContent = `${item.description || '-'}${payeeTxt}`;
                left.appendChild(topLine);
                left.appendChild(subLine);

                const right = document.createElement('div');
                right.className = 'flex items-center gap-1.5';
                const badge = document.createElement('span');
                badge.className = 'px-2 py-0.5 rounded-full text-[11px] font-mono font-bold ' +
                    (item.status === 'PAID'
                        ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300'
                        : (item.status === 'APPROVED'
                            ? 'bg-sky-100 text-sky-700 dark:bg-sky-950/50 dark:text-sky-300'
                            : (item.status === 'REJECTED'
                                ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300'
                                : 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300')));
                badge.textContent = item.status;
                right.appendChild(badge);

                if (item.attachment_url) {
                    const aAtt = document.createElement('a');
                    aAtt.href = item.attachment_url;
                    aAtt.target = '_blank';
                    aAtt.rel = 'noopener noreferrer';
                    aAtt.className = 'px-2 py-0.5 rounded bg-sky-100 text-[#0284c7] font-mono text-[11px] hover:underline';
                    aAtt.textContent = 'Lampiran ↓';
                    right.appendChild(aAtt);
                }
                if (item.proof_url) {
                    const aProof = document.createElement('a');
                    aProof.href = item.proof_url;
                    aProof.target = '_blank';
                    aProof.rel = 'noopener noreferrer';
                    aProof.className = 'px-2 py-0.5 rounded bg-emerald-100 text-emerald-700 font-mono text-[11px] hover:underline';
                    aProof.textContent = 'Bukti Bayar ↓';
                    right.appendChild(aProof);
                }

                row.appendChild(left);
                row.appendChild(right);
                histEl.appendChild(row);
            });
        }
    }

    modal.classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}

function openCustomsStatusModal(actionUrl, projectNo, currentChannel) {
    var form = document.getElementById('form-customs-status');
    var modal = document.getElementById('modalCustomsStatus');
    if (!form || !modal) return;
    form.action = actionUrl;
    var label = document.getElementById('customs_status_project_label');
    if (label) label.textContent = 'Proyek: ' + (projectNo || '-');
    var select = document.getElementById('customs_status_channel');
    if (select && currentChannel) select.value = currentChannel;
    modal.classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}
</script>

<!-- Modal Pop-Up Galeri & Slide Hasil Foto Traffic (Dengan Keterangan & Geser/Swipe) -->
<div id="modal-traffic-photo-gallery" class="hidden fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="tpg-title">
    <div onclick="closeTrafficPhotoGallery()" class="fixed inset-0 bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-xl w-full sm:max-w-[94vw] lg:max-w-5xl max-h-[92vh] flex flex-col overflow-hidden rounded-t-[28px] sm:rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/15 shadow-xl text-[13px]">
        <!-- Header -->
        <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-black/[0.06] dark:border-white/10 shrink-0">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h3 id="tpg-title" class="text-[16px] font-bold text-slate-900 dark:text-white truncate">Hasil Foto Dokumentasi Traffic</h3>
                    <span id="tpg-counter-badge" class="hidden px-2 py-0.5 rounded-full text-[11px] font-mono font-bold bg-sky-100 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300">1 / 1</span>
                </div>
                <p id="tpg-subtitle" class="text-[11.5px] font-mono text-slate-500 dark:text-slate-400 truncate mt-0.5">-</p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <button type="button" id="tpg-btn-upload" onclick="triggerUploadFromPhotoGallery()" class="hidden btn-apple-tinted !h-8 !px-3 !text-[11px] cursor-pointer">
                    <i data-lucide="camera" class="w-3.5 h-3.5"></i>
                    <span>Upload Foto</span>
                </button>
                <button type="button" onclick="closeTrafficPhotoGallery()" class="p-1.5 rounded-[10px] text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-black/5 dark:hover:bg-white/10 cursor-pointer" aria-label="Tutup galeri foto">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
        </div>

        <!-- Body -->
        <div class="flex-1 overflow-y-auto p-4 sm:p-5 space-y-4">
            <!-- Empty State -->
            <div id="tpg-empty-state" class="hidden py-14 px-6 text-center rounded-2xl border border-dashed border-black/15 dark:border-white/15 bg-slate-50/70 dark:bg-white/[0.02]">
                <div class="w-12 h-12 rounded-2xl bg-sky-500/10 text-sky-600 dark:text-sky-400 flex items-center justify-center mx-auto mb-3">
                    <i data-lucide="image-off" class="w-6 h-6"></i>
                </div>
                <div class="text-sm font-bold text-slate-900 dark:text-white">Belum Ada Hasil Foto Dokumentasi</div>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-md mx-auto">
                    Belum ada foto pemeriksaan fisik (SPJM/Behandle), segel kontainer, maupun foto bukti serah terima (POD) untuk shipment ini.
                </p>
                <button type="button" id="tpg-empty-upload-btn" onclick="triggerUploadFromPhotoGallery()" class="mt-4 btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">
                    <i data-lucide="camera" class="w-3.5 h-3.5"></i>
                    <span>Upload Foto Sekarang</span>
                </button>
            </div>

            <!-- Gallery Content -->
            <div id="tpg-gallery-body" class="hidden space-y-4">
                <!-- Main Slider Viewport (Supports Swipe & Drag) -->
                <div id="tpg-stage" class="relative rounded-2xl bg-slate-950 border border-black/10 dark:border-white/10 overflow-hidden select-none touch-pan-y">
                    <div id="tpg-media-wrap" class="min-h-[300px] sm:min-h-[400px] max-h-[56vh] flex items-center justify-center p-3 sm:p-4 cursor-grab active:cursor-grabbing">
                        <img id="tpg-main-img" src="" alt="Hasil Foto Dokumentasi Traffic" draggable="false" class="hidden max-h-[52vh] max-w-full w-auto object-contain rounded-xl shadow-lg transition-opacity duration-200" />
                        <div id="tpg-pdf-wrap" class="hidden w-full h-[50vh] flex flex-col items-center justify-center gap-3">
                            <iframe id="tpg-pdf-frame" src="about:blank" class="w-full h-full rounded-xl bg-white border-0" title="Pratinjau Dokumen PDF"></iframe>
                        </div>
                    </div>

                    <!-- Prev / Next Arrows (Visible when photos > 1) -->
                    <button type="button" id="tpg-prev-btn" onclick="stepTrafficPhotoSlide(-1)"
                            class="hidden absolute left-3 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-black/60 hover:bg-black/85 text-white border border-white/20 backdrop-blur-sm flex items-center justify-center shadow-lg transition-all cursor-pointer"
                            aria-label="Foto sebelumnya" title="Geser ke kiri (←)">
                        <i data-lucide="chevron-left" class="w-5 h-5"></i>
                    </button>
                    <button type="button" id="tpg-next-btn" onclick="stepTrafficPhotoSlide(1)"
                            class="hidden absolute right-3 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-black/60 hover:bg-black/85 text-white border border-white/20 backdrop-blur-sm flex items-center justify-center shadow-lg transition-all cursor-pointer"
                            aria-label="Foto berikutnya" title="Geser ke kanan (→)">
                        <i data-lucide="chevron-right" class="w-5 h-5"></i>
                    </button>

                    <!-- Bottom Overlay Swipe Hint & Dots (Visible when photos > 1) -->
                    <div id="tpg-slide-controls" class="hidden absolute bottom-3 inset-x-0 flex items-center justify-center gap-2 pointer-events-none">
                        <div id="tpg-dots" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-black/65 backdrop-blur-sm border border-white/15 pointer-events-auto"></div>
                    </div>
                </div>

                <!-- Thumbnail Strip (Visible when photos > 1) -->
                <div id="tpg-thumbs" class="hidden flex items-center gap-2 overflow-x-auto pb-1"></div>

                <!-- Caption & Metadata Details Panel -->
                <div class="rounded-2xl bg-slate-50 dark:bg-white/[0.04] border border-black/[0.06] dark:border-white/10 p-4 space-y-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="space-y-1 min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span id="tpg-stage-badge" class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300">-</span>
                                <span id="tpg-flow-badge" class="px-2 py-0.5 rounded-full text-[11px] font-mono font-bold bg-slate-200/80 text-slate-700 dark:bg-white/10 dark:text-slate-300">-</span>
                                <span id="tpg-seal-badge" class="hidden px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300"></span>
                            </div>
                            <div class="pt-1">
                                <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">Keterangan / Catatan Lapangan</div>
                                <p id="tpg-caption" class="text-[13px] font-medium text-slate-900 dark:text-white mt-0.5 leading-relaxed">-</p>
                            </div>
                        </div>

                        <!-- Actions for current slide -->
                        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                            <a id="tpg-open-full" href="#" target="_blank" rel="noopener noreferrer" class="btn-apple-gray !h-8 !px-3 !text-[11px]">
                                <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                                <span>Buka Penuh</span>
                            </a>
                            <a id="tpg-download-link" href="#" download class="btn-apple-gray !h-8 !px-3 !text-[11px]">
                                <i data-lucide="download" class="w-3.5 h-3.5"></i>
                                <span>Unduh</span>
                            </a>
                            <form id="tpg-delete-form" method="POST" action="" class="hidden inline" onsubmit="return confirm('Hapus foto dokumentasi ini secara permanen?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="inline-flex items-center gap-1 h-8 px-3 rounded-[10px] bg-rose-50 hover:bg-rose-100 text-rose-600 dark:bg-rose-950/40 dark:hover:bg-rose-950/70 dark:text-rose-300 border border-rose-200/70 dark:border-rose-800/60 text-[11px] font-semibold cursor-pointer">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    <span>Hapus</span>
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 pt-2.5 border-t border-black/[0.06] dark:border-white/10 text-[11px] text-slate-500 dark:text-slate-400">
                        <span class="inline-flex items-center gap-1">
                            <i data-lucide="clock" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Waktu: <strong id="tpg-taken-at" class="font-mono text-slate-700 dark:text-slate-200">-</strong></span>
                        </span>
                        <span class="inline-flex items-center gap-1">
                            <i data-lucide="user" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Diunggah oleh: <strong id="tpg-uploader" class="text-slate-700 dark:text-slate-200">-</strong></span>
                        </span>
                        <span class="inline-flex items-center gap-1 min-w-0">
                            <i data-lucide="file-image" class="w-3.5 h-3.5 shrink-0"></i>
                            <span id="tpg-filename" class="font-mono truncate max-w-[260px]">-</span>
                        </span>
                        <span id="tpg-swipe-tip" class="hidden ml-auto text-[11px] text-sky-600 dark:text-sky-400 font-medium">
                            Geser foto atau gunakan panah &larr; / &rarr;
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Detail Lengkap Shipment Tim Traffic -->
<div id="modal-traffic-detail" role="dialog" aria-modal="true" aria-labelledby="trf_detail_proj_link" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="closeTrafficDetailModal()" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog w-full sm:max-w-3xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-2xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-6 py-4 flex items-center justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <a id="trf_detail_proj_link" href="#" class="font-mono text-[16px] font-bold text-[#0284c7] dark:text-[#38bdf8] hover:underline tabular-nums">-</a>
                    <span id="trf_detail_service_pill" class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-white/[0.08] text-slate-700 dark:text-slate-200">-</span>
                    <span id="trf_detail_work_badge" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold">
                        <span id="trf_detail_work_dot" class="w-1.5 h-1.5 rounded-full"></span>
                        <span id="trf_detail_work_label">-</span>
                    </span>
                    <span id="trf_detail_stage_badge" class="font-mono text-[11px] text-slate-500 dark:text-slate-400">-</span>
                </div>
                <p id="trf_detail_subtitle" class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">-</p>
            </div>
            <button type="button" onclick="closeTrafficDetailModal()" aria-label="Tutup detail traffic" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 cursor-pointer">
                <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                <span>Tutup</span>
            </button>
        </div>

        <div class="px-5 sm:px-6 py-5 space-y-5 flex-1">
            {{-- Quick Action Bar --}}
            <div id="trf_detail_actions_bar" class="flex flex-wrap items-center gap-2 pb-4 border-b border-black/[0.06] dark:border-white/[0.08]"></div>

            {{-- Section 1: Kargo, Importir & Pengangkutan --}}
            <div class="space-y-2.5">
                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Kargo, Importir &amp; Pengangkutan</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-[12.5px]">
                    <div class="rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] p-3 space-y-1.5">
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Importir</span><span id="trf_detail_client" class="font-semibold text-slate-900 dark:text-white text-right">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Alamat Tujuan</span><span id="trf_detail_address" class="text-slate-700 dark:text-slate-300 text-right max-w-[200px] truncate">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">B/L / AWB</span><span id="trf_detail_bl" class="font-mono font-semibold text-slate-900 dark:text-white text-right tabular-nums">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">No. Kontainer</span><span id="trf_detail_container" class="font-mono text-slate-800 dark:text-slate-200 text-right tabular-nums">-</span></div>
                    </div>
                    <div class="rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] p-3 space-y-1.5">
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Kapal / Flight</span><span id="trf_detail_vessel" class="font-semibold text-slate-900 dark:text-white text-right">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Carrier</span><span id="trf_detail_vendor" class="text-slate-800 dark:text-slate-200 text-right">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Lokasi TPS</span><span id="trf_detail_tps" class="font-mono text-slate-800 dark:text-slate-200 text-right">-</span></div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Status ETA</span>
                            <div id="trf_detail_eta_wrap" class="flex items-center gap-1.5 flex-wrap justify-end"></div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Section 2: Kepabeanan & Status DO --}}
            <div class="space-y-2.5">
                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Kepabeanan &amp; Status Rilis DO</h4>
                <div class="rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] p-3.5 grid grid-cols-1 sm:grid-cols-2 gap-3 text-[12.5px]">
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Jalur &amp; Respon</span>
                            <div id="trf_detail_channel_wrap" class="flex items-center gap-1 flex-wrap justify-end"></div>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Nomor Segel</span>
                            <span id="trf_detail_seal" class="font-mono text-slate-800 dark:text-slate-200">-</span>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Status Rilis DO</span>
                            <span id="trf_detail_do_status" class="font-mono text-[12px] font-semibold">-</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Galeri Dokumentasi</span>
                            <span id="trf_detail_photo_info" class="font-mono text-[12px] text-slate-700 dark:text-slate-200">-</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Section 3: Armada Trucking & Pengiriman --}}
            <div class="space-y-2.5">
                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Armada Trucking &amp; Pengiriman</h4>
                <div class="rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] p-3.5 grid grid-cols-1 sm:grid-cols-2 gap-3 text-[12.5px]">
                    <div class="space-y-1.5">
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Status Pengiriman</span><span id="trf_detail_ship_status" class="font-mono font-semibold text-slate-900 dark:text-white text-right">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">No. Surat Jalan</span><span id="trf_detail_sj" class="font-mono text-slate-800 dark:text-slate-200 text-right">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Vendor Trucking</span><span id="trf_detail_trucking_vendor" class="text-slate-800 dark:text-slate-200 text-right">-</span></div>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">No. Polisi Truk</span><span id="trf_detail_plate" class="font-mono font-bold text-slate-900 dark:text-white text-right">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Nama Supir</span><span id="trf_detail_driver_name" class="font-medium text-slate-800 dark:text-slate-200 text-right">-</span></div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Kontak Supir</span>
                            <div id="trf_detail_driver_phone_wrap" class="flex items-center gap-2 justify-end font-mono text-[12px]"></div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Section 4: Biaya Operasional & Request Biaya Finance --}}
            <div class="space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Biaya Operasional &amp; Request Biaya Finance</h4>
                    <span id="trf_detail_total_cost" class="font-mono text-[12px] font-semibold text-emerald-700 dark:text-emerald-300">Total Biaya Ops: Rp 0</span>
                </div>
                <div id="trf_detail_expenses_list" class="space-y-2"></div>
            </div>
        </div>

        <div class="sticky bottom-0 z-10 bg-white dark:bg-[#1C1C1E] border-t border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-6 py-3.5 flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex flex-wrap items-center gap-1.5 text-[11.5px]">
                <span class="text-slate-400 dark:text-slate-500 mr-1">SJ:</span>
                <a id="trf_detail_sj_fcl" href="#" target="_blank" rel="noopener noreferrer" class="btn-apple-gray !h-8 !px-2.5 !text-[11.5px]">FCL</a>
                <a id="trf_detail_sj_lcl" href="#" target="_blank" rel="noopener noreferrer" class="btn-apple-gray !h-8 !px-2.5 !text-[11.5px]">LCL/Air</a>
                <a id="trf_detail_sj_kb" href="#" target="_blank" rel="noopener noreferrer" class="btn-apple-gray !h-8 !px-2.5 !text-[11.5px]">Antar Pabrik</a>
                <a id="trf_detail_sj_empty" href="#" target="_blank" rel="noopener noreferrer" class="btn-apple-gray !h-8 !px-2.5 !text-[11.5px]">Empty Depo</a>
            </div>
            <div class="flex items-center gap-2">
                <a id="trf_detail_open_project" href="#" class="btn-apple-tinted !h-8 !px-3 !text-[12px]">Buka Proyek &rarr;</a>
                <button type="button" onclick="closeTrafficDetailModal()" class="btn-apple-gray !h-8 !px-3 !text-[12px] cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
const trafficPhotoGalleryState = {
    payload: null,
    index: 0,
    dragStartX: null,
    dragging: false,
};

function openTrafficPhotoGalleryFromBtn(btn) {
    const raw = btn.getAttribute('data-traffic-photos');
    if (!raw) return;
    try {
        openTrafficPhotoGallery(JSON.parse(raw), 0);
    } catch (e) {
        console.error('Gagal membaca data galeri foto traffic:', e);
    }
}

function openTrafficPhotoGallery(payload, startIndex = 0) {
    const modal = document.getElementById('modal-traffic-photo-gallery');
    if (!modal || !payload) return;

    trafficPhotoGalleryState.payload = payload;
    const photos = Array.isArray(payload.photos) ? payload.photos : [];
    trafficPhotoGalleryState.index = Math.max(0, Math.min(startIndex, Math.max(0, photos.length - 1)));

    const sub = document.getElementById('tpg-subtitle');
    if (sub) {
        const parts = [
            payload.shipment_number || '-',
            payload.bl_number ? 'B/L: ' + payload.bl_number : null,
            payload.container_no ? 'Kontainer: ' + payload.container_no : null,
            payload.client_name || null,
        ].filter(Boolean);
        sub.textContent = parts.join(' • ');
    }

    const headerUploadBtn = document.getElementById('tpg-btn-upload');
    const emptyUploadBtn = document.getElementById('tpg-empty-upload-btn');
    if (headerUploadBtn) headerUploadBtn.classList.toggle('hidden', !payload.can_upload);
    if (emptyUploadBtn) emptyUploadBtn.classList.toggle('hidden', !payload.can_upload);

    const emptyState = document.getElementById('tpg-empty-state');
    const bodyEl = document.getElementById('tpg-gallery-body');
    const counterBadge = document.getElementById('tpg-counter-badge');

    if (photos.length === 0) {
        emptyState?.classList.remove('hidden');
        bodyEl?.classList.add('hidden');
        counterBadge?.classList.add('hidden');
    } else {
        emptyState?.classList.add('hidden');
        bodyEl?.classList.remove('hidden');
        counterBadge?.classList.remove('hidden');
        renderTrafficPhotoSlide();
    }

    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
    if (window.lucide) window.lucide.createIcons();
}

function closeTrafficPhotoGallery() {
    const modal = document.getElementById('modal-traffic-photo-gallery');
    if (!modal) return;
    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    const pdfFrame = document.getElementById('tpg-pdf-frame');
    if (pdfFrame) pdfFrame.src = 'about:blank';
}

function triggerUploadFromPhotoGallery() {
    const p = trafficPhotoGalleryState.payload;
    closeTrafficPhotoGallery();
    if (!p) return;
    openPhotoInspectionModal(p.shipment_id, p.shipment_number, p.container_no || '', p.seal_no || '');
}

function stepTrafficPhotoSlide(delta) {
    const photos = trafficPhotoGalleryState.payload?.photos || [];
    if (photos.length <= 1) return;
    trafficPhotoGalleryState.index = (trafficPhotoGalleryState.index + delta + photos.length) % photos.length;
    renderTrafficPhotoSlide();
}

function goToTrafficPhotoSlide(idx) {
    const photos = trafficPhotoGalleryState.payload?.photos || [];
    if (idx < 0 || idx >= photos.length) return;
    trafficPhotoGalleryState.index = idx;
    renderTrafficPhotoSlide();
}

function renderTrafficPhotoSlide() {
    const photos = trafficPhotoGalleryState.payload?.photos || [];
    if (!photos.length) return;

    const idx = trafficPhotoGalleryState.index;
    const item = photos[idx];
    const hasMulti = photos.length > 1;

    const counterBadge = document.getElementById('tpg-counter-badge');
    if (counterBadge) counterBadge.textContent = `Foto ${idx + 1} / ${photos.length}`;

    const imgEl = document.getElementById('tpg-main-img');
    const pdfWrap = document.getElementById('tpg-pdf-wrap');
    const pdfFrame = document.getElementById('tpg-pdf-frame');

    if (item.is_pdf) {
        imgEl?.classList.add('hidden');
        pdfWrap?.classList.remove('hidden');
        if (pdfFrame) pdfFrame.src = item.url;
    } else {
        pdfWrap?.classList.add('hidden');
        if (pdfFrame) pdfFrame.src = 'about:blank';
        if (imgEl) {
            imgEl.src = item.url;
            imgEl.alt = item.caption || item.stage_label || 'Foto Dokumentasi Traffic';
            imgEl.classList.remove('hidden');
        }
    }

    document.getElementById('tpg-prev-btn')?.classList.toggle('hidden', !hasMulti);
    document.getElementById('tpg-next-btn')?.classList.toggle('hidden', !hasMulti);
    document.getElementById('tpg-slide-controls')?.classList.toggle('hidden', !hasMulti);
    document.getElementById('tpg-swipe-tip')?.classList.toggle('hidden', !hasMulti);

    // Caption & Metadata
    const stageBadge = document.getElementById('tpg-stage-badge');
    if (stageBadge) stageBadge.textContent = item.stage_label || 'Dokumentasi Lapangan';

    const flowBadge = document.getElementById('tpg-flow-badge');
    if (flowBadge) flowBadge.textContent = item.source === 'POD' ? 'POD' : (item.flow_type || 'IMPORT');

    const sealBadge = document.getElementById('tpg-seal-badge');
    if (sealBadge) {
        if (item.seal_number) {
            sealBadge.textContent = 'Segel: ' + item.seal_number;
            sealBadge.classList.remove('hidden');
        } else {
            sealBadge.classList.add('hidden');
        }
    }

    const capEl = document.getElementById('tpg-caption');
    if (capEl) {
        capEl.textContent = item.caption ? item.caption : 'Tidak ada catatan keterangan tambahan untuk foto ini.';
    }

    const takenEl = document.getElementById('tpg-taken-at');
    if (takenEl) takenEl.textContent = item.taken_at || '-';

    const upEl = document.getElementById('tpg-uploader');
    if (upEl) upEl.textContent = item.uploader || 'Tim Lapangan';

    const fnEl = document.getElementById('tpg-filename');
    if (fnEl) fnEl.textContent = item.file_name || '-';

    const fullLink = document.getElementById('tpg-open-full');
    if (fullLink) fullLink.href = item.url || '#';

    const dlLink = document.getElementById('tpg-download-link');
    if (dlLink) {
        dlLink.href = item.url || '#';
        dlLink.setAttribute('download', item.file_name || 'foto-traffic');
    }

    const delForm = document.getElementById('tpg-delete-form');
    if (delForm) {
        if (item.delete_url) {
            delForm.action = item.delete_url;
            delForm.classList.remove('hidden');
        } else {
            delForm.action = '';
            delForm.classList.add('hidden');
        }
    }

    // Slide Indicator Dots
    const dotsEl = document.getElementById('tpg-dots');
    if (dotsEl) {
        dotsEl.innerHTML = '';
        if (hasMulti) {
            photos.forEach((_, i) => {
                const dot = document.createElement('button');
                dot.type = 'button';
                dot.setAttribute('aria-label', `Foto ke-${i + 1}`);
                dot.className = i === idx
                    ? 'w-5 h-2 rounded-full bg-sky-400 transition-all cursor-pointer'
                    : 'w-2 h-2 rounded-full bg-white/40 hover:bg-white/75 transition-all cursor-pointer';
                dot.addEventListener('click', () => goToTrafficPhotoSlide(i));
                dotsEl.appendChild(dot);
            });
        }
    }

    // Thumbnail Strip
    const thumbsEl = document.getElementById('tpg-thumbs');
    if (thumbsEl) {
        thumbsEl.innerHTML = '';
        thumbsEl.classList.toggle('hidden', !hasMulti);
        if (hasMulti) {
            photos.forEach((p, i) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'relative shrink-0 w-20 h-14 rounded-xl overflow-hidden border-2 transition-all cursor-pointer ' + (
                    i === idx
                        ? 'border-sky-500 ring-2 ring-sky-500/30 opacity-100 scale-[1.02]'
                        : 'border-black/10 dark:border-white/10 opacity-65 hover:opacity-100'
                );
                btn.title = (p.stage_label || '') + (p.caption ? ' — ' + p.caption : '');
                btn.addEventListener('click', () => goToTrafficPhotoSlide(i));

                if (p.is_pdf) {
                    const box = document.createElement('div');
                    box.className = 'w-full h-full bg-slate-800 text-white flex flex-col items-center justify-center text-[11px] font-mono font-bold';
                    box.textContent = 'PDF';
                    btn.appendChild(box);
                } else {
                    const thumbImg = document.createElement('img');
                    thumbImg.src = p.url;
                    thumbImg.alt = p.stage_label || 'Thumb';
                    thumbImg.className = 'w-full h-full object-cover';
                    thumbImg.loading = 'lazy';
                    btn.appendChild(thumbImg);
                }

                const num = document.createElement('span');
                num.className = 'absolute bottom-1 right-1 px-1 py-0.5 rounded bg-black/70 text-white font-mono text-[11px] font-bold leading-tight';
                num.textContent = String(i + 1);
                btn.appendChild(num);

                thumbsEl.appendChild(btn);
            });
        }
    }

    if (window.lucide) window.lucide.createIcons();
}

// Swipe (touch & pointer drag) + Keyboard navigation for Traffic Photo Gallery
(function bindTrafficPhotoGalleryInteractions() {
    const mediaWrap = document.getElementById('tpg-media-wrap');
    if (mediaWrap) {
        mediaWrap.addEventListener('pointerdown', (e) => {
            if (e.button !== undefined && e.button !== 0) return;
            trafficPhotoGalleryState.dragStartX = e.clientX;
            trafficPhotoGalleryState.dragging = true;
        });

        mediaWrap.addEventListener('pointerup', (e) => {
            if (!trafficPhotoGalleryState.dragging || trafficPhotoGalleryState.dragStartX === null) return;
            const deltaX = e.clientX - trafficPhotoGalleryState.dragStartX;
            trafficPhotoGalleryState.dragStartX = null;
            trafficPhotoGalleryState.dragging = false;
            if (Math.abs(deltaX) >= 40) {
                stepTrafficPhotoSlide(deltaX < 0 ? 1 : -1);
            }
        });

        mediaWrap.addEventListener('pointercancel', () => {
            trafficPhotoGalleryState.dragStartX = null;
            trafficPhotoGalleryState.dragging = false;
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            ['modal-vessel-tracking', 'modal-gate-out', 'modal-cost-recap', 'modal-pod', 'modal-inspection-photo', 'modalCustomsStatus', 'modal-traffic-expense-request', 'modal-traffic-detail'].forEach((id) => {
                document.getElementById(id)?.classList.add('hidden');
            });
        }
        const modal = document.getElementById('modal-traffic-photo-gallery');
        if (!modal || modal.classList.contains('hidden')) return;
        if (e.key === 'Escape') {
            closeTrafficPhotoGallery();
        } else if (e.key === 'ArrowLeft') {
            e.preventDefault();
            stepTrafficPhotoSlide(-1);
        } else if (e.key === 'ArrowRight') {
            e.preventDefault();
            stepTrafficPhotoSlide(1);
        }
    });
})();

function closeTrafficDetailModal() {
    document.getElementById('modal-traffic-detail')?.classList.add('hidden');
}

function openVesselTrackingFromDetailBtn(btn) {
    const raw = btn.getAttribute('data-traffic-detail');
    if (!raw) return;
    const d = JSON.parse(raw);
    openVesselTrackingModal(
        d.id,
        d.shipment_number,
        d.vessel_name || '',
        d.voyage_no || '',
        d.vendor_id || '',
        d.bl_number || '',
        d.pol || '',
        d.pod || '',
        d.tps_location || '',
        d.eta_input || '',
        d.ata_input || '',
        d.notes || '',
        Boolean(d.is_air),
        d.tracking_links || {}
    );
}

function openTrafficDetailModalFromBtn(btn) {
    const raw = btn.getAttribute('data-traffic-detail');
    if (!raw) return;
    openTrafficDetailModal(JSON.parse(raw));
}

function makeTrafficDetailBtn(label, iconName, cls, handler) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = cls;
    const ico = document.createElement('i');
    ico.setAttribute('data-lucide', iconName);
    ico.setAttribute('aria-hidden', 'true');
    ico.className = 'w-3.5 h-3.5 shrink-0';
    const txt = document.createElement('span');
    txt.textContent = label;
    btn.appendChild(ico);
    btn.appendChild(txt);
    btn.addEventListener('click', handler);
    return btn;
}

function openTrafficDetailModal(d) {
    if (!d) return;

    const projLink = document.getElementById('trf_detail_proj_link');
    if (projLink) {
        projLink.textContent = d.shipment_number || '-';
        projLink.href = d.show_url || '#';
    }
    const openProj = document.getElementById('trf_detail_open_project');
    if (openProj) openProj.href = d.show_url || '#';

    const srvEl = document.getElementById('trf_detail_service_pill');
    if (srvEl) srvEl.textContent = d.service_label || '-';

    const workBadge = document.getElementById('trf_detail_work_badge');
    const workDot = document.getElementById('trf_detail_work_dot');
    const workLabel = document.getElementById('trf_detail_work_label');
    if (workBadge) workBadge.className = `inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold ${d.work_status_badge || ''}`;
    if (workDot) workDot.className = `w-1.5 h-1.5 rounded-full ${d.work_status_dot || ''}`;
    if (workLabel) workLabel.textContent = d.work_status_label || '-';

    const stageEl = document.getElementById('trf_detail_stage_badge');
    if (stageEl) stageEl.textContent = d.status_tahap || '-';

    const subEl = document.getElementById('trf_detail_subtitle');
    if (subEl) subEl.textContent = `${d.client_name || '-'} · B/L ${d.bl_number || '-'}`;

    document.getElementById('trf_detail_client').textContent = d.client_name || '-';
    document.getElementById('trf_detail_address').textContent = d.client_address || '-';
    document.getElementById('trf_detail_bl').textContent = d.bl_number || '-';
    document.getElementById('trf_detail_container').textContent = d.container_no || '-';

    const vesselTxt = (d.vessel_name || (d.is_air ? 'Penerbangan' : 'Kapal Belum Diset')) + (d.voyage_no ? ` (${d.voyage_no})` : '');
    document.getElementById('trf_detail_vessel').textContent = vesselTxt;
    document.getElementById('trf_detail_vendor').textContent = d.vendor_name || '-';
    document.getElementById('trf_detail_tps').textContent = d.tps_location || '-';

    // Quick Action Bar
    const actionsBar = document.getElementById('trf_detail_actions_bar');
    if (actionsBar) {
        actionsBar.replaceChildren();
        if (d.is_gate_out) {
            actionsBar.appendChild(makeTrafficDetailBtn('Konfirmasi POD', 'check', 'btn-apple-filled !bg-[#34C759] hover:!bg-[#248A3D] !h-8 !px-3 !text-[12px] cursor-pointer', () => {
                closeTrafficDetailModal();
                openPodModal(d.id, d.shipment_number);
            }));
            actionsBar.appendChild(makeTrafficDetailBtn('Update Armada', 'truck', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] cursor-pointer', () => {
                closeTrafficDetailModal();
                openGateOutModal(d.id, d.shipment_number, d.client_name || '', d.trucking_vendor_name || '', {
                    plate: d.truck_plate_number || '',
                    driverName: d.driver_name || '',
                    driverPhone: d.driver_phone || '',
                    suratJalan: d.surat_jalan_number || '',
                    destination: d.client_address || '',
                });
            }));
        } else if (!d.is_delivered) {
            actionsBar.appendChild(makeTrafficDetailBtn('Pilih Trucking & Gate Out', 'truck', 'btn-apple-filled !h-8 !px-3 !text-[12px] cursor-pointer', () => {
                closeTrafficDetailModal();
                openGateOutModal(d.id, d.shipment_number, d.client_name || '', d.trucking_vendor_name || '', {
                    plate: d.truck_plate_number || '',
                    driverName: d.driver_name || '',
                    driverPhone: d.driver_phone || '',
                    suratJalan: d.surat_jalan_number || '',
                    destination: d.client_address || '',
                });
            }));
        }
        actionsBar.appendChild(makeTrafficDetailBtn('Live Radar & ETA', 'radar', 'btn-apple-tinted !h-8 !px-3 !text-[12px] cursor-pointer', () => {
            closeTrafficDetailModal();
            openVesselTrackingModal(
                d.id,
                d.shipment_number,
                d.vessel_name || '',
                d.voyage_no || '',
                d.vendor_id || '',
                d.bl_number || '',
                d.pol || '',
                d.pod || '',
                d.tps_location || '',
                d.eta_input || '',
                d.ata_input || '',
                d.notes || '',
                Boolean(d.is_air),
                d.tracking_links || {}
            );
        }));
        actionsBar.appendChild(makeTrafficDetailBtn('Atur Jalur', 'shield', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] cursor-pointer', () => {
            closeTrafficDetailModal();
            openCustomsStatusModal(d.customs_action_url, d.shipment_number, d.channel);
        }));
        actionsBar.appendChild(makeTrafficDetailBtn(`Hasil Foto (${d.photo_count || 0})`, 'images', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] cursor-pointer', () => {
            closeTrafficDetailModal();
            openTrafficPhotoGallery(d.gallery_payload, 0);
        }));
        actionsBar.appendChild(makeTrafficDetailBtn('Upload Foto', 'camera', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] cursor-pointer', () => {
            closeTrafficDetailModal();
            openPhotoInspectionModal(d.id, d.shipment_number, d.container_no || '', d.seal_no || '');
        }));
        actionsBar.appendChild(makeTrafficDetailBtn('Req Biaya', 'wallet', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] text-[#0284c7] dark:text-[#38bdf8] cursor-pointer', () => {
            closeTrafficDetailModal();
            openTrafficExpenseModal(d.expense_payload);
        }));
        actionsBar.appendChild(makeTrafficDetailBtn('Rekap Biaya', 'receipt', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] cursor-pointer', () => {
            closeTrafficDetailModal();
            openCostRecapModal(d.id, d.shipment_number, d.operation_costs || [], d.trucking_vendor_name || '');
        }));
    }

    // ETA wrap
    const etaWrap = document.getElementById('trf_detail_eta_wrap');
    if (etaWrap) {
        etaWrap.replaceChildren();
        const badge = document.createElement('span');
        badge.className = `inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold font-mono ${d.eta_badge_class || ''}`;
        badge.textContent = d.eta_detail || '-';
        etaWrap.appendChild(badge);
        if (d.eta_alert_level === 'HIGH') {
            const todoA = document.createElement('a');
            todoA.href = d.todos_url || '#';
            todoA.className = 'inline-flex items-center px-1.5 py-0.5 rounded bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38bdf8] text-[11px] font-semibold hover:underline';
            todoA.textContent = 'To-Do List';
            etaWrap.appendChild(todoA);
        }
    }

    // Channel & responses
    const chWrap = document.getElementById('trf_detail_channel_wrap');
    if (chWrap) {
        chWrap.replaceChildren();
        const chSpan = document.createElement('span');
        if (d.channel) {
            const chColor = d.channel === 'HIJAU'
                ? 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158]'
                : (d.channel === 'MERAH'
                    ? 'bg-[#FF3B30]/15 text-[#C41E17] dark:text-[#FF453A]'
                    : (d.channel === 'HOLD'
                        ? 'bg-[#AF52DE]/15 text-[#8E44AD] dark:text-[#BF5AF2]'
                        : 'bg-[#FF9500]/15 text-[#B25E00] dark:text-[#FF9F0A]'));
            chSpan.className = `inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold font-mono ${chColor}`;
            chSpan.textContent = `JALUR ${d.channel}`;
        } else {
            chSpan.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300';
            chSpan.textContent = 'Belum Penjaluran';
        }
        chWrap.appendChild(chSpan);
        [['SPJM', d.spjm, 'bg-[#FF3B30]/15 text-[#FF3B30]'], ['NPD', d.npd, 'bg-[#FF9500]/15 text-[#FF9500]'], ['DNP', d.dnp, 'bg-[#FF9500]/15 text-[#FF9500]']].forEach(([lbl, flag, cls]) => {
            if (flag) {
                const s = document.createElement('span');
                s.className = `px-1.5 py-0.5 rounded text-[11px] font-bold ${cls}`;
                s.textContent = lbl;
                chWrap.appendChild(s);
            }
        });
    }

    document.getElementById('trf_detail_seal').textContent = d.seal_no || '-';

    const doSt = document.getElementById('trf_detail_do_status');
    if (doSt) {
        if (d.do_is_released) {
            doSt.className = 'font-mono text-[12px] font-bold text-[#248A3D] dark:text-[#30D158]';
            doSt.textContent = `RILIS (${d.do_number || 'DO Valid'})`;
        } else {
            doSt.className = 'font-mono text-[12px] font-semibold text-amber-600 dark:text-amber-400';
            doSt.textContent = 'PARALEL (DO PROSES)';
        }
    }
    document.getElementById('trf_detail_photo_info').textContent = `${d.photo_count || 0} Foto / Dokumen`;

    // Trucking & Delivery
    document.getElementById('trf_detail_ship_status').textContent = d.is_delivered ? 'Kargo Selesai (POD)' : (d.shipping_status || '-');
    document.getElementById('trf_detail_sj').textContent = d.surat_jalan_number || '-';
    document.getElementById('trf_detail_trucking_vendor').textContent = d.trucking_vendor_name || '-';
    document.getElementById('trf_detail_plate').textContent = d.truck_plate_number || '-';
    document.getElementById('trf_detail_driver_name').textContent = d.driver_name || 'Supir belum diset';

    const phoneWrap = document.getElementById('trf_detail_driver_phone_wrap');
    if (phoneWrap) {
        phoneWrap.replaceChildren();
        if (d.driver_phone) {
            const telA = document.createElement('a');
            telA.href = `tel:${d.driver_phone}`;
            telA.className = 'text-[#0284c7] dark:text-[#38bdf8] hover:underline font-semibold';
            telA.textContent = d.driver_phone;
            phoneWrap.appendChild(telA);
            if (d.driver_wa_url) {
                const waA = document.createElement('a');
                waA.href = d.driver_wa_url;
                waA.target = '_blank';
                waA.rel = 'noopener noreferrer';
                waA.className = 'px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-sans text-[11px] font-semibold hover:underline';
                waA.textContent = 'WhatsApp';
                phoneWrap.appendChild(waA);
            }
        } else {
            const empty = document.createElement('span');
            empty.className = 'text-slate-400';
            empty.textContent = '-';
            phoneWrap.appendChild(empty);
        }
    }

    // Expenses & Costs
    const totalCostEl = document.getElementById('trf_detail_total_cost');
    if (totalCostEl) {
        const amt = Number(d.total_operation_costs || 0);
        totalCostEl.textContent = `Total Biaya Ops: Rp ${amt.toLocaleString('id-ID')}`;
    }

    const expList = document.getElementById('trf_detail_expenses_list');
    if (expList) {
        expList.replaceChildren();
        const expenses = Array.isArray(d.expense_payload?.expenses) ? d.expense_payload.expenses : [];
        if (expenses.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'text-[12px] text-slate-400 dark:text-slate-500';
            empty.textContent = 'Belum ada pengajuan biaya ke Finance.';
            expList.appendChild(empty);
        } else {
            expenses.forEach((er) => {
                const row = document.createElement('div');
                row.className = 'rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-[11.5px] font-mono';
                const left = document.createElement('div');
                left.className = 'min-w-0 text-slate-700 dark:text-slate-200';
                left.textContent = `${er.request_no} (${er.category}) · Rp ${Number(er.amount_idr || 0).toLocaleString('id-ID')}${er.description ? ' — ' + er.description : ''}`;
                const right = document.createElement('div');
                right.className = 'flex items-center gap-2 shrink-0';
                const st = document.createElement('span');
                st.className = 'font-bold text-slate-900 dark:text-white';
                st.textContent = er.status;
                right.appendChild(st);
                if (er.attachment_url) {
                    const att = document.createElement('a');
                    att.href = er.attachment_url;
                    att.target = '_blank';
                    att.rel = 'noopener noreferrer';
                    att.className = 'text-[#0284c7] hover:underline font-sans';
                    att.textContent = 'Lampiran';
                    right.appendChild(att);
                }
                if (er.proof_url) {
                    const prf = document.createElement('a');
                    prf.href = er.proof_url;
                    prf.target = '_blank';
                    prf.rel = 'noopener noreferrer';
                    prf.className = 'text-emerald-600 hover:underline font-sans';
                    prf.textContent = 'Bukti';
                    right.appendChild(prf);
                }
                row.appendChild(left);
                row.appendChild(right);
                expList.appendChild(row);
            });
        }
    }

    // Footer SJ links
    document.getElementById('trf_detail_sj_fcl').href = d.sj_fcl || '#';
    document.getElementById('trf_detail_sj_lcl').href = d.sj_lcl || '#';
    document.getElementById('trf_detail_sj_kb').href = d.sj_inter_factory || '#';
    document.getElementById('trf_detail_sj_empty').href = d.sj_empty_depo || '#';

    document.getElementById('modal-traffic-detail').classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}
</script>
@endsection
