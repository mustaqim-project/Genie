@extends('layouts.app')

@section('title', 'Salesman Tracking Enterprise')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
<style>
    .leaflet-popup-content-wrapper {
        border-radius: 12px;
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.35);
    }
    .leaflet-container {
        font-family: inherit;
        z-index: 10;
    }
    @keyframes pulse-ring {
        0% { transform: scale(0.9); opacity: 0.8; }
        70% { transform: scale(2.1); opacity: 0; }
        100% { transform: scale(2.1); opacity: 0; }
    }
    .live-dot-ring {
        animation: pulse-ring 1.8s cubic-bezier(0.215, 0.61, 0.355, 1) infinite;
    }
</style>
@endpush

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
@endpush

@section('content')
<div class="max-w-[1440px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-24 lg:pb-12"
     x-data="{
        activeTab: '{{ $tab }}',
        showTargetModal: false,
        targetForm: {
            sales_user_id: '{{ $salesTeam->first()?->id ?? '' }}',
            period_year: {{ $year }},
            period_month: {{ $month }},
            target_revenue_idr: 150000000,
            target_visits: 30,
            target_new_clients: 5,
            target_deals: 6,
            notes: ''
        },
        openTargetModal(row) {
            if (row) {
                this.targetForm.sales_user_id = row.sales_user_id;
                this.targetForm.target_revenue_idr = row.target_revenue_idr || 150000000;
                this.targetForm.target_visits = row.target_visits || 30;
                this.targetForm.target_new_clients = row.target_new_clients || 5;
                this.targetForm.target_deals = row.target_deals || 6;
                this.targetForm.notes = row.notes || '';
            }
            this.showTargetModal = true;
        }
     }">

    <!-- Toolbar Header -->
    <header class="rounded-[16px] backdrop-blur-md bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 px-4 sm:px-6 py-4 flex flex-col lg:flex-row items-start lg:items-center justify-between gap-4 shadow-sm">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <div class="w-9 h-9 rounded-[10px] bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center">
                    <i data-lucide="radar" class="w-5 h-5"></i>
                </div>
                <h1 class="text-[20px] sm:text-[22px] font-bold text-slate-900 dark:text-white tracking-tight">
                    Salesman Tracking Enterprise
                </h1>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    Live GPS &amp; Field Intelligence
                </span>
            </div>
            <p class="text-[13px] text-slate-500 dark:text-slate-400 mt-1">
                Pelacakan lokasi salesman real-time, pemutaran rute harian, pemantauan target &amp; pencapaian, serta laporan aktivitas tim lapangan.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <button type="button" onclick="sendMyLocationPing()" id="btnPingLocation"
                    class="px-3.5 py-2 rounded-[10px] text-[12px] font-semibold bg-emerald-600 hover:bg-emerald-500 text-white transition flex items-center gap-1.5 shadow-sm cursor-pointer active:scale-[0.98]">
                <i data-lucide="navigation" class="w-3.5 h-3.5"></i>
                <span>Kirim Ping Lokasi Saya</span>
            </button>
            <a href="{{ route('crm.sales-visits.index') }}"
               class="px-3.5 py-2 rounded-[10px] text-[12px] font-semibold bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-white/15 transition flex items-center gap-1.5">
                <i data-lucide="map-pin" class="w-3.5 h-3.5"></i>
                <span>Log Kunjungan</span>
            </a>
        </div>
    </header>

    @if(session('success'))
    <div class="rounded-[12px] bg-emerald-500/10 border border-emerald-500/20 px-4 py-3 flex items-center gap-2.5 text-emerald-700 dark:text-emerald-300 text-[13px] font-medium">
        <i data-lucide="check-circle" class="w-4 h-4 shrink-0"></i>
        <span>{{ session('success') }}</span>
    </div>
    @endif

    <!-- Bento KPI Summary -->
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3.5">
        <div class="rounded-[14px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 shadow-sm">
            <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Tim Lapangan Aktif</div>
            <div class="text-2xl font-bold text-slate-900 dark:text-white mt-1">
                <span id="kpiActiveField">{{ $kpis['active_field'] }}</span>
                <span class="text-xs font-normal text-slate-400">/ {{ $kpis['total_salesmen'] }}</span>
            </div>
        </div>
        <div class="rounded-[14px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 shadow-sm">
            <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Sedang di Klien</div>
            <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1" id="kpiAtClient">{{ $kpis['at_client'] }}</div>
        </div>
        <div class="rounded-[14px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 shadow-sm">
            <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Kunjungan Hari Ini</div>
            <div class="text-2xl font-bold text-[#0284c7] mt-1">{{ number_format($kpis['visits_today']) }}</div>
        </div>
        <div class="rounded-[14px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 shadow-sm">
            <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Deal Closed Hari Ini</div>
            <div class="text-2xl font-bold text-indigo-600 dark:text-indigo-400 mt-1">{{ number_format($kpis['deals_today']) }}</div>
        </div>
        <div class="rounded-[14px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 shadow-sm">
            <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Realisasi Bulan Ini</div>
            <div class="text-lg font-bold text-slate-900 dark:text-white mt-1 truncate">
                Rp {{ number_format($kpis['total_actual_revenue'] / 1000000, 1) }} Jt
            </div>
            <div class="text-[10px] text-slate-400">Target: Rp {{ number_format($kpis['total_target_revenue'] / 1000000, 1) }} Jt</div>
        </div>
        <div class="rounded-[14px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 shadow-sm">
            <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Anomali Mock GPS</div>
            <div class="text-2xl font-bold {{ $kpis['mock_alerts'] > 0 ? 'text-rose-500' : 'text-slate-400' }} mt-1">
                {{ $kpis['mock_alerts'] }}
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="flex flex-wrap items-center gap-1.5 p-1.5 rounded-[14px] bg-slate-200/70 dark:bg-white/5 border border-black/5 dark:border-white/10 w-fit">
        <button type="button" @click="activeTab = 'live'; setTimeout(() => window.liveMap && window.liveMap.invalidateSize(), 150)"
                :class="activeTab === 'live' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="px-3.5 py-2 rounded-[10px] text-[12px] font-semibold transition flex items-center gap-1.5 cursor-pointer">
            <i data-lucide="radio" class="w-3.5 h-3.5"></i>
            <span>Lacak Lokasi Real-Time</span>
        </button>
        <button type="button" @click="activeTab = 'routes'; setTimeout(() => window.routeMap && window.routeMap.invalidateSize(), 150)"
                :class="activeTab === 'routes' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="px-3.5 py-2 rounded-[10px] text-[12px] font-semibold transition flex items-center gap-1.5 cursor-pointer">
            <i data-lucide="route" class="w-3.5 h-3.5"></i>
            <span>Riwayat Kunjungan &amp; Rute Harian</span>
        </button>
        <button type="button" @click="activeTab = 'targets'"
                :class="activeTab === 'targets' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="px-3.5 py-2 rounded-[10px] text-[12px] font-semibold transition flex items-center gap-1.5 cursor-pointer">
            <i data-lucide="target" class="w-3.5 h-3.5"></i>
            <span>Target &amp; Pencapaian</span>
        </button>
        <button type="button" @click="activeTab = 'reports'"
                :class="activeTab === 'reports' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="px-3.5 py-2 rounded-[10px] text-[12px] font-semibold transition flex items-center gap-1.5 cursor-pointer">
            <i data-lucide="file-bar-chart" class="w-3.5 h-3.5"></i>
            <span>Laporan Aktivitas Tim Lapangan</span>
        </button>
    </div>

    <!-- ========================================================= -->
    <!-- TAB 1: LACAK LOKASI REAL-TIME                             -->
    <!-- ========================================================= -->
    <div x-show="activeTab === 'live'" x-cloak class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-8 rounded-[16px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 overflow-hidden shadow-sm">
            <div class="px-4 py-3 border-b border-black/5 dark:border-white/10 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="text-[13px] font-semibold text-slate-900 dark:text-white">Peta Radar Salesman Real-Time</span>
                    <span class="text-[11px] text-slate-400" id="liveLastUpdated">Auto-refresh 30d</span>
                </div>
                <button type="button" onclick="refreshLiveRadar()"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-[#0284c7]/10 text-[#0284c7] hover:bg-[#0284c7]/20 transition cursor-pointer">
                    Refresh Sekarang
                </button>
            </div>
            <div id="liveRadarMap" class="w-full h-[460px] bg-slate-900"></div>
        </div>

        <div class="lg:col-span-4 rounded-[16px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 shadow-sm flex flex-col max-h-[520px]">
            <h3 class="text-[14px] font-bold text-slate-900 dark:text-white mb-3">Status Tim Lapangan ({{ $date }})</h3>
            <div class="space-y-2.5 overflow-y-auto pr-1 flex-1" id="liveSalesmenList">
                @forelse($liveSalesmen as $sm)
                <div class="p-3 rounded-[12px] bg-slate-50 dark:bg-white/[0.04] border border-black/5 dark:border-white/10 hover:border-[#0284c7]/40 transition cursor-pointer"
                     onclick="focusSalesmanOnMap({{ $sm['latitude'] ?? 'null' }}, {{ $sm['longitude'] ?? 'null' }})">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-[13px] font-semibold text-slate-900 dark:text-white">{{ $sm['name'] }}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                {{ $sm['team'] }} &bull; {{ $sm['work_mode'] }}
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold
                            @if($sm['status'] === 'AT_CLIENT') bg-emerald-500/15 text-emerald-600 dark:text-emerald-400
                            @elseif($sm['status'] === 'ACTIVE') bg-sky-500/15 text-sky-600 dark:text-sky-400
                            @elseif($sm['status'] === 'CHECKED_IN') bg-indigo-500/15 text-indigo-600 dark:text-indigo-400
                            @elseif($sm['status'] === 'IDLE') bg-amber-500/15 text-amber-600 dark:text-amber-400
                            @else bg-slate-500/15 text-slate-500 @endif">
                            {{ $sm['status'] }}
                        </span>
                    </div>
                    <div class="mt-2 grid grid-cols-3 gap-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                        <div>Masuk: <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $sm['clock_in_at'] ?? '-' }}</span></div>
                        <div>Visit: <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $sm['visits_today'] }}</span></div>
                        <div>Update: <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $sm['last_seen_human'] }}</span></div>
                    </div>
                    @if($sm['active_client'])
                        <div class="mt-1.5 text-[11px] text-emerald-600 dark:text-emerald-400 font-medium truncate">
                            Klien: {{ $sm['active_client'] }}
                        </div>
                    @endif
                    @if($sm['is_mock_location'])
                        <div class="mt-1 text-[10px] font-semibold text-rose-500">PERINGATAN: Terindikasi Mock GPS</div>
                    @endif
                </div>
                @empty
                <div class="text-center py-8 text-xs text-slate-400">Belum ada data salesman lapangan.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- TAB 2: RIWAYAT KUNJUNGAN & RUTE HARIAN                    -->
    <!-- ========================================================= -->
    <div x-show="activeTab === 'routes'" x-cloak class="space-y-5">
        <form method="GET" action="{{ route('crm.sales-tracking.index') }}"
              class="rounded-[16px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 flex flex-wrap items-end gap-3 shadow-sm">
            <input type="hidden" name="tab" value="routes">
            <div>
                <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Pilih Salesman</label>
                <select name="sales_user_id" class="px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                    @foreach($salesTeam as $u)
                        <option value="{{ $u->id }}" {{ $selectedSalesId === $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Tanggal Rute</label>
                <input type="date" name="date" value="{{ $date }}" class="px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
            </div>
            <button type="submit" class="px-4 py-2 rounded-[10px] text-[12px] font-semibold bg-[#0284c7] hover:bg-[#0369a1] text-white transition cursor-pointer">
                Tampilkan Rute
            </button>
            <div class="ml-auto flex items-center gap-4 text-[12px]">
                <div>Jarak Tempuh: <span class="font-bold text-[#0284c7]">{{ $dailyRoute['total_distance_km'] }} km</span></div>
                <div>Kunjungan: <span class="font-bold text-emerald-500">{{ $dailyRoute['total_visits'] }}</span></div>
                <div>Durasi Klien: <span class="font-bold text-indigo-500">{{ $dailyRoute['total_duration_minutes'] }} mnt</span></div>
            </div>
        </form>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            <div class="lg:col-span-7 rounded-[16px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 overflow-hidden shadow-sm">
                <div class="px-4 py-3 border-b border-black/5 dark:border-white/10 text-[13px] font-semibold text-slate-900 dark:text-white">
                    Peta Jejak Rute Harian ({{ $dailyRoute['user']['name'] ?? '-' }} &bull; {{ $date }})
                </div>
                <div id="dailyRouteMap" class="w-full h-[420px] bg-slate-900"></div>
            </div>

            <div class="lg:col-span-5 rounded-[16px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 shadow-sm max-h-[475px] overflow-y-auto">
                <h3 class="text-[14px] font-bold text-slate-900 dark:text-white mb-3">Timeline Perjalanan &amp; Kunjungan</h3>
                <div class="space-y-3">
                    @forelse($dailyRoute['waypoints'] as $idx => $wp)
                    <div class="flex items-start gap-3 pb-3 border-b border-black/5 dark:border-white/5 last:border-0">
                        <div class="w-6 h-6 rounded-full bg-[#0284c7]/15 text-[#0284c7] text-[11px] font-bold flex items-center justify-center shrink-0">
                            {{ $idx + 1 }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[12px] font-semibold text-slate-900 dark:text-white truncate">{{ $wp['label'] }}</span>
                                <span class="text-[11px] font-mono text-slate-400">{{ $wp['time'] }}</span>
                            </div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                {{ $wp['type'] }} @if($wp['detail']) &bull; {{ $wp['detail'] }} @endif
                            </div>
                        </div>
                    </div>
                    @empty
                    <div class="text-center py-10 text-xs text-slate-400">Belum ada jejak koordinat atau kunjungan pada tanggal ini.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- TAB 3: TARGET & PENCAPAIAN PER SALESMAN                   -->
    <!-- ========================================================= -->
    <div x-show="activeTab === 'targets'" x-cloak class="space-y-5">
        <div class="rounded-[16px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 flex flex-wrap items-end justify-between gap-3 shadow-sm">
            <form method="GET" action="{{ route('crm.sales-tracking.index') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="targets">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Bulan</label>
                    <select name="month" class="px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                        @for($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" {{ $month === $m ? 'selected' : '' }}>{{ \Carbon\Carbon::create()->month($m)->translatedFormat('F') }}</option>
                        @endfor
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Tahun</label>
                    <input type="number" name="year" value="{{ $year }}" min="2024" max="2035" class="w-24 px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                </div>
                <button type="submit" class="px-4 py-2 rounded-[10px] text-[12px] font-semibold bg-[#0284c7] hover:bg-[#0369a1] text-white transition cursor-pointer">
                    Terapkan Periode
                </button>
            </form>

            @can('crm.manage')
            <button type="button" @click="openTargetModal(null)"
                    class="px-4 py-2 rounded-[10px] text-[12px] font-semibold bg-emerald-600 hover:bg-emerald-500 text-white transition flex items-center gap-1.5 cursor-pointer">
                <i data-lucide="plus-circle" class="w-3.5 h-3.5"></i>
                <span>Atur Target Salesman</span>
            </button>
            @endcan
        </div>

        <!-- Chart + Table -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            <div class="lg:col-span-5 rounded-[16px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 shadow-sm">
                <h3 class="text-[14px] font-bold text-slate-900 dark:text-white mb-3">Grafik Target vs Realisasi Omzet</h3>
                <div class="h-[290px]">
                    <canvas id="targetAchievementChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-7 rounded-[16px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 overflow-hidden shadow-sm">
                <div class="px-4 py-3 border-b border-black/5 dark:border-white/10 text-[14px] font-bold text-slate-900 dark:text-white">
                    Leaderboard Pencapaian Salesman
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-[12px]">
                        <thead class="bg-slate-50 dark:bg-white/5 text-slate-500 dark:text-slate-400">
                            <tr>
                                <th class="px-4 py-3">Salesman</th>
                                <th class="px-4 py-3">Target / Realisasi Omzet</th>
                                <th class="px-4 py-3">Kunjungan</th>
                                <th class="px-4 py-3">Deals</th>
                                <th class="px-4 py-3">Konversi</th>
                                @can('crm.manage')
                                <th class="px-4 py-3 text-right">Aksi</th>
                                @endcan
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-black/5 dark:divide-white/5">
                            @forelse($targetsData as $row)
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.03]">
                                <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ $row['name'] }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900 dark:text-white">
                                        Rp {{ number_format($row['actual_revenue_idr'], 0, ',', '.') }}
                                        <span class="text-[11px] font-normal text-slate-400">/ Rp {{ number_format($row['target_revenue_idr'], 0, ',', '.') }}</span>
                                    </div>
                                    <div class="w-full h-1.5 bg-slate-200 dark:bg-white/10 rounded-full mt-1 overflow-hidden">
                                        <div class="h-full bg-[#0284c7] rounded-full" style="width: {{ min(100, $row['revenue_pct']) }}%"></div>
                                    </div>
                                    <div class="text-[10px] text-slate-400 mt-0.5">{{ $row['revenue_pct'] }}% tercapai</div>
                                </td>
                                <td class="px-4 py-3">{{ $row['actual_visits'] }} / {{ $row['target_visits'] }}</td>
                                <td class="px-4 py-3">{{ $row['actual_deals'] }} / {{ $row['target_deals'] }}</td>
                                <td class="px-4 py-3 font-semibold text-emerald-600 dark:text-emerald-400">{{ $row['conversion_rate'] }}%</td>
                                @can('crm.manage')
                                <td class="px-4 py-3 text-right">
                                    <button type="button" @click='openTargetModal(@json($row))'
                                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 hover:bg-slate-200 cursor-pointer">
                                        Edit Target
                                    </button>
                                </td>
                                @endcan
                            </tr>
                            @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada data salesman.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- TAB 4: LAPORAN AKTIVITAS TIM LAPANGAN                     -->
    <!-- ========================================================= -->
    <div x-show="activeTab === 'reports'" x-cloak class="space-y-5">
        <div class="rounded-[16px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 p-4 flex flex-wrap items-end justify-between gap-3 shadow-sm">
            <form method="GET" action="{{ route('crm.sales-tracking.index') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="reports">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Dari Tanggal</label>
                    <input type="date" name="start_date" value="{{ $startDate }}" class="px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Sampai Tanggal</label>
                    <input type="date" name="end_date" value="{{ $endDate }}" class="px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Salesman</label>
                    <select name="report_sales_id" class="px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                        <option value="">Semua Tim Lapangan</option>
                        @foreach($salesTeam as $u)
                            <option value="{{ $u->id }}" {{ request('report_sales_id') === $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="px-4 py-2 rounded-[10px] text-[12px] font-semibold bg-[#0284c7] hover:bg-[#0369a1] text-white transition cursor-pointer">
                    Filter Laporan
                </button>
            </form>

            <a href="{{ route('crm.sales-tracking.reports.export', ['start_date' => $startDate, 'end_date' => $endDate, 'report_sales_id' => request('report_sales_id')]) }}"
               class="px-4 py-2 rounded-[10px] text-[12px] font-semibold bg-emerald-600 hover:bg-emerald-500 text-white transition flex items-center gap-1.5">
                <i data-lucide="download" class="w-3.5 h-3.5"></i>
                <span>Ekspor CSV / Excel</span>
            </a>
        </div>

        <div class="rounded-[16px] bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[12px]">
                    <thead class="bg-slate-50 dark:bg-white/5 text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="px-4 py-3">Salesman</th>
                            <th class="px-4 py-3">Tim &amp; Mode</th>
                            <th class="px-4 py-3">Hadir (Lapangan)</th>
                            <th class="px-4 py-3">Total Kunjungan</th>
                            <th class="px-4 py-3">Selesai</th>
                            <th class="px-4 py-3">Luar Radius</th>
                            <th class="px-4 py-3">Deal Closed</th>
                            <th class="px-4 py-3">Nilai Deal</th>
                            <th class="px-4 py-3">Rata2 Durasi</th>
                            <th class="px-4 py-3">Konversi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/5 dark:divide-white/5">
                        @forelse($activityReport as $rep)
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.03]">
                            <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ $rep['name'] }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-[11px] font-medium">{{ $rep['team'] }} / {{ $rep['work_mode'] }}</span>
                            </td>
                            <td class="px-4 py-3">{{ $rep['attendance_days'] }} hr ({{ $rep['field_attendance_days'] }} lap)</td>
                            <td class="px-4 py-3 font-semibold">{{ $rep['total_visits'] }}</td>
                            <td class="px-4 py-3">{{ $rep['completed_visits'] }}</td>
                            <td class="px-4 py-3 {{ $rep['out_of_radius_visits'] > 0 ? 'text-amber-500 font-semibold' : '' }}">{{ $rep['out_of_radius_visits'] }}</td>
                            <td class="px-4 py-3 font-semibold text-emerald-600 dark:text-emerald-400">{{ $rep['deals_closed'] }}</td>
                            <td class="px-4 py-3 font-semibold">Rp {{ number_format($rep['deal_value_idr'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3">{{ $rep['avg_duration_minutes'] }} mnt</td>
                            <td class="px-4 py-3 font-semibold">{{ $rep['conversion_rate'] }}%</td>
                        </tr>
                        @empty
                        <tr><td colspan="10" class="px-4 py-8 text-center text-slate-400">Tidak ada data aktivitas pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Set Target Salesman -->
    <div x-show="showTargetModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
        <div class="w-full max-w-md rounded-[18px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 p-6 shadow-2xl">
            <h3 class="text-base font-bold text-slate-900 dark:text-white mb-4">Atur Target Bulanan Salesman</h3>
            <form method="POST" action="{{ route('crm.sales-tracking.targets.store') }}" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Salesman</label>
                    <select name="sales_user_id" x-model="targetForm.sales_user_id" required class="w-full px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                        @foreach($salesTeam as $u)
                            <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Bulan</label>
                        <input type="number" name="period_month" x-model="targetForm.period_month" min="1" max="12" required class="w-full px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Tahun</label>
                        <input type="number" name="period_year" x-model="targetForm.period_year" min="2024" max="2035" required class="w-full px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Target Omzet (IDR)</label>
                    <input type="number" name="target_revenue_idr" x-model="targetForm.target_revenue_idr" min="0" required class="w-full px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Target Visit</label>
                        <input type="number" name="target_visits" x-model="targetForm.target_visits" min="0" required class="w-full px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Target Deal</label>
                        <input type="number" name="target_deals" x-model="targetForm.target_deals" min="0" required class="w-full px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Klien Baru</label>
                        <input type="number" name="target_new_clients" x-model="targetForm.target_new_clients" min="0" class="w-full px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Catatan</label>
                    <textarea name="notes" x-model="targetForm.notes" rows="2" class="w-full px-3 py-2 rounded-[10px] text-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 text-slate-900 dark:text-white"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showTargetModal = false" class="px-4 py-2 rounded-[10px] text-[12px] font-semibold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300 cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-[10px] text-[12px] font-semibold bg-[#0284c7] text-white cursor-pointer">Simpan Target</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const defaultCenter = [-6.1754, 106.8272]; // Jakarta default
    const initialSalesmen = @json($liveSalesmen->values());
    const routeWaypoints = @json($dailyRoute['waypoints']->values());
    const clientsData = @json($clients);
    const targetsChartData = @json($targetsData->values());

    // 1. Live Radar Map
    if (document.getElementById('liveRadarMap')) {
        window.liveMap = L.map('liveRadarMap').setView(defaultCenter, 11);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap'
        }).addTo(window.liveMap);

        window.liveMarkersLayer = L.layerGroup().addTo(window.liveMap);

        // Gambar geofence klien (200m)
        clientsData.forEach(c => {
            if (c.latitude && c.longitude) {
                L.circle([c.latitude, c.longitude], {
                    radius: 200,
                    color: '#10b981',
                    fillColor: '#10b981',
                    fillOpacity: 0.08,
                    weight: 1
                }).bindPopup(`<b>Klien:</b> ${c.name}`).addTo(window.liveMap);
            }
        });

        window.renderLiveMarkers = function (salesmen) {
            window.liveMarkersLayer.clearLayers();
            const bounds = [];
            salesmen.forEach(sm => {
                if (sm.latitude && sm.longitude) {
                    const color = sm.status === 'AT_CLIENT' ? '#10b981' : (sm.status === 'ACTIVE' ? '#0284c7' : '#64748b');
                    const marker = L.circleMarker([sm.latitude, sm.longitude], {
                        radius: 9,
                        color: '#ffffff',
                        weight: 2,
                        fillColor: color,
                        fillOpacity: 0.95
                    });
                    marker.bindPopup(`
                        <div class="text-xs">
                            <div class="font-bold">${sm.name}</div>
                            <div>Status: <b>${sm.status}</b></div>
                            <div>Update: ${sm.last_seen_human}</div>
                            ${sm.active_client ? `<div>Klien: ${sm.active_client}</div>` : ''}
                            ${sm.battery_level ? `<div>Baterai: ${sm.battery_level}%</div>` : ''}
                        </div>
                    `);
                    marker.addTo(window.liveMarkersLayer);
                    bounds.push([sm.latitude, sm.longitude]);
                }
            });
            if (bounds.length > 0) {
                window.liveMap.fitBounds(bounds, { padding: [40, 40], maxZoom: 14 });
            }
        };

        window.renderLiveMarkers(initialSalesmen);

        window.focusSalesmanOnMap = function (lat, lng) {
            if (lat && lng && window.liveMap) {
                window.liveMap.setView([lat, lng], 15, { animate: true });
            }
        };

        window.refreshLiveRadar = function () {
            fetch('{{ route('crm.sales-tracking.live-data') }}?date={{ $date }}')
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        window.renderLiveMarkers(res.salesmen);
                        document.getElementById('liveLastUpdated').textContent = 'Update: ' + res.updated_at;
                    }
                }).catch(() => {});
        };

        setInterval(window.refreshLiveRadar, 30000);
    }

    // 2. Daily Route Map
    if (document.getElementById('dailyRouteMap')) {
        window.routeMap = L.map('dailyRouteMap').setView(defaultCenter, 12);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap'
        }).addTo(window.routeMap);

        const latlngs = [];
        routeWaypoints.forEach((wp, idx) => {
            if (wp.lat && wp.lng) {
                latlngs.push([wp.lat, wp.lng]);
                L.circleMarker([wp.lat, wp.lng], {
                    radius: 7,
                    color: '#fff',
                    weight: 2,
                    fillColor: wp.type.includes('VISIT') ? '#10b981' : '#0284c7',
                    fillOpacity: 1
                }).bindPopup(`<b>#${idx + 1} ${wp.label}</b><br>${wp.time}`).addTo(window.routeMap);
            }
        });

        if (latlngs.length > 1) {
            L.polyline(latlngs, { color: '#0284c7', weight: 3.5, opacity: 0.85, dashArray: '6, 6' }).addTo(window.routeMap);
        }
        if (latlngs.length > 0) {
            window.routeMap.fitBounds(latlngs, { padding: [40, 40], maxZoom: 15 });
        }
    }

    // 3. Target vs Achievement Chart
    const chartCanvas = document.getElementById('targetAchievementChart');
    if (chartCanvas && typeof Chart !== 'undefined') {
        new Chart(chartCanvas, {
            type: 'bar',
            data: {
                labels: targetsChartData.map(r => r.name),
                datasets: [
                    {
                        label: 'Target (Juta Rp)',
                        data: targetsChartData.map(r => Math.round(r.target_revenue_idr / 1000000)),
                        backgroundColor: 'rgba(148, 163, 184, 0.45)',
                        borderRadius: 6
                    },
                    {
                        label: 'Realisasi (Juta Rp)',
                        data: targetsChartData.map(r => Math.round(r.actual_revenue_idr / 1000000)),
                        backgroundColor: 'rgba(2, 132, 199, 0.85)',
                        borderRadius: 6
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }
});

// Kirim Ping Lokasi Saya (Real-time Geolocation)
function sendMyLocationPing() {
    if (!navigator.geolocation) {
        if (window.showWarning) window.showWarning('Browser Anda tidak mendukung Geolocation.');
        return;
    }
    const btn = document.getElementById('btnPingLocation');
    btn.disabled = true;
    navigator.geolocation.getCurrentPosition(async function (pos) {
        let batteryLevel = null;
        if (navigator.getBattery) {
            try {
                const bat = await navigator.getBattery();
                batteryLevel = Math.round(bat.level * 100);
            } catch (e) {}
        }
        fetch('{{ route('crm.sales-tracking.ping') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                latitude: pos.coords.latitude,
                longitude: pos.coords.longitude,
                accuracy_m: Math.round(pos.coords.accuracy || 0),
                speed_kmh: pos.coords.speed ? Number((pos.coords.speed * 3.6).toFixed(2)) : null,
                heading: pos.coords.heading ? Math.round(pos.coords.heading) : null,
                battery_level: batteryLevel,
                activity_type: 'MOVING'
            })
        })
        .then(r => r.json())
        .then(res => {
            btn.disabled = false;
            if (res.success && window.refreshLiveRadar) {
                window.refreshLiveRadar();
            }
        })
        .catch(() => { btn.disabled = false; });
    }, function () {
        btn.disabled = false;
        if (window.showWarning) window.showWarning('Gagal mendapatkan koordinat GPS. Pastikan izin lokasi aktif.');
    }, { enableHighAccuracy: true, timeout: 10000 });
}
</script>
@endpush
@endsection
