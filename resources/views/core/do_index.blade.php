@extends('layouts.app')

@section('title', 'Delivery Order (DO) Management')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Delivery Order (DO)"
        subtitle="Kelola email permintaan DO pelayaran, jadwal ETA, bundel dokumen PDF, dan pengajuan pembayaran."
        badge="DO Release & Free Time"
        badge-tone="amber"
        :breadcrumbs="[
            ['label' => 'Operasional'],
            ['label' => 'Delivery Order (DO)'],
        ]"
    >
        <x-slot name="actions">
            <x-contextual-email-trigger account-code="do" linked-module="do" linkable-type="App\Models\Shipment" label="Email Center DO" />
            <x-action-menu label="Lainnya" size="md" :width="235">
                @can('document.view')
                <a href="{{ route('core.document.index') }}" class="action-menu-item">
                    <i data-lucide="layers" class="w-4 h-4 text-slate-500 shrink-0"></i>
                    <span>Shipment Orders</span>
                </a>
                @endcan
                <a href="{{ route('reports.workflow-kpi.index') }}" class="action-menu-item">
                    <i data-lucide="bar-chart-3" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                    <span>Operational KPI &amp; SLA</span>
                </a>
                @can('crm.view')
                <a href="{{ route('crm.index') }}" class="action-menu-item">
                    <i data-lucide="building-2" class="w-4 h-4 text-emerald-500 shrink-0"></i>
                    <span>Daftar Customer &amp; KYC</span>
                </a>
                @endcan
            </x-action-menu>
        </x-slot>
    </x-module-header>

    {{-- Unified Seamless Metric Strip DO --}}
    @php
        $doKpiTotal = (int) ($doSummary['total_active'] ?? $shipments->total());
        $doKpiPending = (int) ($doSummary['pending_count'] ?? 0);
        $doKpiReleased = (int) ($doSummary['released_count'] ?? 0);
        $doKpiSpjm = (int) ($doSummary['spjm_count'] ?? 0);
        $doKpiAlert = (int) ($doSummary['alert_count'] ?? 0);
    @endphp
    <section aria-label="Ringkasan antrian DO"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-[12px]">
            <a href="{{ route('core.do.index') }}"
               class="p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block">
                <div class="text-slate-500 dark:text-slate-400 font-medium">Total Antrian DO Aktif</div>
                <div class="mt-1 text-[24px] font-semibold text-slate-900 dark:text-white font-mono tabular-nums tracking-tight">{{ number_format($doKpiTotal) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 truncate">Semua proyek PIB &amp; PEB berjalan</div>
            </a>
            <a href="{{ route('core.do.index', array_merge(request()->except('status_do', 'page'), ['status_do' => 'REQUESTED'])) }}"
               class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block {{ request('status_do') === 'REQUESTED' ? 'bg-amber-500/[0.06]' : '' }}">
                <div class="text-slate-500 dark:text-slate-400 font-medium">Dalam Proses Penebusan</div>
                <div class="mt-1 text-[24px] font-semibold font-mono tabular-nums tracking-tight {{ $doKpiPending > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($doKpiPending) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 truncate">Menunggu email, bayar, atau rilis DO</div>
            </a>
            <a href="{{ route('core.do.index', array_merge(request()->except('status_do', 'page'), ['status_do' => 'RELEASED'])) }}"
               class="p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block {{ request('status_do') === 'RELEASED' ? 'bg-emerald-500/[0.06]' : '' }}">
                <div class="text-slate-500 dark:text-slate-400 font-medium">DO Released (Valid)</div>
                <div class="mt-1 text-[24px] font-semibold font-mono tabular-nums tracking-tight {{ $doKpiReleased > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($doKpiReleased) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 truncate">DO resmi terbit &amp; siap pengeluaran</div>
            </a>
            <a href="{{ route('core.do.index', array_merge(request()->except('status_do', 'page'), ['status_do' => 'SPJM'])) }}"
               class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block {{ request('status_do') === 'SPJM' ? 'bg-rose-500/[0.06]' : '' }}">
                <div class="text-slate-500 dark:text-slate-400 font-medium">Valid Alert &amp; SPJM</div>
                <div class="mt-1 flex items-baseline gap-2">
                    <span class="text-[24px] font-semibold font-mono tabular-nums tracking-tight {{ $doKpiAlert > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($doKpiAlert) }}</span>
                    <span class="text-[11px] font-mono tabular-nums {{ $doKpiSpjm > 0 ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-500 dark:text-slate-400' }}">SPJM: {{ $doKpiSpjm }}</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 truncate">Alert &le; 3h &amp; Jalur Merah</div>
            </a>
        </div>
    </section>

    {{-- Peringatan Operasional Free Time & SPJM --}}
    <div class="rounded-xl bg-amber-500/[0.07] dark:bg-amber-950/25 border-l-2 border-amber-500 px-4 py-2.5 text-[12.5px] text-amber-900 dark:text-amber-200 flex items-start gap-2.5">
        <i data-lucide="alert-triangle" aria-hidden="true" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5"></i>
        <p class="leading-snug">
            <strong class="font-semibold">Monitoring Free Time &amp; SPJM:</strong> Kontainer wajib ditebus sebelum masa free time habis; untuk status SPJM / Jalur Merah, terbitkan Surat Tugas SPJM bagi tim lapangan.
        </p>
    </div>

    {{-- Monitoring Masa Berlaku Valid DO (Single Surface, Tanpa Card Nesting) --}}
    @php
        $summaryExpired = (int) ($validDoSummary['expired_count'] ?? 0);
        $summaryCritical = (int) ($validDoSummary['critical_count'] ?? 0);
        $summaryWarning = (int) ($validDoSummary['warning_count'] ?? 0);
        $summaryMissing = (int) ($validDoSummary['missing_date_count'] ?? 0);
        $hasValidDoAlert = ($summaryExpired + $summaryCritical + $summaryWarning + $summaryMissing) > 0;
        $activeValidStatus = request('valid_do_status');
    @endphp
    <section aria-labelledby="valid-do-monitoring-heading" class="rounded-2xl bg-white dark:bg-[#1C1C1E] border {{ $hasValidDoAlert ? 'border-rose-200/90 dark:border-rose-900/50' : 'border-black/[0.06] dark:border-white/[0.08]' }} overflow-hidden">
        <div class="p-4 sm:px-5 sm:py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex items-start gap-3 min-w-0">
                <div class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0 {{ $hasValidDoAlert ? 'bg-rose-500/10 text-rose-600 dark:text-rose-400' : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' }}">
                    <i data-lucide="{{ $hasValidDoAlert ? 'alarm-clock' : 'shield-check' }}" aria-hidden="true" class="w-4 h-4"></i>
                </div>
                <div class="min-w-0">
                    <h2 id="valid-do-monitoring-heading" class="text-[14px] font-semibold text-slate-900 dark:text-white leading-snug">
                        Monitoring Masa Berlaku Valid DO &amp; Persiapan Perpanjangan DO
                    </h2>
                    <p class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5 leading-snug">
                        Catat tanggal Valid DO saat unggah berkas agar perpanjangan diajukan sebelum masa berlaku habis.
                    </p>
                </div>
            </div>

            {{-- Filter Pills --}}
            <div class="flex items-center gap-2 overflow-x-auto snap-x pb-1 lg:pb-0 text-[12px] font-medium tabular-nums shrink-0">
                <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'expired'])) }}"
                   class="snap-start inline-flex items-center gap-1.5 min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] {{ $activeValidStatus === 'expired' ? 'bg-rose-600 text-white border-rose-600 font-semibold' : ($summaryExpired > 0 ? 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-100 dark:bg-rose-950/40 dark:text-rose-200 dark:border-rose-800/60' : 'bg-black/[0.02] text-slate-600 border-black/[0.08] hover:bg-black/[0.05] dark:bg-white/[0.04] dark:text-slate-300 dark:border-white/10') }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeValidStatus === 'expired' ? 'bg-white' : ($summaryExpired > 0 ? 'bg-rose-500' : 'bg-slate-400') }}" aria-hidden="true"></span>
                    <span>Expired: {{ $summaryExpired }}</span>
                </a>
                <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'expiring'])) }}"
                   class="snap-start inline-flex items-center gap-1.5 min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] {{ $activeValidStatus === 'expiring' ? 'bg-amber-600 text-white border-amber-600 font-semibold' : ($summaryCritical > 0 ? 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-100 dark:bg-rose-950/40 dark:text-rose-200 dark:border-rose-800/60' : ($summaryWarning > 0 ? 'bg-amber-50 text-amber-900 border-amber-200 hover:bg-amber-100 dark:bg-amber-950/40 dark:text-amber-200 dark:border-amber-800/60' : 'bg-black/[0.02] text-slate-600 border-black/[0.08] hover:bg-black/[0.05] dark:bg-white/[0.04] dark:text-slate-300 dark:border-white/10')) }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeValidStatus === 'expiring' ? 'bg-white' : ($summaryCritical > 0 ? 'bg-rose-500' : ($summaryWarning > 0 ? 'bg-amber-500' : 'bg-slate-400')) }}" aria-hidden="true"></span>
                    <span>Alert &le; H-5: {{ $summaryCritical + $summaryWarning }} (Merah H-2: {{ $summaryCritical }} &bull; Kuning: {{ $summaryWarning }})</span>
                </a>
                @if($summaryMissing > 0)
                    <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'missing_date'])) }}"
                       class="snap-start inline-flex items-center gap-1.5 min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] {{ $activeValidStatus === 'missing_date' ? 'bg-indigo-600 text-white border-indigo-600 font-semibold' : 'bg-indigo-50 text-indigo-800 border-indigo-200 hover:bg-indigo-100 dark:bg-indigo-950/40 dark:text-indigo-200 dark:border-indigo-800/60' }}">
                        <span>Tanpa Tgl Valid: {{ $summaryMissing }}</span>
                    </a>
                @endif
                @if($activeValidStatus)
                    <a href="{{ route('core.do.index', request()->except('valid_do_status', 'page')) }}"
                       class="snap-start inline-flex items-center gap-1 min-h-[44px] sm:min-h-[34px] px-2.5 py-1.5 rounded-xl text-slate-600 dark:text-slate-300 hover:bg-black/[0.04] dark:hover:bg-white/[0.08] transition-colors whitespace-nowrap shrink-0">
                        <i data-lucide="x" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Reset</span>
                    </a>
                @endif
            </div>
        </div>

        @if(($expiringDoAlerts ?? collect())->isNotEmpty())
            <div class="border-t border-black/[0.06] dark:border-white/[0.08] divide-y divide-black/[0.06] dark:divide-white/[0.08]">
                @foreach($expiringDoAlerts as $alertShp)
                    @php
                        $isPastAlert = $alertShp->do_expired_at->isPast();
                        $hoursLeft = (int) now()->diffInHours($alertShp->do_expired_at, false);
                        $alertRecipient = $alertShp->do_email_recipient ?? ($alertShp->shippingVendor?->pic_email ?? $alertShp->shippingVendor?->email ?? '');
                        $alertExtPayload = [
                            'id' => (string) $alertShp->id,
                            'project_no' => (string) ($alertShp->project_no ?? '-'),
                            'bl' => (string) ($alertShp->nomor_bl_awb ?? '-'),
                            'nomor_do' => (string) ($alertShp->nomor_do ?? $alertShp->do_number ?? ''),
                            'current_expired' => $alertShp->do_expired_at->format('d/m/Y'),
                            'default_next_expired' => $alertShp->do_expired_at->copy()->addDays(5)->format('Y-m-d'),
                            'recipient' => (string) $alertRecipient,
                            'vendor_name' => (string) ($alertShp->shippingVendor?->name ?? 'Pelayaran'),
                            'client_name' => (string) ($alertShp->client?->nama_perusahaan ?? $alertShp->client?->name ?? 'Customer'),
                            'extensions' => ($alertShp->doExtensions ?? collect())->sortBy('extension_no')->map(fn ($ext) => [
                                'id' => (string) $ext->id,
                                'no' => (int) $ext->extension_no,
                                'status' => (string) $ext->status,
                                'requested_expired' => $ext->requested_expired_at ? $ext->requested_expired_at->format('Y-m-d') : '',
                                'requested_display' => $ext->requested_expired_at ? $ext->requested_expired_at->format('d/m/Y') : '-',
                                'approved_expired' => $ext->approved_expired_at ? $ext->approved_expired_at->format('Y-m-d') : '',
                                'approved_display' => $ext->approved_expired_at ? $ext->approved_expired_at->format('d/m/Y') : '-',
                                'reason' => (string) ($ext->reason ?? ''),
                                'valid_do_uploaded' => !empty($ext->valid_do_file_path),
                            ])->values()->all(),
                        ];
                        $alertExtPayloadJson = htmlspecialchars(json_encode($alertExtPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    @endphp
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 px-4 sm:px-5 py-3 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors">
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex items-center gap-2 flex-wrap">
                                <a href="{{ route('core.document.show', $alertShp->id) }}" class="font-mono font-semibold text-[13px] text-[#0284c7] dark:text-[#38bdf8] hover:underline tabular-nums">{{ $alertShp->project_no }}</a>
                                @php $isCriticalH2 = $isPastAlert || $hoursLeft <= 48; @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold tabular-nums {{ $isCriticalH2 ? 'bg-rose-500/12 text-rose-700 dark:text-rose-300' : 'bg-amber-500/12 text-amber-800 dark:text-amber-300' }}">
                                    {{ $isPastAlert ? 'EXPIRED (MERAH)' : ($hoursLeft <= 48 ? "KRITIS H-2 ({$hoursLeft}j)" : 'ALERT H-' . max(3, (int) ceil($hoursLeft / 24))) }}
                                </span>
                            </div>
                            <div class="text-[12px] text-slate-600 dark:text-slate-300 truncate">
                                {{ $alertShp->client?->nama_perusahaan ?? $alertShp->client?->name ?? 'Customer' }} &bull; Valid DO s/d <strong class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">{{ $alertShp->do_expired_at->format('d/m/Y') }}</strong>
                            </div>
                        </div>
                        <button type="button"
                                data-do-extension="{!! $alertExtPayloadJson !!}"
                                onclick="openDoExtensionModalFromBtn(this)"
                                class="btn-apple-tinted !min-h-[36px] !px-3 !text-[12px] shrink-0 whitespace-nowrap cursor-pointer">
                            <i data-lucide="calendar-plus" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Perpanjang DO</span>
                        </button>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    @include('core.partials._eta_alert_panel', [
        'routeName' => 'core.do.index',
        'moduleLabel' => 'Tim DO',
        'etaAlertSummary' => $etaAlertSummary ?? [],
        'etaAlertShipments' => $etaAlertShipments ?? collect(),
    ])

    {{-- Antrian Shipment Tim DO --}}
    @php
        $activeDoWorkStatus = strtoupper((string) request('work_status', ''));
        $doCounts = $doWorkStatusCounts ?? [
            'all' => $doKpiTotal,
            'draft' => (int) ($doSummary['draft_count'] ?? 0),
            'proses' => (int) ($doSummary['proses_count'] ?? 0),
            'selesai' => (int) ($doSummary['selesai_count'] ?? 0),
        ];
        $doAdvancedFilterKeys = [
            'filter_project', 'filter_client', 'jenis', 'vendor_id', 'filter_vessel_email',
            'eta_from', 'eta_to', 'status_do', 'filter_nomor_do', 'valid_do_status',
            'filter_do_docs', 'filter_payment_status',
        ];
        $doActiveAdvCount = collect($doAdvancedFilterKeys)->filter(fn ($k) => request()->filled($k))->count();
        $hasDoAnyFilter = collect(array_merge(
            ['search', 'q', 'work_status', 'eta_alert'],
            $doAdvancedFilterKeys
        ))->contains(fn ($k) => request()->filled($k));
        $doCurrentPerPage = (int) request('per_page', 10);
        $canManageDoDates = auth()->user()?->hasAnyPermission(['do.process', 'do.manage', 'do.release']);
    @endphp
    <div x-data="{ filtersOpen: {{ $doActiveAdvCount > 0 ? 'true' : 'false' }} }"
         class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden flex flex-col">
        {{-- Header & Toolbar Seamless --}}
        <div class="p-4 sm:px-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0">
                <h2 class="font-semibold text-[15px] text-slate-900 dark:text-white truncate">Antrian Shipment Tim DO</h2>
                <span class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-white/[0.06] text-[11px] text-slate-600 dark:text-slate-300 font-mono tabular-nums shrink-0">{{ number_format($shipments->total()) }} Data</span>
            </div>
            <form id="do-filter-form" method="GET" action="{{ route('core.do.index') }}" class="flex flex-wrap items-center gap-2 text-[12px]">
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
                           aria-label="Cari DO, nomor AJU, atau klien"
                           value="{{ request('search', request('q')) }}"
                           placeholder="Cari proyek, B/L, DO, pelayaran, klien..."
                           class="w-full min-h-[40px] sm:min-h-[36px] pl-8 pr-3 py-1.5 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <button type="button"
                        @click="filtersOpen = !filtersOpen"
                        :aria-expanded="filtersOpen.toString()"
                        class="inline-flex items-center gap-1.5 min-h-[40px] sm:min-h-[36px] px-3 rounded-xl border text-[12px] font-medium transition-colors cursor-pointer whitespace-nowrap {{ $doActiveAdvCount > 0 ? 'bg-[#0284c7]/10 border-[#0284c7]/30 text-[#0284c7] dark:text-[#38bdf8]' : 'bg-slate-50 dark:bg-[#2C2C2E] border-black/10 dark:border-white/15 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/[0.08]' }}">
                    <i data-lucide="sliders-horizontal" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Filter</span>
                    @if($doActiveAdvCount > 0)
                        <span class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-[#0284c7] text-white font-mono text-[10px] font-bold tabular-nums">{{ $doActiveAdvCount }}</span>
                    @endif
                </button>
                <select name="per_page" aria-label="Baris per halaman" onchange="this.form.submit()" class="min-h-[40px] sm:min-h-[36px] px-2.5 py-1.5 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] font-mono tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    @foreach([10, 25, 50, 100] as $pp)
                        <option value="{{ $pp }}" {{ $doCurrentPerPage === $pp ? 'selected' : '' }}>{{ $pp }} / hal</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-apple-tinted !min-h-[36px] !px-3 !text-[12px] cursor-pointer">
                    <i data-lucide="search" aria-hidden="true" class="w-3.5 h-3.5"></i>
                    <span>Cari</span>
                </button>
                @if($hasDoAnyFilter)
                    <a href="{{ route('core.do.index') }}" class="inline-flex items-center gap-1 min-h-[36px] px-2.5 rounded-xl text-[12px] font-medium text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/[0.08] transition-colors whitespace-nowrap">
                        <i data-lucide="rotate-ccw" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Reset</span>
                    </a>
                @endif
            </form>
        </div>

        {{-- Segmented Tab Status Pekerjaan DO --}}
        <div class="px-4 sm:px-5 py-2.5 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-3">
            <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar text-[12px] font-semibold">
                <a href="{{ route('core.do.index', request()->except('work_status', 'page')) }}"
                   class="inline-flex items-center gap-1.5 min-h-[36px] sm:min-h-[32px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeDoWorkStatus === '' ? 'bg-[#0284c7] text-white border-[#0284c7]' : 'bg-black/[0.02] dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 border-black/[0.08] dark:border-white/12 hover:bg-black/[0.05] dark:hover:bg-white/10' }}">
                    <span>Semua</span>
                    <span class="font-mono tabular-nums text-[11px] {{ $activeDoWorkStatus === '' ? 'text-white/90' : 'text-slate-500 dark:text-slate-400' }}">{{ number_format((int) ($doCounts['all'] ?? 0)) }}</span>
                </a>
                <a href="{{ route('core.do.index', array_merge(request()->except('work_status', 'page'), ['work_status' => 'DRAFT'])) }}"
                   class="inline-flex items-center gap-1.5 min-h-[36px] sm:min-h-[32px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeDoWorkStatus === 'DRAFT' ? 'bg-slate-800 dark:bg-slate-100 text-white dark:text-slate-900 border-slate-800 dark:border-slate-100' : 'bg-black/[0.02] dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 border-black/[0.08] dark:border-white/12 hover:bg-black/[0.05] dark:hover:bg-white/10' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeDoWorkStatus === 'DRAFT' ? 'bg-slate-300 dark:bg-slate-600' : 'bg-slate-400' }}"></span>
                    <span>Draft</span>
                    <span class="font-mono tabular-nums text-[11px] {{ $activeDoWorkStatus === 'DRAFT' ? 'opacity-80' : 'text-slate-500 dark:text-slate-400' }}">{{ number_format((int) ($doCounts['draft'] ?? 0)) }}</span>
                </a>
                <a href="{{ route('core.do.index', array_merge(request()->except('work_status', 'page'), ['work_status' => 'PROSES'])) }}"
                   class="inline-flex items-center gap-1.5 min-h-[36px] sm:min-h-[32px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeDoWorkStatus === 'PROSES' ? 'bg-amber-600 text-white border-amber-600' : 'bg-black/[0.02] dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 border-black/[0.08] dark:border-white/12 hover:bg-amber-50 dark:hover:bg-amber-950/30' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeDoWorkStatus === 'PROSES' ? 'bg-white' : 'bg-amber-500' }}"></span>
                    <span>Di Proses</span>
                    <span class="font-mono tabular-nums text-[11px] {{ $activeDoWorkStatus === 'PROSES' ? 'text-white/90' : 'text-amber-700 dark:text-amber-300' }}">{{ number_format((int) ($doCounts['proses'] ?? 0)) }}</span>
                </a>
                <a href="{{ route('core.do.index', array_merge(request()->except('work_status', 'page'), ['work_status' => 'SELESAI'])) }}"
                   class="inline-flex items-center gap-1.5 min-h-[36px] sm:min-h-[32px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeDoWorkStatus === 'SELESAI' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-black/[0.02] dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 border-black/[0.08] dark:border-white/12 hover:bg-emerald-50 dark:hover:bg-emerald-950/30' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeDoWorkStatus === 'SELESAI' ? 'bg-white' : 'bg-emerald-500' }}"></span>
                    <span>Selesai</span>
                    <span class="font-mono tabular-nums text-[11px] {{ $activeDoWorkStatus === 'SELESAI' ? 'text-white/90' : 'text-emerald-700 dark:text-emerald-300' }}">{{ number_format((int) ($doCounts['selesai'] ?? 0)) }}</span>
                </a>
            </div>
        </div>

        {{-- Collapsible Filter Lanjutan Panel (Seamless, Tanpa Tumpuk di Header Tabel) --}}
        <div x-show="filtersOpen"
             x-cloak
             class="px-4 sm:px-5 py-4 bg-slate-50/70 dark:bg-white/[0.02] border-b border-black/[0.06] dark:border-white/[0.08] space-y-3 text-[12px]">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div>
                    <label for="do_filter_project" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Proyek / B/L / Kontainer</label>
                    <input id="do_filter_project" type="text" name="filter_project" form="do-filter-form" value="{{ request('filter_project') }}" placeholder="No. Proyek, B/L, Kontainer..."
                           class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label for="do_filter_client" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Klien / Importir</label>
                    <input id="do_filter_client" type="text" name="filter_client" form="do-filter-form" value="{{ request('filter_client') }}" placeholder="Nama perusahaan..."
                           class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label for="do_filter_jenis" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Jenis Layanan</label>
                    <select id="do_filter_jenis" name="jenis" form="do-filter-form"
                            class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="">PIB &amp; PEB</option>
                        <option value="IMPORT" {{ request('jenis') === 'IMPORT' ? 'selected' : '' }}>BC 2.0 PIB</option>
                        <option value="EXPORT" {{ request('jenis') === 'EXPORT' ? 'selected' : '' }}>BC 3.0 PEB</option>
                    </select>
                </div>
                <div>
                    <label for="do_filter_vendor" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Maskapai / Pelayaran</label>
                    <select id="do_filter_vendor" name="vendor_id" form="do-filter-form"
                            class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="">Semua Pelayaran</option>
                        @foreach($vendors as $v)
                            <option value="{{ $v->id }}" {{ request('vendor_id') == $v->id ? 'selected' : '' }}>{{ $v->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="do_filter_vessel" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Kapal / Email Pelayaran</label>
                    <input id="do_filter_vessel" type="text" name="filter_vessel_email" form="do-filter-form" value="{{ request('filter_vessel_email') }}" placeholder="Nama kapal atau email..."
                           class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Rentang Tanggal ETA</label>
                    <div class="grid grid-cols-2 gap-1.5">
                        <input type="date" name="eta_from" form="do-filter-form" value="{{ request('eta_from') }}" title="ETA Dari" aria-label="ETA Dari"
                               class="w-full h-8 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <input type="date" name="eta_to" form="do-filter-form" value="{{ request('eta_to') }}" title="ETA Sampai" aria-label="ETA Sampai"
                               class="w-full h-8 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                </div>
                <div>
                    <label for="do_filter_status" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Status DO</label>
                    <select id="do_filter_status" name="status_do" form="do-filter-form"
                            class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="">Semua Status DO</option>
                        <option value="PENDING" {{ request('status_do') === 'PENDING' ? 'selected' : '' }}>Menunggu Request DO</option>
                        <option value="REQUESTED" {{ request('status_do') === 'REQUESTED' ? 'selected' : '' }}>DO Processing / Email Terkirim</option>
                        <option value="RELEASED" {{ request('status_do') === 'RELEASED' ? 'selected' : '' }}>DO Released</option>
                        <option value="SPJM" {{ request('status_do') === 'SPJM' ? 'selected' : '' }}>Wajib SPJM / Jalur Merah</option>
                    </select>
                </div>
                <div>
                    <label for="do_filter_nomor_do" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nomor DO</label>
                    <input id="do_filter_nomor_do" type="text" name="filter_nomor_do" form="do-filter-form" value="{{ request('filter_nomor_do') }}" placeholder="Nomor DO pelayaran..."
                           class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label for="do_filter_valid" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Masa Berlaku Valid DO</label>
                    <select id="do_filter_valid" name="valid_do_status" form="do-filter-form"
                            class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="">Semua Masa Berlaku DO</option>
                        <option value="expiring" {{ request('valid_do_status') === 'expiring' ? 'selected' : '' }}>Alert (&le; H-5 / Merah &le; H-2)</option>
                        <option value="expired" {{ request('valid_do_status') === 'expired' ? 'selected' : '' }}>Sudah Expired</option>
                        <option value="missing_date" {{ request('valid_do_status') === 'missing_date' ? 'selected' : '' }}>Rilis Tanpa Tgl Valid</option>
                    </select>
                </div>
                <div>
                    <label for="do_filter_docs" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Berkas DO</label>
                    <select id="do_filter_docs" name="filter_do_docs" form="do-filter-form"
                            class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="">Semua Berkas DO</option>
                        <option value="HAS_DOCS" {{ request('filter_do_docs') === 'HAS_DOCS' ? 'selected' : '' }}>Sudah Ada Berkas</option>
                        <option value="NO_DOCS" {{ request('filter_do_docs') === 'NO_DOCS' ? 'selected' : '' }}>Belum Ada Berkas</option>
                        <option value="INVOICE_DO" {{ request('filter_do_docs') === 'INVOICE_DO' ? 'selected' : '' }}>Invoice DO</option>
                        <option value="VALID_DO" {{ request('filter_do_docs') === 'VALID_DO' ? 'selected' : '' }}>Valid DO Resmi</option>
                        <option value="EXTENSION_INVOICE" {{ request('filter_do_docs') === 'EXTENSION_INVOICE' ? 'selected' : '' }}>Invoice Perpanjangan</option>
                        <option value="EXTENSION_DO" {{ request('filter_do_docs') === 'EXTENSION_DO' ? 'selected' : '' }}>Valid DO Perpanjangan</option>
                        <option value="OTHER" {{ request('filter_do_docs') === 'OTHER' ? 'selected' : '' }}>Dokumen Lainnya</option>
                    </select>
                </div>
                <div>
                    <label for="do_filter_payment" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Status Pembayaran DO</label>
                    <select id="do_filter_payment" name="filter_payment_status" form="do-filter-form"
                            class="w-full h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="">Semua Status Bayar</option>
                        <option value="NONE" {{ request('filter_payment_status') === 'NONE' ? 'selected' : '' }}>Belum Ada Request</option>
                        <option value="HAS_REQUEST" {{ request('filter_payment_status') === 'HAS_REQUEST' ? 'selected' : '' }}>Sudah Req Bayar</option>
                        <option value="PENDING" {{ request('filter_payment_status') === 'PENDING' ? 'selected' : '' }}>Pending Finance</option>
                        <option value="APPROVED" {{ request('filter_payment_status') === 'APPROVED' ? 'selected' : '' }}>Approved Finance</option>
                        <option value="PAID" {{ request('filter_payment_status') === 'PAID' ? 'selected' : '' }}>Sudah Dibayar (PAID)</option>
                        <option value="REJECTED" {{ request('filter_payment_status') === 'REJECTED' ? 'selected' : '' }}>Ditolak Finance</option>
                        <option value="CLIENT_PAY" {{ request('filter_payment_status') === 'CLIENT_PAY' ? 'selected' : '' }}>Dibayar Customer</option>
                    </select>
                </div>
                <div class="flex items-end gap-2">
                    <button type="submit" form="do-filter-form" class="btn-apple-filled !min-h-[32px] !px-3.5 !text-[12px] cursor-pointer whitespace-nowrap">
                        <i data-lucide="filter" aria-hidden="true" class="w-3.5 h-3.5"></i>
                        <span>Terapkan Filter</span>
                    </button>
                    @if($hasDoAnyFilter)
                        <a href="{{ route('core.do.index') }}" class="inline-flex items-center justify-center h-8 px-3 rounded-xl bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-600 dark:text-slate-300 text-[12px] font-medium hover:bg-slate-100 whitespace-nowrap">
                            Reset
                        </a>
                    @endif
                </div>
            </div>
        </div>

        <div class="table-responsive overflow-x-auto flex-1">
            <table class="w-full min-w-[860px] text-left text-[13px]">
                <thead class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400 bg-slate-50/80 dark:bg-white/[0.03] border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Proyek &amp; Klien</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Pelayaran &amp; ETA</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Status DO &amp; Validitas</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Berkas &amp; Bayar</th>
                        <th scope="col" class="py-3 px-4 text-right whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.06] dark:divide-white/[0.06]">
                    @php
                        $companyProfile = \App\Support\CompanyProfile::get();
                        $doCompanyName = $companyProfile['name'] ?? 'PT AGUNG TRANS SOLUSINDO';
                        $doCompanyPhone = $companyProfile['phone'] ?? '+62 21 5299 8000';
                    @endphp
                    @forelse($shipments as $shp)
                        @php
                            $defaultRecipient = $shp->do_email_recipient ?? $shp->shippingVendor?->pic_email ?? $shp->shippingVendor?->email ?? '';
                            $etaInputVal = $shp->eta_date ? $shp->eta_date->format('Y-m-d') : now()->addDays(2)->format('Y-m-d');
                            $isSpjm = (bool) $shp->spjm_received || strtoupper((string) $shp->customs_channel) === 'MERAH';
                            $vesselLabel = trim(($shp->nama_kapal ?? '') . ($shp->voyage_no ? ' / ' . $shp->voyage_no : '')) ?: ($shp->vessel_name ?? '-');
                            $doScheduleLabel = $shp->eta_date
                                ? ('ETA ' . $shp->eta_date->format('d/m/Y'))
                                : ($shp->etd_date ? ('ETD ' . $shp->etd_date->format('d/m/Y')) : 'ETA TBA');
                            $doEmailPayload = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->project_no ?? '-'),
                                'recipient' => (string) $defaultRecipient,
                                'bl' => (string) ($shp->nomor_bl_awb ?? ''),
                                'eta' => (string) $etaInputVal,
                                'eta_display' => $shp->eta_date ? $shp->eta_date->format('d/m/Y') : ($shp->etd_date ? ('ETD ' . $shp->etd_date->format('d/m/Y')) : '-'),
                                'vendor_name' => (string) ($shp->shippingVendor?->name ?? 'Pelayaran'),
                                'vessel' => (string) $vesselLabel,
                                'container' => (string) ($shp->nomor_kontainer ?? '-'),
                                'client_name' => (string) ($shp->client?->nama_perusahaan ?? $shp->client?->name ?? 'Klien'),
                            ];
                            $doEmailPayloadJson = htmlspecialchars(json_encode($doEmailPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

                            $extensionsSummary = ($shp->doExtensions ?? collect())->sortBy('extension_no')->map(fn ($ext) => [
                                'id' => (string) $ext->id,
                                'no' => (int) $ext->extension_no,
                                'status' => (string) $ext->status,
                                'requested_expired' => $ext->requested_expired_at ? $ext->requested_expired_at->format('Y-m-d') : '',
                                'requested_display' => $ext->requested_expired_at ? $ext->requested_expired_at->format('d/m/Y') : '-',
                                'approved_expired' => $ext->approved_expired_at ? $ext->approved_expired_at->format('Y-m-d') : '',
                                'approved_display' => $ext->approved_expired_at ? $ext->approved_expired_at->format('d/m/Y') : '-',
                                'reason' => (string) ($ext->reason ?? ''),
                                'valid_do_uploaded' => !empty($ext->valid_do_file_path),
                            ])->values()->all();

                            $doPaymentPayload = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->project_no ?? '-'),
                                'vendor_name' => (string) ($shp->shippingVendor?->name ?? ''),
                                'client_name' => (string) ($shp->client?->nama_perusahaan ?? $shp->client?->name ?? 'Customer'),
                                'client_email' => (string) ($shp->client?->email ?? ''),
                                'do_expired_input' => $shp->do_expired_at ? $shp->do_expired_at->format('Y-m-d') : '',
                                'do_docs' => $shp->doDocuments->filter(fn ($d) => in_array($d->doc_category, ['INVOICE_DO', 'EXTENSION_INVOICE', null, ''], true))->map(fn ($d) => [
                                    'id' => (string) $d->id,
                                    'label' => trim(($d->doc_category ? '[' . $d->doc_category . '] ' : '') . $d->title),
                                ])->values()->all(),
                                'extensions' => $extensionsSummary,
                            ];
                            $doPaymentPayloadJson = htmlspecialchars(json_encode($doPaymentPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

                            $doExtensionPayload = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->project_no ?? '-'),
                                'bl' => (string) ($shp->nomor_bl_awb ?? '-'),
                                'nomor_do' => (string) ($shp->nomor_do ?? $shp->do_number ?? ''),
                                'current_expired' => $shp->do_expired_at ? $shp->do_expired_at->format('d/m/Y') : 'Belum diset',
                                'default_next_expired' => ($shp->do_expired_at ? $shp->do_expired_at->copy()->addDays(5) : now()->addDays(7))->format('Y-m-d'),
                                'recipient' => (string) $defaultRecipient,
                                'vendor_name' => (string) ($shp->shippingVendor?->name ?? 'Pelayaran'),
                                'client_name' => (string) ($shp->client?->nama_perusahaan ?? $shp->client?->name ?? 'Customer'),
                                'extensions' => $extensionsSummary,
                            ];
                            $doExtensionPayloadJson = htmlspecialchars(json_encode($doExtensionPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

                            $doWorkMeta = $shp->do_work_status_meta;
                            $doEtaInfo = $shp->eta_status_info;
                            $isClosedShipment = in_array($shp->status_tahap, \App\Models\Shipment::DO_FINISHED_STAGES, true) || $shp->closed_at !== null;
                            $doHoursLeft = $shp->do_expired_at ? (int) now()->diffInHours($shp->do_expired_at, false) : null;
                            $doDaysLeft = $shp->do_expired_at ? (int) ceil($doHoursLeft / 24) : null;
                            $isRedDoAlert = $shp->do_expired_at && ($shp->do_expired_at->isPast() || $doHoursLeft <= 48);
                            $isYellowDoAlert = $shp->do_expired_at && !$isRedDoAlert && $doHoursLeft <= 120;
                            $needsExtendAlert = $shp->do_expired_at && !$isClosedShipment && ($isRedDoAlert || $isYellowDoAlert);
                            $doDatesPayloadArr = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->project_no ?? '-'),
                                'nomor_do' => (string) ($shp->nomor_do ?? $shp->do_number ?? ''),
                                'do_requested_at' => $shp->do_requested_at ? $shp->do_requested_at->format('Y-m-d') : '',
                                'do_expired_at' => $shp->do_expired_at ? $shp->do_expired_at->format('Y-m-d') : '',
                            ];
                            $doDatesPayload = htmlspecialchars(json_encode($doDatesPayloadArr, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

                            $isDoReleased = ($shp->status_do === 'DO_RELEASED' || $shp->do_is_released);
                            $isDoProcessing = !$isDoReleased && ($shp->status_tahap === 'DO_PROCESSING' || $shp->do_email_sent_at);
                            $doStatusLabel = $isDoReleased ? 'DO RELEASED' : ($isDoProcessing ? 'DO PROCESSING' : 'ANTRIAN DO');
                            $doExpiryBadge = '';
                            $doExpiryTone = 'neutral';
                            if ($shp->do_expired_at && !$isClosedShipment) {
                                if ($shp->do_expired_at->isPast()) {
                                    $doExpiryBadge = 'EXPIRED';
                                    $doExpiryTone = 'danger';
                                } elseif ($isRedDoAlert) {
                                    $doExpiryBadge = 'H-2 (' . max(0, $doHoursLeft) . 'j lagi)';
                                    $doExpiryTone = 'danger';
                                } elseif ($isYellowDoAlert) {
                                    $doExpiryBadge = 'ALERT (' . max(3, $doDaysLeft) . 'h lagi)';
                                    $doExpiryTone = 'warning';
                                } else {
                                    $doExpiryBadge = 'AMAN (' . $doDaysLeft . 'h lagi)';
                                    $doExpiryTone = 'success';
                                }
                            }

                            $latestPayment = $shp->doPaymentRequests->first();
                            $paymentCount = $shp->doPaymentRequests->count();
                            $doDocsCount = $shp->doDocuments->count();
                            $clientDisplayName = (string) ($shp->client?->nama_perusahaan ?? $shp->client?->name ?? '-');
                            $serviceLabel = $shp->jenis_layanan === 'EKSPORT_BC30' ? 'BC 3.0 PEB' : 'BC 2.0 PIB';

                            $doDetailPayload = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->project_no ?? '-'),
                                'show_url' => route('core.document.show', $shp->id),
                                'service_label' => $serviceLabel,
                                'work_status_label' => (string) ($doWorkMeta['label'] ?? 'Draft'),
                                'work_status_badge' => (string) ($doWorkMeta['badge_class'] ?? ''),
                                'work_status_dot' => (string) ($doWorkMeta['dot_class'] ?? ''),
                                'status_tahap' => (string) ($shp->status_tahap ?? 'DRAFT'),
                                'bl' => (string) ($shp->nomor_bl_awb ?? '-'),
                                'container' => (string) ($shp->nomor_kontainer ?? '-'),
                                'client_name' => $clientDisplayName,
                                'vessel' => (string) $vesselLabel,
                                'vendor_name' => (string) ($shp->shippingVendor?->name ?? ($shp->nama_kapal ?? 'Pelayaran')),
                                'recipient' => (string) $defaultRecipient,
                                'eta_display' => $shp->eta_date?->format('d/m/Y') ?? ($shp->etd_date ? ('ETD ' . $shp->etd_date->format('d/m/Y')) : 'TBA'),
                                'eta_input' => (string) $etaInputVal,
                                'eta_alert_level' => (string) ($doEtaInfo['alert_level'] ?? ''),
                                'eta_h_label' => (string) ($doEtaInfo['h_label'] ?? ''),
                                'todos_url' => route('todos.index', ['division' => 'DO']),
                                'is_released' => (bool) $isDoReleased,
                                'do_status_label' => $doStatusLabel,
                                'nomor_do' => (string) ($shp->nomor_do ?? $shp->do_number ?? ''),
                                'is_spjm' => (bool) $isSpjm,
                                'do_requested_display' => $shp->do_requested_at ? $shp->do_requested_at->format('d/m/Y') : '-',
                                'do_expired_display' => $shp->do_expired_at ? $shp->do_expired_at->format('d/m/Y') : '',
                                'do_expiry_badge' => $doExpiryBadge,
                                'do_expiry_tone' => $doExpiryTone,
                                'is_closed' => (bool) $isClosedShipment,
                                'paid_by_customer_remark' => (bool) $shp->do_paid_by_customer_remark,
                                'can_edit_dates' => (bool) ($canManageDoDates && !$isClosedShipment),
                                'needs_extend_alert' => (bool) $needsExtendAlert,
                                'do_docs_count' => $doDocsCount,
                                'download_all_url' => $doDocsCount > 0 ? route('core.do.download-all-pdf', $shp->id) : '',
                                'do_docs_all' => $shp->doDocuments->map(fn ($d) => [
                                    'id' => (string) $d->id,
                                    'category' => (string) ($d->doc_category ?: 'DO_DOC'),
                                    'title' => (string) ($d->original_filename ?? $d->title ?? 'Dokumen DO'),
                                    'download_url' => route('core.do.documents.download', [$shp->id, $d->id]),
                                ])->values()->all(),
                                'payments' => $shp->doPaymentRequests->map(fn ($dpr) => [
                                    'request_no' => (string) $dpr->request_no,
                                    'option_label' => $dpr->payment_option === 'CLIENT_PAY' ? 'Customer' : 'Finance',
                                    'amount_formatted' => 'Rp ' . number_format((float) ($dpr->amount_idr ?? 0), 0, ',', '.'),
                                    'status' => (string) $dpr->status,
                                    'is_extension' => (bool) $dpr->is_extension,
                                    'invoice_url' => !empty($dpr->invoice_file_path) ? route('finance.do-payments.file', [$dpr->id, 'invoice']) : '',
                                    'proof_url' => !empty($dpr->proof_file_path) ? route('finance.do-payments.file', [$dpr->id, 'proof']) : '',
                                ])->values()->all(),
                                'traffic_expenses' => ($shp->expenseRequests ?? collect())->map(fn ($er) => [
                                    'request_no' => (string) $er->request_no,
                                    'category' => (string) ($er->category ?? 'Operasional'),
                                    'amount_formatted' => 'Rp ' . number_format((float) ($er->amount_idr ?? 0), 0, ',', '.'),
                                    'status' => (string) $er->status,
                                    'proof_url' => !empty($er->payment_proof_path) ? route('finance.expenses.file', [$er->id, 'proof']) : '',
                                ])->values()->all(),
                                'extensions' => $extensionsSummary,
                                'pdf_do_request' => route('pdf.do-request', $shp->id),
                                'pdf_surat_tugas_do' => route('pdf.surat-tugas-do', $shp->id),
                                'pdf_surat_tugas_spjm' => route('pdf.surat-tugas-spjm', $shp->id),
                                'email_payload' => $doEmailPayload,
                                'payment_payload' => $doPaymentPayload,
                                'extension_payload' => $doExtensionPayload,
                                'dates_payload' => $doDatesPayloadArr,
                            ];
                            $doDetailPayloadJson = htmlspecialchars(json_encode($doDetailPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                        @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02] transition-colors align-middle">
                            {{-- Col 1: Proyek & Klien (2 baris ringkas) --}}
                            <td class="py-3 px-4 min-w-[215px]">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <a href="{{ route('core.document.show', $shp->id) }}" class="font-mono font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline tabular-nums">{{ $shp->project_no }}</a>
                                    <span class="text-[11px] font-medium {{ $shp->jenis_layanan === 'EKSPORT_BC30' ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-500 dark:text-slate-400' }}">
                                        {{ $serviceLabel }}
                                    </span>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10.5px] font-semibold {{ $doWorkMeta['badge_class'] }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $doWorkMeta['dot_class'] }}"></span>
                                        <span>{{ $doWorkMeta['label'] }}</span>
                                    </span>
                                </div>
                                <div class="text-[12px] text-slate-600 dark:text-slate-300 mt-0.5 flex items-center gap-1.5 min-w-0">
                                    <span class="truncate max-w-[175px]" title="{{ $clientDisplayName }}">{{ $clientDisplayName }}</span>
                                    <span class="text-slate-300 dark:text-slate-600" aria-hidden="true">&middot;</span>
                                    <span class="font-mono text-[11.5px] text-slate-500 dark:text-slate-400 truncate tabular-nums">BL: {{ $shp->nomor_bl_awb ?? '-' }}</span>
                                </div>
                            </td>

                            {{-- Col 2: Pelayaran & ETA (2 baris ringkas) --}}
                            <td class="py-3 px-4 min-w-[195px]">
                                <div class="font-medium text-slate-900 dark:text-white truncate max-w-[220px]" title="{{ $shp->shippingVendor?->name ?? ($shp->nama_kapal ?? 'Pelayaran') }}">
                                    {{ $shp->shippingVendor?->name ?? ($shp->nama_kapal ?? 'Pelayaran') }}
                                </div>
                                <div class="text-[12px] mt-0.5 flex items-center gap-1.5 flex-wrap">
                                    @if($shp->shippingVendor?->name && $vesselLabel !== '-')
                                        <span class="text-slate-500 dark:text-slate-400 truncate max-w-[140px]" title="{{ $vesselLabel }}">{{ $vesselLabel }}</span>
                                        <span class="text-slate-300 dark:text-slate-600" aria-hidden="true">&middot;</span>
                                    @endif
                                    <span class="font-mono text-slate-600 dark:text-slate-300 tabular-nums"><span id="do_row_eta_{{ $shp->id }}">{{ $doScheduleLabel }}</span></span>
                                    @if(($doEtaInfo['alert_level'] ?? '') === 'HIGH')
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200 text-[10.5px] font-semibold tabular-nums">
                                            HIGH &bull; {{ $doEtaInfo['h_label'] }}
                                        </span>
                                    @elseif(($doEtaInfo['alert_level'] ?? '') === 'MEDIUM')
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200 text-[10.5px] font-semibold tabular-nums">
                                            MED &bull; {{ $doEtaInfo['h_label'] }}
                                        </span>
                                    @endif
                                </div>
                            </td>

                            {{-- Col 3: Status DO & Validitas (2 baris ringkas) --}}
                            <td class="py-3 px-4 min-w-[215px]">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    @if($isDoReleased)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800/60">
                                            <i data-lucide="check" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                            <span>DO RELEASED</span>
                                        </span>
                                    @elseif($isDoProcessing)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/60">
                                            DO PROCESSING
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-700 dark:bg-white/[0.08] dark:text-slate-200">
                                            ANTRIAN DO
                                        </span>
                                    @endif

                                    @if($isSpjm)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200">
                                            WAJIB SPJM
                                        </span>
                                    @endif

                                    @if(($shp->doExtensions ?? collect())->isNotEmpty())
                                        @php $latestExt = $shp->doExtensions->sortByDesc('extension_no')->first(); @endphp
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10.5px] font-mono font-semibold bg-amber-500/12 text-amber-800 dark:text-amber-300 tabular-nums">
                                            Extend #{{ $latestExt->extension_no }}: {{ $latestExt->status }}
                                        </span>
                                    @endif
                                </div>

                                @if($shp->do_expired_at)
                                    <div class="mt-0.5 flex items-center gap-1.5 flex-wrap text-[11px] font-mono tabular-nums">
                                        <span class="{{ $isRedDoAlert ? 'text-rose-700 dark:text-rose-400 font-semibold' : ($isYellowDoAlert ? 'text-amber-800 dark:text-amber-300 font-semibold' : 'text-emerald-700 dark:text-emerald-400 font-semibold') }}">
                                            Valid DO s/d {{ $shp->do_expired_at->format('d/m/Y') }}
                                        </span>
                                        @if($doExpiryBadge !== '')
                                            <span class="px-1.5 py-0.5 rounded text-[10.5px] font-semibold {{ $doExpiryTone === 'danger' ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200' : ($doExpiryTone === 'warning' ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200') }}">
                                                {{ $doExpiryBadge }}
                                            </span>
                                        @endif
                                    </div>
                                @elseif($isDoReleased && !$isClosedShipment)
                                    <div class="mt-0.5 text-[11px] font-medium text-indigo-700 dark:text-indigo-300">Tgl Valid DO belum diisi</div>
                                @elseif($isDoReleased && ($shp->nomor_do || $shp->do_number))
                                    <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums">No: {{ $shp->nomor_do ?? $shp->do_number }}</div>
                                @else
                                    <div class="mt-0.5 text-[11px] text-slate-400 dark:text-slate-500 font-mono">{{ $shp->status_tahap ?? 'DRAFT' }}</div>
                                @endif
                            </td>

                            {{-- Col 4: Berkas & Bayar (2 baris ringkas) --}}
                            <td class="py-3 px-4 min-w-[165px]">
                                <div class="text-[12px] text-slate-700 dark:text-slate-200 font-mono tabular-nums flex items-center gap-1.5">
                                    <i data-lucide="file-text" aria-hidden="true" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                    <span>{{ $doDocsCount }} Berkas DO</span>
                                </div>
                                @php
                                    $latestDoProof = $shp->doPaymentRequests->first(fn ($dpr) => !empty($dpr->proof_file_path));
                                    $latestTrafficProof = ($shp->expenseRequests ?? collect())->first(fn ($er) => !empty($er->payment_proof_path));
                                @endphp
                                @if($latestPayment)
                                    <div class="mt-0.5 text-[11px] font-mono tabular-nums text-slate-500 dark:text-slate-400 truncate max-w-[190px]">
                                        {{ $latestPayment->payment_option === 'CLIENT_PAY' ? 'Customer' : 'Finance' }} &middot;
                                        <strong class="font-semibold text-slate-800 dark:text-slate-200">{{ $latestPayment->status }}</strong>
                                        @if($paymentCount > 1)
                                            <span class="text-slate-400">+{{ $paymentCount - 1 }}</span>
                                        @endif
                                    </div>
                                @else
                                    <div class="mt-0.5 text-[11px] text-slate-400 dark:text-slate-500">Belum ada req bayar</div>
                                @endif
                                @if($latestDoProof || $latestTrafficProof)
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        @if($latestDoProof)
                                            <a href="{{ route('finance.do-payments.file', [$latestDoProof->id, 'proof']) }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300 font-mono text-[10.5px] font-semibold hover:underline">
                                                Bukti DO ↓
                                            </a>
                                        @endif
                                        @if($latestTrafficProof)
                                            <a href="{{ route('finance.expenses.file', [$latestTrafficProof->id, 'proof']) }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-1.5 py-0.5 rounded bg-sky-100 text-[#0284c7] dark:bg-sky-950/50 dark:text-sky-300 font-mono text-[10.5px] font-semibold hover:underline">
                                                Bukti Traffic ↓
                                            </a>
                                        @endif
                                    </div>
                                @endif
                            </td>

                            {{-- Col 5: Aksi (Detail + 1 Primary + Contextual Menu) --}}
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            data-do-detail="{!! $doDetailPayloadJson !!}"
                                            onclick="openDoDetailModalFromBtn(this)"
                                            class="btn-apple-gray !h-8 !px-2.5 !text-[12px] whitespace-nowrap cursor-pointer">
                                        <i data-lucide="eye" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                        <span>Detail</span>
                                    </button>

                                    @canany(['do.process', 'do.release', 'do.manage'])
                                    @if($needsExtendAlert)
                                        <button type="button"
                                                data-do-extension="{!! $doExtensionPayloadJson !!}"
                                                onclick="openDoExtensionModalFromBtn(this)"
                                                class="btn-apple-tinted !h-8 !px-2.5 !text-[12px] !bg-amber-500/15 !text-amber-800 dark:!text-amber-300 whitespace-nowrap cursor-pointer">
                                            <i data-lucide="calendar-plus" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Perpanjang DO</span>
                                        </button>
                                    @elseif(!$isDoReleased)
                                        <button type="button"
                                                onclick="openReleaseModal('{{ $shp->id }}', '{{ $shp->project_no }}', '{{ addslashes($shp->nomor_bl_awb ?: '-') }}')"
                                                class="btn-apple-filled !h-8 !px-3 !text-[12px] whitespace-nowrap cursor-pointer">
                                            <i data-lucide="check-circle" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Rilis DO</span>
                                        </button>
                                    @else
                                        <button type="button"
                                                data-do-email="{!! $doEmailPayloadJson !!}"
                                                onclick="openDoEmailModalFromBtn(this)"
                                                class="btn-apple-tinted !h-8 !px-2.5 !text-[12px] whitespace-nowrap cursor-pointer">
                                            <i data-lucide="mail" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Email DO</span>
                                        </button>
                                    @endif
                                    @endcanany

                                    <x-action-menu :width="252" title="Opsi Dokumen DO">
                                        <button type="button"
                                                data-do-detail="{!! $doDetailPayloadJson !!}"
                                                onclick="openDoDetailModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="eye" aria-hidden="true" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                                            <span>Lihat Detail Lengkap</span>
                                        </button>
                                        @canany(['do.process', 'do.release', 'do.manage'])
                                        @if(!$isDoReleased || $needsExtendAlert)
                                            <button type="button"
                                                    data-do-email="{!! $doEmailPayloadJson !!}"
                                                    onclick="openDoEmailModalFromBtn(this)"
                                                    @click="open = false"
                                                    class="action-menu-item text-[#0284c7] dark:text-[#38bdf8]">
                                                <i data-lucide="mail" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Email Request DO</span>
                                            </button>
                                        @endif
                                        <button type="button"
                                                onclick="openEtaModal('{{ $shp->id }}', '{{ $etaInputVal }}', '{{ $shp->project_no }}')"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="clock" aria-hidden="true" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                                            <span>Edit ETA</span>
                                        </button>
                                        <button type="button"
                                                onclick="quickSyncDoEta('{{ $shp->id }}', this)"
                                                @click="open = false"
                                                class="action-menu-item text-[#0284c7] dark:text-[#38bdf8]">
                                            <i data-lucide="radar" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Sync API ETA</span>
                                        </button>
                                        @if($canManageDoDates && !$isClosedShipment)
                                            <button type="button"
                                                    data-do-dates="{!! $doDatesPayload !!}"
                                                    onclick="openDoDatesModalFromBtn(this)"
                                                    @click="open = false"
                                                    class="action-menu-item">
                                                <i data-lucide="calendar" aria-hidden="true" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                                                <span>Input / Edit Tgl DO</span>
                                            </button>
                                        @endif
                                        <button type="button"
                                                data-do-docs="{!! $doPaymentPayloadJson !!}"
                                                onclick="openDoDocsModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="upload" aria-hidden="true" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                                            <span>Upload Inv / Valid DO</span>
                                        </button>
                                        <button type="button"
                                                data-do-payment="{!! $doPaymentPayloadJson !!}"
                                                onclick="openDoPaymentModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="wallet" aria-hidden="true" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                                            <span>Req Bayar DO</span>
                                        </button>
                                        @if(!$needsExtendAlert)
                                            <button type="button"
                                                    data-do-extension="{!! $doExtensionPayloadJson !!}"
                                                    onclick="openDoExtensionModalFromBtn(this)"
                                                    @click="open = false"
                                                    class="action-menu-item text-amber-700 dark:text-amber-400">
                                                <i data-lucide="calendar-plus" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Perpanjang DO</span>
                                            </button>
                                        @endif
                                        @endcanany

                                        <div class="action-menu-divider"></div>

                                        @if($doDocsCount > 0)
                                            <a href="{{ route('core.do.download-all-pdf', $shp->id) }}" class="action-menu-item text-[#0284c7] dark:text-[#38bdf8]">
                                                <i data-lucide="file-archive" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Download All (1 PDF)</span>
                                            </a>
                                        @endif
                                        <a href="{{ route('pdf.do-request', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="file-text" aria-hidden="true" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                                            <span>Surat DO</span>
                                        </a>
                                        <a href="{{ route('pdf.surat-tugas-do', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="file-check" aria-hidden="true" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                                            <span>Surat Tugas DO</span>
                                        </a>
                                        <a href="{{ route('pdf.surat-tugas-spjm', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item {{ $isSpjm ? '!text-rose-700 dark:!text-rose-400 font-semibold' : '' }}">
                                            <i data-lucide="shield-alert" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Surat Tugas SPJM</span>
                                        </a>
                                    </x-action-menu>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-12 text-center text-black/40 dark:text-white/40 text-[13px]">
                                <i data-lucide="clipboard-check" class="w-8 h-8 mx-auto mb-2 opacity-50"></i>
                                <p class="font-medium">Belum Ada Antrian Shipment Tim DO</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-black/5 dark:border-white/5">{{ $shipments->links() }}</div>
    </div>
</div>

<!-- Modal 1: Double Konfirmasi Rilis DO (Tanpa Form Input) -->
<div id="modal-release-do" role="dialog" aria-modal="true" aria-labelledby="modal-release-do-title" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6">
    <div onclick="closeDoModal('modal-release-do')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog w-full max-w-2xl max-h-[92vh] overflow-y-auto rounded-2xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-6 py-4">
            <div class="w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <i data-lucide="check-circle" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-release-do-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">Konfirmasi Rilis Delivery Order (DO)</h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400">Verifikasi dua tahap untuk mengesahkan status DO menjadi Rilis.</p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-release-do')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>
        <div class="flex-1 w-full px-5 sm:px-6 py-6">
            <form id="form-release-do" action="" method="POST" class="w-full space-y-5">
                @csrf
                <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <div>
                        <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">No. Proyek</div>
                        <div id="release_do_proj" class="font-mono font-bold text-[15px] text-slate-900 dark:text-white">-</div>
                    </div>
                    <div class="text-right">
                        <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">No. B/L</div>
                        <div id="release_do_bl" class="font-mono font-semibold text-[13px] text-slate-700 dark:text-slate-200">-</div>
                    </div>
                </div>

                <!-- Langkah 1: Konfirmasi Awal + Input Tanggal & No. DO -->
                <div id="release_do_step1" class="rounded-xl border border-emerald-200 dark:border-emerald-800/60 bg-emerald-500/[0.05] p-4 sm:p-5 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-8 h-8 rounded-full bg-emerald-100 dark:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 font-bold text-xs flex items-center justify-center shrink-0">1/2</div>
                        <div class="space-y-1">
                            <div class="text-[14px] font-semibold text-slate-900 dark:text-white">Konfirmasi Rilis DO (Tahap 1 dari 2)</div>
                            <p class="text-[12.5px] text-slate-600 dark:text-slate-300 leading-relaxed">
                                Isi/periksa Nomor DO, Tanggal Rilis DO, dan Masa Berlaku Valid DO di bawah ini (opsional bila sudah diisi sebelumnya).
                            </p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-1">
                        <div>
                            <label for="release_do_number" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor DO</label>
                            <input type="text" id="release_do_number" name="do_number" placeholder="Opsional"
                                   class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                        </div>
                        <div>
                            <label for="release_do_date" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal DO</label>
                            <input type="date" id="release_do_date" name="do_requested_at" value="{{ now()->format('Y-m-d') }}"
                                   class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                        </div>
                        <div>
                            <label for="release_do_expired" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Valid DO s/d</label>
                            <input type="date" id="release_do_expired" name="do_expired_at"
                                   class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-emerald-200/70 dark:border-emerald-800/40">
                        <button type="button" onclick="closeDoModal('modal-release-do')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                        <button type="button" onclick="goReleaseDoStep2()" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                            <span>Lanjutkan Konfirmasi (1/2)</span>
                            <i data-lucide="arrow-right" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                        </button>
                    </div>
                </div>

                <!-- Langkah 2: Double Konfirmasi Akhir -->
                <div id="release_do_step2" class="hidden rounded-2xl border border-amber-300 dark:border-amber-700/70 bg-amber-50/70 dark:bg-amber-950/30 p-5 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-8 h-8 rounded-full bg-amber-200 dark:bg-amber-900/70 text-amber-800 dark:text-amber-200 font-bold text-xs flex items-center justify-center shrink-0">2/2</div>
                        <div class="space-y-1">
                            <div class="text-[14px] font-semibold text-amber-900 dark:text-amber-200">Konfirmasi Akhir Rilis DO (Tahap 2 dari 2)</div>
                            <p class="text-[12.5px] text-amber-900/85 dark:text-amber-100/90 leading-relaxed">
                                Konfirmasi ulang: Tindakan ini akan langsung menandai status DO proyek
                                <strong id="release_do_proj_step2" class="font-mono">-</strong>
                                sebagai <strong>DO RELEASED</strong> dan mencatat penyelesaian KPI DO. Lanjutkan rilis sekarang?
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-amber-200/80 dark:border-amber-800/50">
                        <button type="button" onclick="backReleaseDoStep1()" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">
                            <i data-lucide="arrow-left" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                            <span>Kembali</span>
                        </button>
                        @canany(['do.process', 'do.release', 'do.manage'])
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                            <i data-lucide="check-circle" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                            <span>Ya, Rilis DO Sekarang</span>
                        </button>
                        @endcanany
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 2: Email DO (Real Email Client: Header, Body, Footer, Multi-CC & Attachments + Live Preview) -->
<div id="modal-do-email" role="dialog" aria-modal="true" aria-labelledby="modal-do-email-title" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6">
    <div onclick="closeDoModal('modal-do-email')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-xl w-full max-w-6xl max-h-[92vh] overflow-y-auto rounded-2xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
            <div class="max-w-7xl mx-auto w-full flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38bdf8] flex items-center justify-center shrink-0">
                        <i data-lucide="mail" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 id="modal-do-email-title" class="text-[16px] font-semibold text-slate-900 dark:text-white">Komposer Email Permintaan DO Pelayaran</h3>
                            <span id="do_email_project_label" class="px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38bdf8] tabular-nums">-</span>
                        </div>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                            Pengirim: <span class="font-mono font-medium text-slate-700 dark:text-slate-200">{{ $doAccount?->email_address ?? 'do@system (Email Divisi DO)' }}</span>
                            &middot; Format email asli dengan Header, Body, Footer, Multi-CC, dan Lampiran File
                        </p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-do-email')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>

        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <form id="form-do-email" action="" method="POST" enctype="multipart/form-data" class="max-w-7xl mx-auto w-full grid grid-cols-1 xl:grid-cols-12 gap-6">
                @csrf
                <input type="hidden" name="cc_finance" value="0">
                <input type="hidden" id="do_email_cc_hidden" name="cc_emails" value="">

                <!-- Kolom Kiri: Editor Email Asli -->
                <div class="xl:col-span-7 min-w-0 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="do_email_recipient" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Kepada (To) *</label>
                            <input type="email" id="do_email_recipient" name="recipient_email" required oninput="refreshDoEmailPreview()" placeholder="import.doc@pelayaran.com"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_email_bcc" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">BCC (Opsional, pisah koma)</label>
                            <input type="text" id="do_email_bcc" name="bcc_emails" oninput="refreshDoEmailPreview()" placeholder="arsip@agungtranssolusindo.co.id"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                            <label for="do_cc_input" class="font-semibold text-[12px] text-slate-800 dark:text-slate-200">CC ke Beberapa Email (Multi-CC)</label>
                            @if(!empty($financeEmail))
                                <button type="button" id="do_cc_finance_quick_btn" onclick="addDoCcEmail(@js($financeEmail))"
                                        class="text-[11px] font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline cursor-pointer hidden">
                                    + CC Finance ({{ $financeEmail }})
                                </button>
                            @endif
                        </div>
                        <div class="rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] p-2 space-y-2 focus-within:ring-2 focus-within:ring-[#0284c7]">
                            <div id="do_cc_chips" class="flex flex-wrap gap-1.5 empty:hidden"></div>
                            <div class="flex items-center gap-2">
                                <input type="text" id="do_cc_input"
                                       placeholder="Ketik atau tempel beberapa email CC (pisah koma, spasi, titik koma, atau Enter)..."
                                       class="flex-1 min-w-0 bg-transparent text-[12px] font-mono text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none px-1.5 py-1">
                                <button type="button" onclick="addDoCcFromInput()" class="btn-apple-gray !min-h-[32px] !px-2.5 !text-[11px] shrink-0 whitespace-nowrap cursor-pointer">
                                    + Tambah CC
                                </button>
                            </div>
                        </div>
                        <p id="do_cc_error" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                    </div>

                    <div>
                        <label for="do_email_subject" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Subjek Email *</label>
                        <input type="text" id="do_email_subject" name="email_subject" required oninput="refreshDoEmailPreview()"
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>

                    <div>
                        <label for="do_email_header" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Header Email (Kop / Banner Pembuka Atas)</label>
                        <textarea id="do_email_header" name="email_header" rows="2" oninput="refreshDoEmailPreview()"
                                  class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] leading-relaxed focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailHeaderDefault ?? '' }}</textarea>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                            <label for="do_email_body" class="font-semibold text-[12px] text-slate-800 dark:text-slate-200">Body / Isi Email (Rich Text Editor) *</label>
                            <div class="flex items-center gap-3">
                                <button type="button" id="do_wysiwyg_source_btn" onclick="toggleDoWysiwygSource()" class="text-[11px] font-semibold text-slate-600 dark:text-slate-300 hover:text-[#0284c7] cursor-pointer">
                                    Edit HTML
                                </button>
                                <button type="button" onclick="resetDoEmailTemplate()" class="text-[11px] font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline cursor-pointer">
                                    Reset ke Template Default
                                </button>
                            </div>
                        </div>
                        <div class="rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] overflow-hidden focus-within:ring-2 focus-within:ring-[#0284c7]">
                            <div class="flex flex-wrap items-center gap-1 p-1.5 border-b border-black/[0.06] dark:border-white/[0.08] bg-slate-50 dark:bg-white/[0.03] text-xs">
                                @foreach([
                                    ['cmd' => 'bold', 'label' => 'B', 'title' => 'Tebal', 'cls' => 'font-bold'],
                                    ['cmd' => 'italic', 'label' => 'I', 'title' => 'Miring', 'cls' => 'italic'],
                                    ['cmd' => 'underline', 'label' => 'U', 'title' => 'Garis Bawah', 'cls' => 'underline'],
                                    ['cmd' => 'insertUnorderedList', 'label' => '• List', 'title' => 'Bullet List', 'cls' => ''],
                                    ['cmd' => 'insertOrderedList', 'label' => '1. List', 'title' => 'Numbered List', 'cls' => ''],
                                    ['cmd' => 'createLink', 'label' => 'Link', 'title' => 'Sisipkan Tautan', 'cls' => 'text-[#0284c7]'],
                                    ['cmd' => 'removeFormat', 'label' => 'Clear', 'title' => 'Hapus Format', 'cls' => 'text-slate-500'],
                                ] as $tb)
                                    <button type="button"
                                            data-do-wysiwyg-cmd="{{ $tb['cmd'] }}"
                                            onclick="execDoWysiwyg('{{ $tb['cmd'] }}')"
                                            title="{{ $tb['title'] }}"
                                            class="px-2 py-1 rounded hover:bg-black/[0.06] dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 cursor-pointer {{ $tb['cls'] }}">
                                        {{ $tb['label'] }}
                                    </button>
                                @endforeach
                            </div>
                            <div id="do_email_wysiwyg"
                                 contenteditable="true"
                                 oninput="syncDoWysiwygToTextarea()"
                                 onblur="syncDoWysiwygToTextarea()"
                                 class="min-h-[200px] max-h-[340px] overflow-y-auto px-3 py-2.5 text-[12px] leading-relaxed text-slate-900 dark:text-white focus:outline-none"></div>
                            <textarea id="do_email_body" name="email_body" rows="9" oninput="syncDoTextareaToWysiwyg(); refreshDoEmailPreview()"
                                      class="hidden w-full px-3 py-2.5 bg-transparent text-slate-900 dark:text-white text-[12px] leading-relaxed font-mono focus:outline-none"></textarea>
                        </div>
                        <p id="do_body_error" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                    </div>

                    <div>
                        <label for="do_email_footer" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Footer Email (Signature &amp; Kontak Resmi)</label>
                        <textarea id="do_email_footer" name="email_footer" rows="3" oninput="refreshDoEmailPreview()"
                                  class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] leading-relaxed focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailFooterDefault ?? '' }}</textarea>
                    </div>

                    <div class="rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.08] dark:border-white/[0.1] p-4 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label for="do_email_attachments" class="font-semibold text-[12px] text-slate-800 dark:text-slate-200 flex items-center gap-1.5">
                                <i data-lucide="paperclip" aria-hidden="true" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                                <span>Attachment File Email (Multi-File)</span>
                            </label>
                            <label class="inline-flex items-center gap-2 text-[12px] font-medium text-slate-700 dark:text-slate-200 cursor-pointer">
                                <input type="hidden" name="attach_do_letter" value="0">
                                <input type="checkbox" id="do_email_attach_pdf" name="attach_do_letter" value="1" onchange="refreshDoEmailPreview()" class="rounded border-slate-300 text-[#0284c7] focus:ring-[#0284c7]">
                                <span>Lampirkan PDF Surat Permohonan Rilis DO</span>
                            </label>
                        </div>
                        <input type="file" id="do_email_attachments" name="attachments[]" multiple onchange="renderDoAttachmentList('do_email_attachments', 'do_email_att_list'); refreshDoEmailPreview();"
                               class="w-full text-[12px] text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                        <div id="do_email_att_list" class="flex flex-wrap gap-1.5 empty:hidden"></div>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="button" onclick="closeDoModal('modal-do-email')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                            <i data-lucide="send" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                            <span>Kirim Email DO</span>
                        </button>
                    </div>
                </div>

                <!-- Kolom Kanan: Live Preview Email Seperti Email Asli -->
                <div class="xl:col-span-5 min-w-0">
                    <div class="sticky top-24 rounded-2xl border border-black/[0.08] dark:border-white/[0.1] bg-slate-50/70 dark:bg-[#141416] overflow-hidden">
                        <div class="px-4 py-3 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-800 dark:text-white flex items-center gap-1.5">
                                <i data-lucide="eye" aria-hidden="true" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                                <span>Pratinjau Email Asli</span>
                            </span>
                            <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400">SMTP Ready</span>
                        </div>
                        <div class="p-4 space-y-2 text-xs border-b border-black/[0.05] dark:border-white/[0.06] bg-white/80 dark:bg-white/[0.02]">
                            <div class="flex gap-2"><span class="w-16 text-slate-500 shrink-0">From:</span><span class="font-mono font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $doAccount?->email_address ?? 'do@agungtranssolusindo.co.id' }}</span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-500 shrink-0">To:</span><span id="do_prev_to" class="font-mono font-semibold text-[#0284c7] dark:text-[#38bdf8] break-all">-</span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-500 shrink-0">CC:</span><span id="do_prev_cc" class="font-mono text-slate-700 dark:text-slate-300 break-all">-</span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-500 shrink-0">Subjek:</span><span id="do_prev_subject" class="font-semibold text-slate-900 dark:text-white break-words">-</span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-500 shrink-0">Lampiran:</span><span id="do_prev_attachments" class="font-mono text-emerald-700 dark:text-emerald-300 break-words">-</span></div>
                        </div>
                        <div class="p-4">
                            <iframe id="do_prev_iframe" sandbox="" title="Pratinjau Rich HTML Email DO" class="w-full h-[340px] rounded-xl bg-white border border-black/[0.08] dark:border-white/[0.1]"></iframe>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 3: Edit / Sync API ETA (Tim DO) -->
<div id="modal-do-eta" role="dialog" aria-modal="true" aria-labelledby="modal-do-eta-title" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6">
    <div onclick="closeDoModal('modal-do-eta')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-lg w-full max-w-3xl max-h-[92vh] overflow-y-auto rounded-2xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-6 py-4">
            <div class="max-w-3xl mx-auto w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] dark:text-[#38bdf8] flex items-center justify-center shrink-0">
                        <i data-lucide="clock" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-do-eta-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">
                            Update ETA Kedatangan &middot; <span id="do_eta_proj_label" class="font-mono text-[#0284c7] dark:text-[#38bdf8]">-</span>
                        </h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400">Perbarui jadwal ETA kapal secara manual atau sinkronkan langsung dari Sistem API ETA.</p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-do-eta')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>
        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <div class="max-w-3xl mx-auto w-full space-y-5">
                <!-- Sync Otomatis dari Sistem API ETA -->
                <div class="rounded-2xl border border-sky-200 dark:border-sky-800/60 bg-sky-50/70 dark:bg-sky-950/25 p-4 flex flex-wrap items-center justify-between gap-3">
                    <div class="space-y-0.5 min-w-0 flex-1">
                        <div class="text-xs font-semibold text-sky-900 dark:text-sky-200 flex items-center gap-1.5">
                            <i data-lucide="radar" aria-hidden="true" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                            <span>Sinkronisasi Sistem API ETA (Live Radar Pelayaran / Penerbangan)</span>
                        </div>
                        <p class="text-[11.5px] text-sky-800/80 dark:text-sky-300/85">Tarik estimasi waktu tiba &amp; sandar kapal terbaru secara otomatis tanpa input manual.</p>
                    </div>
                    <button type="button" id="btn_do_sync_eta_modal" onclick="syncDoEtaInModal()"
                            class="btn-apple-tinted !min-h-[38px] !px-4 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                        <i data-lucide="refresh-cw" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Sync API ETA Sekarang</span>
                    </button>
                </div>

                <div id="do_eta_api_status" class="hidden rounded-xl border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/30 p-3.5 text-xs text-emerald-900 dark:text-emerald-200 space-y-1"></div>

                <form id="form-do-eta" action="" method="POST" class="space-y-5">
                    @csrf
                    <div>
                        <label for="do_only_eta" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Tanggal ETA (Manual / Hasil Sync) *</label>
                        <input type="date" id="do_only_eta" name="eta_date" required
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                    <div>
                        <label for="do_only_eta_notes" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Catatan Perubahan</label>
                        <input id="do_only_eta_notes" type="text" name="notes" placeholder="Alasan perubahan estimasi sandar kapal"
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="button" onclick="closeDoModal('modal-do-eta')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">Simpan ETA Manual</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal 4: Upload Fleksibel Dokumen DO -->
<div id="modal-do-docs" role="dialog" aria-modal="true" aria-labelledby="modal-do-docs-title" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6">
    <div onclick="closeDoModal('modal-do-docs')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-lg w-full max-w-3xl max-h-[92vh] overflow-y-auto rounded-2xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-6 py-4">
            <div class="max-w-3xl mx-auto w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] dark:text-[#38bdf8] flex items-center justify-center shrink-0">
                        <i data-lucide="upload" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-do-docs-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">
                            Upload Berkas DO Fleksibel (<span id="do_docs_proj" class="font-mono"></span>)
                        </h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400">Simpan Invoice DO, Valid DO Resmi, atau dokumen perpanjangan DO per kategori.</p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-do-docs')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>
        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <form id="form-do-docs" action="" method="POST" enctype="multipart/form-data" class="max-w-3xl mx-auto w-full space-y-5">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="do_docs_category" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Kategori Dokumen DO *</label>
                        <select id="do_docs_category" name="doc_category" onchange="toggleDoDocsCategoryFields()"
                                class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                            <option value="INVOICE_DO">Invoice DO Pelayaran</option>
                            <option value="VALID_DO">Valid DO Resmi</option>
                            <option value="EXTENSION_INVOICE">Invoice Perpanjangan DO</option>
                            <option value="EXTENSION_DO">Valid DO Perpanjangan</option>
                            <option value="OTHER">Dokumen Pendukung Lainnya</option>
                        </select>
                    </div>
                    <div id="do_docs_ext_wrap" class="hidden">
                        <label for="do_docs_extension_id" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Tautkan ke Perpanjangan DO (Opsional)</label>
                        <select id="do_docs_extension_id" name="do_extension_id"
                                class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                            <option value="">-- Tidak Terkait Perpanjangan --</option>
                        </select>
                    </div>
                </div>
                <div id="do_docs_expired_wrap" class="hidden rounded-xl bg-amber-50/80 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 p-4">
                    <label for="do_docs_expired_at" class="block font-semibold mb-1.5 text-[12px] text-amber-900 dark:text-amber-200">Tanggal Valid / Expired DO *</label>
                    <input type="date" id="do_docs_expired_at" name="do_expired_at"
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-amber-300 dark:border-amber-700 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    <p class="text-[11px] text-amber-800/90 dark:text-amber-300/90 mt-1.5">Wajib dicantumkan agar sistem menampilkan alert masa berlaku Valid DO di dashboard Tim DO.</p>
                </div>
                <div>
                    <label for="do_docs_title" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Judul / Nama Dokumen Bebas *</label>
                    <input id="do_docs_title" type="text" name="title" required placeholder="Contoh: Invoice Pelayaran / Valid DO / Surat Pengantar"
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[13px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div class="rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.08] dark:border-white/[0.1] p-4">
                    <label for="do_docs_file" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">File Berkas *</label>
                    <input id="do_docs_file" type="file" name="file" required
                           class="w-full text-[12px] text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <a id="do_docs_download_all" href="#" class="text-xs font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline whitespace-nowrap">Download All DO (1 PDF)</a>
                    <div class="flex items-center gap-2.5">
                        <button type="button" onclick="closeDoModal('modal-do-docs')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                            <i data-lucide="upload" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                            <span>Unggah Berkas</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 5: Pengajuan Pembayaran DO (Opsi 1 Finance vs Opsi 2 Client) -->
<div id="modal-do-payment" role="dialog" aria-modal="true" aria-labelledby="modal-do-payment-title" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6">
    <div onclick="closeDoModal('modal-do-payment')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-xl w-full max-w-5xl max-h-[92vh] overflow-y-auto rounded-2xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-6 py-4">
            <div class="max-w-5xl mx-auto w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <i data-lucide="wallet" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-do-payment-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">Pengajuan Biaya &amp; Pembayaran DO</h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400">Ajukan pembayaran ke Finance atau langsung ke Customer melalui Portal Klien (tanpa mengirim email).</p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-do-payment')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>
        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <form id="form-do-payment" action="" method="POST" enctype="multipart/form-data" class="max-w-5xl mx-auto w-full space-y-5">
                @csrf
                <div>
                    <label for="do_pay_option" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Skema Pembayaran DO *</label>
                    <select id="do_pay_option" name="payment_option" required onchange="toggleDoPaymentOptionFields()"
                            class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[13px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="FINANCE_PAY">Opsi 1 - Diajukan &amp; Dibayar oleh Finance (Masuk Antrian Approval Finance)</option>
                        <option value="CLIENT_PAY">Opsi 2 - Dibayar Langsung oleh Customer (Tagihan Portal Klien)</option>
                    </select>
                </div>

                <div id="do_pay_client_notice" class="hidden rounded-xl bg-indigo-50/80 dark:bg-indigo-950/35 border border-indigo-200 dark:border-indigo-800/60 p-4 text-xs text-indigo-900 dark:text-indigo-200 space-y-3">
                    <div class="font-semibold flex items-center gap-1.5">
                        <i data-lucide="info" aria-hidden="true" class="w-4 h-4 shrink-0 text-indigo-600 dark:text-indigo-300"></i>
                        <span>Remark Pembayaran Customer &amp; Portal Klien</span>
                    </div>
                    <p class="text-[12px] leading-relaxed">
                        Sistem otomatis memberi remark <strong>DO DIBAYAR LANGSUNG OLEH CUSTOMER</strong> pada pengajuan biaya &amp; portal klien agar tidak tercatat sebagai beban talangan perusahaan (tanpa mengirim email).
                    </p>
                    <div>
                        <label for="do_pay_remark" class="block font-semibold mb-1 text-[11px]">Remark Pembayaran DO (Muncul di Portal &amp; Finance)</label>
                        <input type="text" id="do_pay_remark" name="paid_by_remark" value="DO DIBAYAR LANGSUNG OLEH CUSTOMER"
                               class="w-full min-h-[38px] px-3 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="do_pay_amount" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Nominal Tagihan DO (Rp) *</label>
                        <input id="do_pay_amount" type="number" step="any" min="1" name="amount_idr" required
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                    <div>
                        <label for="do_pay_vendor" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Vendor / Pelayaran</label>
                        <input type="text" id="do_pay_vendor" name="vendor_name"
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                </div>
                <div>
                    <label for="do_pay_bank" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Info Rekening Transfer Pelayaran</label>
                    <input id="do_pay_bank" type="text" name="bank_account_info" placeholder="Bank Mandiri / BCA No. Rek ..."
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="do_pay_existing_doc" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Pilih Invoice DO Tersimpan</label>
                        <select id="do_pay_existing_doc" name="existing_do_document_id"
                                class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                            <option value="">-- Atau Upload File Baru di Samping --</option>
                        </select>
                    </div>
                    <div>
                        <label for="do_pay_invoice_file" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Atau Upload File Invoice DO Baru</label>
                        <input id="do_pay_invoice_file" type="file" name="invoice_file"
                               class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                    </div>
                </div>
                <div id="do_pay_extension_wrap" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-800/60">
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-amber-900 dark:text-amber-200 cursor-pointer">
                        <input type="checkbox" id="do_pay_is_extension" name="is_extension" value="1" class="rounded border-amber-300 text-amber-600">
                        <span>Pembayaran Perpanjangan DO (Extend)</span>
                    </label>
                    <select id="do_pay_extension_id" name="do_extension_id" aria-label="Pilih Pengajuan Perpanjangan DO"
                            class="w-full min-h-[38px] px-3 py-1.5 rounded-xl border border-amber-200 dark:border-amber-700 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                        <option value="">-- Pilih Pengajuan Perpanjangan DO --</option>
                    </select>
                </div>
                <div>
                    <label for="do_pay_notes" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Catatan Tambahan</label>
                    <input id="do_pay_notes" type="text" name="notes" placeholder="Keterangan invoice / jadwal jatuh tempo transfer"
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" onclick="closeDoModal('modal-do-payment')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                        <i data-lucide="send" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                        <span>Kirim Pengajuan Biaya DO</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 6: Perpanjangan DO -->
<div id="modal-do-extension" role="dialog" aria-modal="true" aria-labelledby="modal-do-extension-title" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6">
    <div onclick="closeDoModal('modal-do-extension')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-xl w-full max-w-5xl max-h-[92vh] overflow-y-auto rounded-2xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-6 py-4">
            <div class="max-w-5xl mx-auto w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                        <i data-lucide="calendar-plus" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-do-extension-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">Perpanjangan Masa Berlaku DO</h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                            Proyek: <span id="do_ext_proj" class="font-mono font-semibold text-[#0284c7] dark:text-[#38bdf8]">-</span> &middot;
                            Expired DO Saat Ini: <span id="do_ext_current_exp" class="font-mono font-semibold text-amber-700 dark:text-amber-300 tabular-nums">-</span>
                        </p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-do-extension')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>

        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <div class="max-w-5xl mx-auto w-full space-y-5">
                <div class="rounded-xl bg-sky-50/80 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-800/60 p-3.5 text-[12px] text-sky-900 dark:text-sky-100 space-y-1">
                    <div class="font-semibold">Alur Siklus Perpanjangan DO:</div>
                    <div class="leading-relaxed">
                        Kirim ulang email permohonan perpanjangan ke pelayaran &rarr;
                        Upload invoice perpanjangan &rarr;
                        Ajukan &amp; tunggu pembayaran Finance/Customer &rarr;
                        Upload Valid DO &amp; tanggal berlaku baru.
                    </div>
                </div>

                <div id="do_ext_history_wrap" class="space-y-2.5 empty:hidden"></div>

                <form id="form-do-extension" action="" method="POST" enctype="multipart/form-data" class="space-y-4 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                    @csrf
                    <div class="text-xs font-semibold text-slate-800 dark:text-slate-100">Ajukan Permohonan Perpanjangan DO Baru (+ Email ke Pelayaran)</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="do_ext_requested_at" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Tanggal Expired Baru Dimohonkan *</label>
                            <input type="date" id="do_ext_requested_at" name="requested_expired_at" required
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_ext_recipient" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Email Pelayaran (To) *</label>
                            <input type="email" id="do_ext_recipient" name="recipient_email" required placeholder="import.doc@pelayaran.com"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                    </div>
                    <div>
                        <label for="do_ext_reason" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Alasan Perpanjangan DO *</label>
                        <input type="text" id="do_ext_reason" name="reason" required placeholder="Contoh: Menunggu proses pemeriksaan fisik SPJM / pembongkaran kontainer"
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="do_ext_cc" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">CC Email (Bebas beberapa email, pisah koma)</label>
                            <input type="text" id="do_ext_cc" name="cc_emails" placeholder="finance@company.co.id, ops@company.co.id"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_ext_subject" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Subjek Email Perpanjangan *</label>
                            <input type="text" id="do_ext_subject" name="email_subject" required
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                    </div>
                    <div>
                        <label for="do_ext_header" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Header Email Perpanjangan</label>
                        <textarea id="do_ext_header" name="email_header" rows="2" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailHeaderDefault ?? '' }}</textarea>
                    </div>
                    <div>
                        <label for="do_ext_body" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Isi Email Permohonan Perpanjangan DO *</label>
                        <textarea id="do_ext_body" name="email_body" rows="5" required class="w-full px-3 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs leading-relaxed focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]"></textarea>
                    </div>
                    <div>
                        <label for="do_ext_footer" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Footer Email Perpanjangan</label>
                        <textarea id="do_ext_footer" name="email_footer" rows="2" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailFooterDefault ?? '' }}</textarea>
                    </div>
                    <div class="rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.08] dark:border-white/[0.1] p-4 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label for="do_ext_attachments" class="block font-semibold text-[12px] text-slate-800 dark:text-slate-200">Lampiran Tambahan (Multi-File)</label>
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-200 cursor-pointer">
                                <input type="hidden" name="attach_extension_letter" value="0">
                                <input type="checkbox" id="do_ext_attach_pdf" name="attach_extension_letter" value="1" class="rounded border-slate-300 text-[#0284c7]">
                                <span>Lampirkan PDF Surat Perpanjangan DO</span>
                            </label>
                        </div>
                        <input type="file" id="do_ext_attachments" name="attachments[]" multiple onchange="renderDoAttachmentList('do_ext_attachments', 'do_ext_att_list')"
                               class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                        <div id="do_ext_att_list" class="flex flex-wrap gap-1 empty:hidden"></div>
                    </div>
                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="button" onclick="closeDoModal('modal-do-extension')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                            <i data-lucide="send" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                            <span>Kirim Permohonan Perpanjangan DO</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal 7: Input / Edit Tanggal & Nomor DO oleh Staff -->
<div id="modal-do-dates" role="dialog" aria-modal="true" aria-labelledby="modal-do-dates-title" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6">
    <div onclick="closeDoModal('modal-do-dates')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog w-full max-w-xl max-h-[92vh] overflow-y-auto rounded-2xl bg-white dark:bg-[#1C1C1E] text-[13px] shadow-xl border border-black/[0.08] dark:border-white/[0.12] overflow-hidden">
        <div class="px-5 py-4 border-b border-black/[0.08] dark:border-white/[0.1] flex items-center justify-between gap-3">
            <div>
                <h3 id="modal-do-dates-title" class="text-[15px] font-semibold text-slate-900 dark:text-white">Input / Edit Tanggal &amp; Nomor DO</h3>
                <p class="text-[11.5px] text-slate-500 dark:text-slate-400">Proyek: <span id="do_dates_proj" class="font-mono font-semibold text-[#0284c7] dark:text-[#38bdf8]">-</span></p>
            </div>
            <button type="button" onclick="closeDoModal('modal-do-dates')" class="btn-apple-gray !min-h-[34px] !px-3 !text-xs cursor-pointer">Tutup</button>
        </div>
        <form id="form-do-dates" action="" method="POST" class="p-5 space-y-4">
            @csrf
            <div>
                <label for="do_dates_nomor_do" class="block text-[12px] font-semibold text-slate-800 dark:text-slate-200 mb-1">Nomor DO</label>
                <input type="text" id="do_dates_nomor_do" name="nomor_do" placeholder="Nomor DO Pelayaran"
                       class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="do_dates_release" class="block text-[12px] font-semibold text-slate-800 dark:text-slate-200 mb-1">Tanggal DO / Request DO</label>
                    <input type="date" id="do_dates_release" name="do_requested_at"
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                </div>
                <div>
                    <label for="do_dates_expired" class="block text-[12px] font-semibold text-slate-800 dark:text-slate-200 mb-1">Tanggal Valid / Expired DO</label>
                    <input type="date" id="do_dates_expired" name="do_expired_at"
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                </div>
            </div>
            <div class="rounded-xl bg-sky-50/70 dark:bg-sky-950/30 border border-sky-200/80 dark:border-sky-800/60 px-3.5 py-2.5 text-[11.5px] text-sky-900 dark:text-sky-200">
                Menyimpan tanggal atau nomor DO tidak otomatis merilis DO. Status berubah menjadi <strong>DO RELEASED</strong> hanya setelah staff menekan tombol <strong>Rilis DO</strong>.
            </div>
            <div class="flex items-center justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" onclick="closeDoModal('modal-do-dates')" class="btn-apple-gray !min-h-[38px] !px-4 cursor-pointer">Batal</button>
                <button type="submit" class="btn-apple-filled !min-h-[38px] !px-5 cursor-pointer">Simpan Tanggal DO</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 8: Detail Lengkap Shipment Tim DO -->
<div id="modal-do-detail" role="dialog" aria-modal="true" aria-labelledby="do_detail_proj_link" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="closeDoModal('modal-do-detail')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog w-full sm:max-w-3xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-2xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-6 py-4 flex items-center justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <a id="do_detail_proj_link" href="#" class="font-mono text-[16px] font-bold text-[#0284c7] dark:text-[#38bdf8] hover:underline tabular-nums">-</a>
                    <span id="do_detail_service_pill" class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-white/[0.08] text-slate-700 dark:text-slate-200">-</span>
                    <span id="do_detail_work_badge" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold">
                        <span id="do_detail_work_dot" class="w-1.5 h-1.5 rounded-full"></span>
                        <span id="do_detail_work_label">-</span>
                    </span>
                    <span id="do_detail_stage_badge" class="font-mono text-[11px] text-slate-500 dark:text-slate-400">-</span>
                </div>
                <p id="do_detail_subtitle" class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">-</p>
            </div>
            <button type="button" onclick="closeDoModal('modal-do-detail')" aria-label="Tutup detail DO" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 cursor-pointer">
                <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                <span>Tutup</span>
            </button>
        </div>

        <div class="px-5 sm:px-6 py-5 space-y-5 flex-1">
            {{-- Quick Action Bar --}}
            <div id="do_detail_actions_bar" class="flex flex-wrap items-center gap-2 pb-4 border-b border-black/[0.06] dark:border-white/[0.08]"></div>

            {{-- Section 1: Pengapalan & Pelayaran --}}
            <div class="space-y-2.5">
                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pengapalan &amp; Pelayaran</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-[12.5px]">
                    <div class="rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] p-3 space-y-1.5">
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Klien / Importir</span><span id="do_detail_client" class="font-semibold text-slate-900 dark:text-white text-right">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">No. B/L</span><span id="do_detail_bl" class="font-mono font-semibold text-slate-900 dark:text-white text-right tabular-nums">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">No. Kontainer</span><span id="do_detail_container" class="font-mono text-slate-800 dark:text-slate-200 text-right tabular-nums">-</span></div>
                    </div>
                    <div class="rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] p-3 space-y-1.5">
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Pelayaran</span><span id="do_detail_vendor" class="font-semibold text-slate-900 dark:text-white text-right">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Kapal / Voyage</span><span id="do_detail_vessel" class="text-slate-800 dark:text-slate-200 text-right">-</span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Email Pelayaran</span><span id="do_detail_email" class="font-mono text-[11.5px] text-slate-700 dark:text-slate-300 text-right truncate max-w-[200px]">-</span></div>
                    </div>
                </div>
            </div>

            {{-- Section 2: ETA, Status DO & Validitas --}}
            <div class="space-y-2.5">
                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">ETA, Status DO &amp; Validitas</h4>
                <div class="rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] p-3.5 grid grid-cols-1 sm:grid-cols-2 gap-3 text-[12.5px]">
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Jadwal ETA</span>
                            <div id="do_detail_eta_wrap" class="flex items-center gap-1.5 flex-wrap justify-end">
                                <span id="do_detail_eta_display" class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">-</span>
                            </div>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Status DO</span>
                            <div id="do_detail_do_status_wrap" class="flex items-center gap-1.5 flex-wrap justify-end"></div>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Nomor DO</span>
                            <span id="do_detail_nomor_do" class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">-</span>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Tgl Request / Rilis DO</span>
                            <span id="do_detail_requested_at" class="font-mono text-slate-800 dark:text-slate-200 tabular-nums">-</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Valid DO s/d</span>
                            <div id="do_detail_valid_wrap" class="flex items-center gap-1.5 flex-wrap justify-end"></div>
                        </div>
                        <div id="do_detail_customer_pay_row" class="hidden text-[11.5px] font-semibold text-indigo-700 dark:text-indigo-300 text-right">
                            DO DIBAYAR CUSTOMER
                        </div>
                    </div>
                </div>
            </div>

            {{-- Section 3: Berkas DO --}}
            <div class="space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <h4 id="do_detail_docs_heading" class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Berkas DO (0)</h4>
                    <a id="do_detail_download_all_link" href="#" class="hidden text-[12px] font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline">Download All (1 PDF)</a>
                </div>
                <div id="do_detail_docs_list" class="flex flex-wrap gap-2"></div>
            </div>

            {{-- Section 4: Pembayaran & Perpanjangan DO --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-2">
                    <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pengajuan Pembayaran DO</h4>
                    <div id="do_detail_payments_list" class="space-y-2"></div>
                </div>
                <div class="space-y-2">
                    <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Riwayat Perpanjangan DO</h4>
                    <div id="do_detail_extensions_list" class="space-y-2"></div>
                </div>
            </div>

            {{-- Section 5: Pembayaran Biaya Traffic & Operasional --}}
            <div class="space-y-2">
                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Bukti Pembayaran Biaya Traffic &amp; Operasional</h4>
                <div id="do_detail_traffic_expenses_list" class="space-y-2"></div>
            </div>
        </div>

        <div class="sticky bottom-0 z-10 bg-white dark:bg-[#1C1C1E] border-t border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-6 py-3.5 flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex flex-wrap items-center gap-2 text-[12px]">
                <a id="do_detail_pdf_request" href="#" target="_blank" rel="noopener noreferrer" class="btn-apple-gray !h-8 !px-2.5 !text-[11.5px]">Surat DO</a>
                <a id="do_detail_pdf_tugas_do" href="#" target="_blank" rel="noopener noreferrer" class="btn-apple-gray !h-8 !px-2.5 !text-[11.5px]">Surat Tugas DO</a>
                <a id="do_detail_pdf_tugas_spjm" href="#" target="_blank" rel="noopener noreferrer" class="btn-apple-gray !h-8 !px-2.5 !text-[11.5px]">Surat Tugas SPJM</a>
            </div>
            <div class="flex items-center gap-2">
                <a id="do_detail_open_project" href="#" class="btn-apple-tinted !h-8 !px-3 !text-[12px]">Buka Proyek &rarr;</a>
                <button type="button" onclick="closeDoModal('modal-do-detail')" class="btn-apple-gray !h-8 !px-3 !text-[12px] cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
const DO_CSRF_TOKEN = @json(csrf_token());
const DO_COMPANY_NAME = @json($companyProfile['name'] ?? 'PT AGUNG TRANS SOLUSINDO');
const DO_COMPANY_PHONE = @json($companyProfile['phone'] ?? '+62 21 5299 8000');
const DO_DEFAULT_FINANCE_EMAIL = @json($financeEmail ? strtolower(trim($financeEmail)) : '');
const DO_EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

let currentDoEmailPayload = null;
let doCcEmails = [];

const DO_MODAL_IDS = [
    'modal-release-do',
    'modal-do-email',
    'modal-do-eta',
    'modal-do-docs',
    'modal-do-payment',
    'modal-do-extension',
    'modal-do-dates',
    'modal-do-detail',
];

function closeDoModal(modalId) {
    const el = document.getElementById(modalId);
    if (el) el.classList.add('hidden');
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        DO_MODAL_IDS.forEach((id) => closeDoModal(id));
    }
});

function formatDoEtaInput(etaVal, fallbackDisplay) {
    if (etaVal && etaVal.includes('T')) {
        const [datePart, timePart] = etaVal.split('T');
        const parts = datePart.split('-');
        if (parts.length === 3) {
            return `${parts[2]}/${parts[1]}/${parts[0]} ${timePart.slice(0, 5)}`;
        }
    }
    return fallbackDisplay || '-';
}

function buildDefaultDoEmail(payload) {
    const bl = (payload.bl || '-').trim() || '-';
    const etaInput = payload.eta || '';
    const etaDisplay = formatDoEtaInput(etaInput, payload.eta_display);
    const vendorName = payload.vendor_name || 'Pelayaran';
    const clientName = payload.client_name || 'Klien';
    const vessel = payload.vessel || '-';
    const container = payload.container || '-';

    const subject = `Permintaan Invoice DO & Konfirmasi ETA - B/L ${bl} - ${clientName}`;
    const body = [
        `Kepada Yth.`,
        `Tim Finance & Customer Service ${vendorName},`,
        ``,
        `Dengan hormat,`,
        `Kami dari ${DO_COMPANY_NAME} (PPJK Resmi) mengajukan permohonan sebagai berikut untuk pengapalan di bawah ini:`,
        `1. Penerbitan rincian INVOICE tagihan Delivery Order (DO) / pelayaran (Ocean Freight, THC, Cleaning, dan DO Release Fee) beserta informasi nomor rekening pembayaran resmi.`,
        `2. Konfirmasi / update jadwal ETA (Estimasi Waktu Tiba / Sandar) terbaru di pelabuhan/bandara bongkar.`,
        ``,
        `- No. B/L : ${bl}`,
        `- Kapal / Voyage : ${vessel}`,
        `- No. Kontainer : ${container}`,
        `- Consignee / Importir : ${clientName}`,
        `- ETA Tercatat Saat Ini : ${etaDisplay}`,
        ``,
        `Mohon bantuannya untuk mengirimkan Invoice DO beserta konfirmasi update ETA terbaru agar kami dapat segera memproses pelunasan dan koordinasi pembongkaran sebelum masa Free Time berakhir.`,
        ``,
        `Terima kasih atas kerja samanya.`,
        ``,
        `Salam,`,
        `Tim Delivery Order (DO) - ${DO_COMPANY_NAME}`,
        `Hotline Operasional: ${DO_COMPANY_PHONE}`
    ].join('\n');

    return { subject, body };
}

function syncDoCcHidden() {
    const hidden = document.getElementById('do_email_cc_hidden');
    if (hidden) {
        hidden.value = doCcEmails.join(', ');
    }
    const quickBtn = document.getElementById('do_cc_finance_quick_btn');
    if (quickBtn && DO_DEFAULT_FINANCE_EMAIL) {
        const hasFinance = doCcEmails.includes(DO_DEFAULT_FINANCE_EMAIL);
        quickBtn.classList.toggle('hidden', hasFinance);
    }
}

function showDoCcError(msg) {
    const el = document.getElementById('do_cc_error');
    if (!el) return;
    if (msg) {
        el.textContent = msg;
        el.classList.remove('hidden');
    } else {
        el.textContent = '';
        el.classList.add('hidden');
    }
}

function renderDoCcChips() {
    const container = document.getElementById('do_cc_chips');
    if (!container) return;
    container.replaceChildren();

    doCcEmails.forEach((email, idx) => {
        const chip = document.createElement('span');
        chip.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-mono bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38bdf8] border border-[#0284c7]/25';

        const label = document.createElement('span');
        label.textContent = email;

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'hover:text-rose-600 font-bold leading-none cursor-pointer px-0.5';
        btn.setAttribute('aria-label', `Hapus CC ${email}`);
        btn.textContent = '×';
        btn.addEventListener('click', () => {
            doCcEmails.splice(idx, 1);
            renderDoCcChips();
            syncDoCcHidden();
        });

        chip.appendChild(label);
        chip.appendChild(btn);
        container.appendChild(chip);
    });

    syncDoCcHidden();
    refreshDoEmailPreview();
}

function addDoCcEmail(raw) {
    const tokens = String(raw || '').split(/[\s,;]+/).map(s => s.trim().toLowerCase()).filter(Boolean);
    if (tokens.length === 0) {
        showDoCcError('');
        return true;
    }

    const invalid = [];
    tokens.forEach((email) => {
        if (!DO_EMAIL_REGEX.test(email)) {
            invalid.push(email);
            return;
        }
        if (!doCcEmails.includes(email)) {
            doCcEmails.push(email);
        }
    });

    renderDoCcChips();

    if (invalid.length > 0) {
        showDoCcError(`Format email CC tidak valid: ${invalid.join(', ')}`);
        return false;
    }

    showDoCcError('');
    return true;
}

function addDoCcFromInput() {
    const input = document.getElementById('do_cc_input');
    if (!input) return true;
    const val = input.value.trim();
    if (!val) {
        showDoCcError('');
        return true;
    }
    const ok = addDoCcEmail(val);
    if (ok) {
        input.value = '';
    }
    return ok;
}

let doWysiwygSourceMode = false;

function toggleDoWysiwygSource() {
    const ed = document.getElementById('do_email_wysiwyg');
    const ta = document.getElementById('do_email_body');
    const btn = document.getElementById('do_wysiwyg_source_btn');
    if (!ed || !ta) return;

    if (!doWysiwygSourceMode) {
        syncDoWysiwygToTextarea();
        doWysiwygSourceMode = true;
        ed.classList.add('hidden');
        ta.classList.remove('hidden');
        if (btn) btn.textContent = 'Mode Visual';
    } else {
        doWysiwygSourceMode = false;
        syncDoTextareaToWysiwyg();
        ta.classList.add('hidden');
        ed.classList.remove('hidden');
        if (btn) btn.textContent = 'Edit HTML';
    }
}

function execDoWysiwyg(cmd) {
    const ed = document.getElementById('do_email_wysiwyg');
    if (!ed) return;
    if (doWysiwygSourceMode) toggleDoWysiwygSource();
    ed.focus();
    if (cmd === 'createLink') {
        const url = prompt('Masukkan URL tautan (contoh: https://agungtranssolusindo.co.id):', 'https://');
        if (url && /^https?:\/\//i.test(url.trim())) {
            document.execCommand('createLink', false, url.trim());
        }
    } else {
        document.execCommand(cmd, false, null);
    }
    syncDoWysiwygToTextarea();
}

function syncDoWysiwygToTextarea() {
    const ed = document.getElementById('do_email_wysiwyg');
    const ta = document.getElementById('do_email_body');
    if (!ed || !ta || doWysiwygSourceMode) return;
    const html = ed.innerHTML.trim();
    const isEmpty = html === '' || html === '<br>' || html === '<p><br></p>';
    ta.value = isEmpty ? '' : html;
    refreshDoEmailPreview();
}

function syncDoTextareaToWysiwyg() {
    const ed = document.getElementById('do_email_wysiwyg');
    const ta = document.getElementById('do_email_body');
    if (!ed || !ta) return;
    const raw = (ta.value || '').replace(/<\s*script[\s\S]*?<\/\s*script\s*>/gi, '');
    const hasTag = /<[a-z][\s\S]*>/i.test(raw);
    ed.innerHTML = hasTag ? raw : raw.replace(/\n/g, '<br>');
}

function resetDoEmailTemplate() {
    if (!currentDoEmailPayload) return;
    const built = buildDefaultDoEmail(currentDoEmailPayload);
    document.getElementById('do_email_subject').value = built.subject;
    document.getElementById('do_email_body').value = built.body;
    syncDoTextareaToWysiwyg();
    refreshDoEmailPreview();
}

function renderDoAttachmentList(inputId, listId) {
    const input = document.getElementById(inputId);
    const list = document.getElementById(listId);
    if (!input || !list) return;
    list.replaceChildren();
    const files = Array.from(input.files || []);
    files.forEach((f, idx) => {
        const chip = document.createElement('span');
        chip.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-mono bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200/70';
        const kb = Math.max(1, Math.round(f.size / 1024));
        const txt = document.createElement('span');
        txt.textContent = `${f.name} (${kb} KB)`;
        const rm = document.createElement('button');
        rm.type = 'button';
        rm.className = 'hover:text-rose-600 font-bold cursor-pointer';
        rm.textContent = '×';
        rm.addEventListener('click', () => {
            const dt = new DataTransfer();
            files.forEach((item, i) => {
                if (i !== idx) dt.items.add(item);
            });
            input.files = dt.files;
            renderDoAttachmentList(inputId, listId);
            if (inputId === 'do_email_attachments') refreshDoEmailPreview();
        });
        chip.appendChild(txt);
        chip.appendChild(rm);
        list.appendChild(chip);
    });
}

function refreshDoEmailPreview() {
    const toVal = document.getElementById('do_email_recipient')?.value || '-';
    const subjVal = document.getElementById('do_email_subject')?.value || '-';
    const hdrVal = document.getElementById('do_email_header')?.value || '';
    const bodyVal = document.getElementById('do_email_body')?.value || '';
    const ftrVal = document.getElementById('do_email_footer')?.value || '';
    const attachPdf = document.getElementById('do_email_attach_pdf')?.checked ?? false;
    const files = Array.from(document.getElementById('do_email_attachments')?.files || []);

    const prevTo = document.getElementById('do_prev_to');
    const prevCc = document.getElementById('do_prev_cc');
    const prevSubj = document.getElementById('do_prev_subject');
    const prevAtt = document.getElementById('do_prev_attachments');
    const prevIframe = document.getElementById('do_prev_iframe');

    if (prevTo) prevTo.textContent = toVal || '-';
    if (prevCc) prevCc.textContent = doCcEmails.length > 0 ? doCcEmails.join(', ') : '-';
    if (prevSubj) prevSubj.textContent = subjVal || '-';

    const attNames = [];
    if (attachPdf) attNames.push('Surat_Permohonan_DO.pdf');
    files.forEach(f => attNames.push(f.name));
    if (prevAtt) prevAtt.textContent = attNames.length > 0 ? attNames.join(', ') : 'Tidak ada lampiran';

    if (prevIframe) {
        const esc = (v) => String(v || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
        const stripDanger = (html) => String(html || '')
            .replace(/<\s*(script|iframe|object|embed|style)\b[\s\S]*?<\/\s*\1\s*>/gi, '')
            .replace(/\son\w+\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, '');
        const hdrHtml = hdrVal.trim() !== ''
            ? `<div style="border-bottom:2px solid #0284c7;background:#f8fafc;padding:10px 14px;font-weight:600;color:#0f172a;white-space:pre-line;">${esc(hdrVal.trim())}</div>`
            : '';
        const bodyHtml = /<[a-z][\s\S]*>/i.test(bodyVal)
            ? stripDanger(bodyVal)
            : (bodyVal ? esc(bodyVal).replace(/\n/g, '<br>') : '<span style="color:#94a3b8;">(Isi email DO...)</span>');
        const ftrHtml = ftrVal.trim() !== ''
            ? `<div style="border-top:1px solid #e2e8f0;background:#f8fafc;padding:10px 14px;font-size:11px;color:#64748b;white-space:pre-line;">${esc(ftrVal.trim())}</div>`
            : '';
        prevIframe.srcdoc = `<!DOCTYPE html><html><head><meta charset="UTF-8"><style>body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:12.5px;line-height:1.55;color:#1e293b;background:#fff;}</style></head><body>${hdrHtml}<div style="padding:14px;">${bodyHtml}</div>${ftrHtml}</body></html>`;
    }
}

function openDoEmailModalWithPayload(payload) {
    currentDoEmailPayload = payload;
    document.getElementById('form-do-email').action = `/core/do/${payload.id}/send-email`;
    document.getElementById('do_email_project_label').textContent = payload.project_no || '-';
    document.getElementById('do_email_recipient').value = payload.recipient || '';

    doCcEmails = [];
    const recipientLower = String(payload.recipient || '').trim().toLowerCase();
    if (DO_DEFAULT_FINANCE_EMAIL && DO_DEFAULT_FINANCE_EMAIL !== recipientLower) {
        doCcEmails.push(DO_DEFAULT_FINANCE_EMAIL);
    }
    const ccInput = document.getElementById('do_cc_input');
    if (ccInput) ccInput.value = '';
    const bccInput = document.getElementById('do_email_bcc');
    if (bccInput) bccInput.value = '';
    const attachPdfEl = document.getElementById('do_email_attach_pdf');
    if (attachPdfEl) attachPdfEl.checked = false;
    const fileInput = document.getElementById('do_email_attachments');
    if (fileInput) {
        fileInput.value = '';
        renderDoAttachmentList('do_email_attachments', 'do_email_att_list');
    }
    showDoCcError('');
    renderDoCcChips();

    resetDoEmailTemplate();
    refreshDoEmailPreview();
    document.getElementById('modal-do-email').classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}

function openDoEmailModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-email');
    if (!raw) return;
    openDoEmailModalWithPayload(JSON.parse(raw));
}

function openDoEmailModal(shipmentId, recipient, blNumber, etaDate) {
    openDoEmailModalWithPayload({
        id: shipmentId,
        project_no: '-',
        recipient: recipient || '',
        bl: blNumber || '',
        eta: etaDate || '',
        eta_display: '-',
        vendor_name: 'Pelayaran',
        vessel: '-',
        container: '-',
        client_name: 'Klien',
    });
}

document.addEventListener('DOMContentLoaded', () => {
    const ccInput = document.getElementById('do_cc_input');
    const emailForm = document.getElementById('form-do-email');

    if (ccInput) {
        ccInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ',' || e.key === ';') {
                e.preventDefault();
                addDoCcFromInput();
            } else if (e.key === 'Backspace' && ccInput.value === '' && doCcEmails.length > 0) {
                doCcEmails.pop();
                renderDoCcChips();
            }
        });
        ccInput.addEventListener('blur', () => {
            addDoCcFromInput();
        });
        ccInput.addEventListener('paste', () => {
            setTimeout(() => addDoCcFromInput(), 0);
        });
    }

    if (emailForm) {
        emailForm.addEventListener('submit', (e) => {
            syncDoWysiwygToTextarea();
            const ok = addDoCcFromInput();
            if (!ok) {
                e.preventDefault();
                if (ccInput) ccInput.focus();
                return;
            }
            const bodyEl = document.getElementById('do_email_body');
            const errEl = document.getElementById('do_body_error');
            if (bodyEl && !bodyEl.value.trim()) {
                e.preventDefault();
                if (errEl) {
                    errEl.textContent = 'Isi email DO wajib diisi.';
                    errEl.classList.remove('hidden');
                }
                document.getElementById('do_email_wysiwyg')?.focus();
            } else if (errEl) {
                errEl.classList.add('hidden');
            }
        });
    }
});
function openReleaseModal(shipmentId, shipmentNumber, blNumber = '-') {
    const modal = document.getElementById('modal-release-do');
    document.getElementById('form-release-do').action = `/core/do/${shipmentId}/release-do`;
    document.getElementById('release_do_proj').textContent = shipmentNumber || '-';
    document.getElementById('release_do_proj_step2').textContent = shipmentNumber || '-';
    document.getElementById('release_do_bl').textContent = blNumber || '-';
    backReleaseDoStep1();
    modal.classList.remove('hidden');
}
function goReleaseDoStep2() {
    document.getElementById('release_do_step1')?.classList.add('hidden');
    document.getElementById('release_do_step2')?.classList.remove('hidden');
}
function backReleaseDoStep1() {
    document.getElementById('release_do_step2')?.classList.add('hidden');
    document.getElementById('release_do_step1')?.classList.remove('hidden');
}
let currentEtaShipmentId = null;

function openEtaModal(shipmentId, etaDate, projectNo = '-') {
    currentEtaShipmentId = shipmentId;
    document.getElementById('form-do-eta').action = `/core/do/${shipmentId}/eta`;
    document.getElementById('do_eta_proj_label').textContent = projectNo || '-';
    document.getElementById('do_only_eta').value = etaDate || '';
    const statusBox = document.getElementById('do_eta_api_status');
    if (statusBox) {
        statusBox.classList.add('hidden');
        statusBox.textContent = '';
    }
    document.getElementById('modal-do-eta').classList.remove('hidden');
}

async function requestDoEtaSync(shipmentId) {
    const res = await fetch(`/core/do/${shipmentId}/eta-sync`, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': DO_CSRF_TOKEN,
        },
    });
    if (!res.ok) {
        throw new Error('Gagal melakukan sinkronisasi API ETA.');
    }
    const json = await res.json();
    const d = json?.data || {};
    const rowEta = document.getElementById(`do_row_eta_${shipmentId}`);
    if (rowEta && d.eta_display) {
        rowEta.textContent = d.eta_display;
    }
    const detailEta = document.getElementById('do_detail_eta_display');
    if (detailEta && currentDoDetailShipmentId === String(shipmentId) && d.eta_display) {
        detailEta.textContent = d.eta_display;
    }
    return { message: json?.message || 'ETA tersinkron.', data: d };
}

async function quickSyncDoEta(shipmentId, btnEl) {
    const prevHtml = btnEl ? btnEl.innerHTML : '';
    if (btnEl) {
        btnEl.disabled = true;
        btnEl.textContent = 'Sync...';
    }
    try {
        await requestDoEtaSync(shipmentId);
    } catch (err) {
        alert(err.message || 'Gagal sinkronisasi API ETA.');
    } finally {
        if (btnEl) {
            btnEl.disabled = false;
            btnEl.innerHTML = prevHtml;
            if (window.lucide) window.lucide.createIcons();
        }
    }
}

async function syncDoEtaInModal() {
    if (!currentEtaShipmentId) return;
    const btn = document.getElementById('btn_do_sync_eta_modal');
    const statusBox = document.getElementById('do_eta_api_status');
    const prevText = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Menyinkronkan API...';
    }
    try {
        const { message, data } = await requestDoEtaSync(currentEtaShipmentId);
        if (data.eta_input) {
            document.getElementById('do_only_eta').value = data.eta_input;
        }
        if (statusBox) {
            statusBox.classList.remove('hidden');
            statusBox.replaceChildren();
            const title = document.createElement('div');
            title.className = 'font-semibold';
            title.textContent = `${message} (ETA tersimpan: ${data.eta_display || '-'})`;
            statusBox.appendChild(title);
            if (data.explanation) {
                const desc = document.createElement('div');
                desc.className = 'text-[11px] opacity-90';
                desc.textContent = data.explanation;
                statusBox.appendChild(desc);
            }
        }
    } catch (err) {
        if (statusBox) {
            statusBox.classList.remove('hidden');
            statusBox.textContent = err.message || 'Gagal sinkronisasi API ETA.';
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = prevText;
            if (window.lucide) window.lucide.createIcons();
        }
    }
}

function toggleDoDocsCategoryFields() {
    const catSelect = document.getElementById('do_docs_category');
    const expWrap = document.getElementById('do_docs_expired_wrap');
    const expInput = document.getElementById('do_docs_expired_at');
    if (!catSelect || !expWrap || !expInput) return;

    const needsExpired = catSelect.value === 'VALID_DO' || catSelect.value === 'EXTENSION_DO';
    expWrap.classList.toggle('hidden', !needsExpired);
    expInput.required = needsExpired;
    if (!needsExpired) {
        expInput.value = '';
    }
}

function openDoDocsModal(shipmentId, projectNo, extensions, currentExpiredInput) {
    document.getElementById('form-do-docs').action = `/core/do/${shipmentId}/documents`;
    document.getElementById('do_docs_proj').textContent = projectNo;
    document.getElementById('do_docs_download_all').href = `/core/do/${shipmentId}/download-all-pdf`;

    const expInput = document.getElementById('do_docs_expired_at');
    if (expInput) {
        expInput.value = currentExpiredInput || '';
    }
    toggleDoDocsCategoryFields();

    const extWrap = document.getElementById('do_docs_ext_wrap');
    const extSelect = document.getElementById('do_docs_extension_id');
    if (extSelect && extWrap) {
        extSelect.replaceChildren();
        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent = '-- Tidak Terkait Perpanjangan --';
        extSelect.appendChild(defaultOpt);

        const list = Array.isArray(extensions) ? extensions : [];
        if (list.length > 0) {
            list.forEach((ext) => {
                const opt = document.createElement('option');
                opt.value = ext.id;
                opt.textContent = `Extend #${ext.no} (${ext.status}) - s/d ${ext.requested_display}`;
                extSelect.appendChild(opt);
            });
            extWrap.classList.remove('hidden');
        } else {
            extWrap.classList.add('hidden');
        }
    }

    document.getElementById('modal-do-docs').classList.remove('hidden');
}

function openDoDocsModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-docs');
    if (!raw) return;
    const payload = JSON.parse(raw);
    openDoDocsModal(payload.id, payload.project_no || '-', payload.extensions || [], payload.do_expired_input || '');
}

function toggleDoPaymentOptionFields() {
    const select = document.getElementById('do_pay_option');
    const notice = document.getElementById('do_pay_client_notice');
    if (!select || !notice) return;
    const isClientPay = select.value === 'CLIENT_PAY';
    notice.classList.toggle('hidden', !isClientPay);
}

function openDoPaymentModal(shipmentId, vendorName, payload) {
    const p = payload || {};
    document.getElementById('form-do-payment').action = `/core/do/${shipmentId}/payment-request`;
    document.getElementById('do_pay_vendor').value = vendorName || p.vendor_name || '';

    const remarkEl = document.getElementById('do_pay_remark');
    if (remarkEl && !remarkEl.value) remarkEl.value = 'DO DIBAYAR LANGSUNG OLEH CUSTOMER';

    const docSelect = document.getElementById('do_pay_existing_doc');
    if (docSelect) {
        docSelect.replaceChildren();
        const emptyOpt = document.createElement('option');
        emptyOpt.value = '';
        emptyOpt.textContent = '-- Atau Upload File Baru di Samping --';
        docSelect.appendChild(emptyOpt);

        (p.do_docs || []).forEach((doc) => {
            const opt = document.createElement('option');
            opt.value = doc.id;
            opt.textContent = doc.label;
            docSelect.appendChild(opt);
        });
    }

    const extWrap = document.getElementById('do_pay_extension_wrap');
    const extCheck = document.getElementById('do_pay_is_extension');
    const extSelect = document.getElementById('do_pay_extension_id');
    const extensions = Array.isArray(p.extensions) ? p.extensions : [];
    if (extWrap && extSelect && extCheck) {
        extSelect.replaceChildren();
        const baseOpt = document.createElement('option');
        baseOpt.value = '';
        baseOpt.textContent = '-- Pilih Pengajuan Perpanjangan DO --';
        extSelect.appendChild(baseOpt);
        extensions.forEach((ext) => {
            const opt = document.createElement('option');
            opt.value = ext.id;
            opt.textContent = `Extend #${ext.no} (${ext.status}) - s/d ${ext.requested_display}`;
            extSelect.appendChild(opt);
        });
        extCheck.checked = false;
        extWrap.classList.toggle('hidden', extensions.length === 0);
    }

    toggleDoPaymentOptionFields();
    document.getElementById('modal-do-payment').classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}

function openDoPaymentModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-payment');
    if (!raw) return;
    const payload = JSON.parse(raw);
    openDoPaymentModal(payload.id, payload.vendor_name || '', payload);
}

function openDoExtensionModalWithPayload(p) {
    if (!p) return;

    document.getElementById('form-do-extension').action = `/core/do/${p.id}/extensions`;
    document.getElementById('do_ext_proj').textContent = p.project_no || '-';
    document.getElementById('do_ext_current_exp').textContent = p.current_expired || 'Belum diset';
    document.getElementById('do_ext_requested_at').value = p.default_next_expired || '';
    document.getElementById('do_ext_recipient').value = p.recipient || '';
    document.getElementById('do_ext_cc').value = DO_DEFAULT_FINANCE_EMAIL || '';
    document.getElementById('do_ext_reason').value = '';
    document.getElementById('do_ext_subject').value = `Permohonan Perpanjangan Masa Berlaku DO - B/L ${p.bl || '-'} - ${p.client_name || 'Customer'}`;
    document.getElementById('do_ext_body').value = [
        `Kepada Yth. Tim DO ${p.vendor_name || 'Pelayaran'},`,
        ``,
        `Mohon bantuannya untuk perpanjangan masa berlaku Delivery Order (DO) B/L ${p.bl || '-'} (No. DO: ${p.nomor_do || '-'}) milik ${p.client_name || 'Customer'}.`,
        `Mohon diinfokan invoice biaya perpanjangan DO beserta nomor rekening pelayaran.`,
        ``,
        `Terima kasih,`,
        `Tim Delivery Order - ${DO_COMPANY_NAME}`,
    ].join('\n');

    const histWrap = document.getElementById('do_ext_history_wrap');
    if (histWrap) {
        histWrap.replaceChildren();
        const extensions = Array.isArray(p.extensions) ? p.extensions : [];
        if (extensions.length > 0) {
            const title = document.createElement('div');
            title.className = 'text-xs font-bold text-slate-800 dark:text-slate-100';
            title.textContent = 'Riwayat & Penyelesaian Perpanjangan DO (Upload Valid DO Perpanjangan)';
            histWrap.appendChild(title);

            extensions.forEach((ext) => {
                const card = document.createElement('div');
                card.className = 'rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] p-3 space-y-2 text-xs';

                const topRow = document.createElement('div');
                topRow.className = 'flex flex-wrap items-center justify-between gap-2';
                const leftInfo = document.createElement('div');
                leftInfo.className = 'font-semibold';
                leftInfo.textContent = `Extend #${ext.no} - Mohon s/d ${ext.requested_display}${ext.reason ? ' (' + ext.reason + ')' : ''}`;
                const rightWrap = document.createElement('div');
                rightWrap.className = 'flex items-center gap-2';
                const badge = document.createElement('span');
                badge.className = 'px-2 py-0.5 rounded-full text-[11px] font-mono font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
                badge.textContent = ext.status === 'EXTENDED' ? `EXTENDED (s/d ${ext.approved_display})` : ext.status;
                const toggleEditBtn = document.createElement('button');
                toggleEditBtn.type = 'button';
                toggleEditBtn.className = 'px-2 py-0.5 rounded-lg border border-sky-300 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 text-[#0284c7] dark:text-[#38bdf8] text-[11px] font-semibold cursor-pointer';
                toggleEditBtn.textContent = 'Edit Data Extend';
                rightWrap.appendChild(badge);
                rightWrap.appendChild(toggleEditBtn);
                topRow.appendChild(leftInfo);
                topRow.appendChild(rightWrap);
                card.appendChild(topRow);

                // Form Edit Data Perpanjangan DO (untuk EXTENDED maupun REQUESTED)
                const editForm = document.createElement('form');
                editForm.action = `/core/do/${p.id}/extensions/${ext.id}/update`;
                editForm.method = 'POST';
                editForm.enctype = 'multipart/form-data';
                editForm.className = 'hidden grid grid-cols-1 sm:grid-cols-5 gap-2 items-end pt-2 border-t border-black/5 dark:border-white/5';
                toggleEditBtn.onclick = () => editForm.classList.toggle('hidden');

                const editCsrf = document.createElement('input');
                editCsrf.type = 'hidden';
                editCsrf.name = '_token';
                editCsrf.value = DO_CSRF_TOKEN;
                editForm.appendChild(editCsrf);

                const editExpIn = document.createElement('input');
                editExpIn.type = 'date';
                editExpIn.name = ext.status === 'EXTENDED' ? 'approved_expired_at' : 'requested_expired_at';
                editExpIn.value = ext.status === 'EXTENDED'
                    ? (ext.approved_expired || ext.requested_expired || '')
                    : (ext.requested_expired || '');
                editExpIn.title = ext.status === 'EXTENDED' ? 'Tanggal Expired Disetujui' : 'Tanggal Expired Dimohonkan';
                editExpIn.className = 'px-2 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-[11px]';

                const editDoNoIn = document.createElement('input');
                editDoNoIn.type = 'text';
                editDoNoIn.name = 'nomor_do';
                editDoNoIn.value = p.nomor_do || '';
                editDoNoIn.placeholder = 'No. DO';
                editDoNoIn.className = 'px-2 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-[11px]';

                const editReasonIn = document.createElement('input');
                editReasonIn.type = 'text';
                editReasonIn.name = 'reason';
                editReasonIn.value = ext.reason || '';
                editReasonIn.placeholder = 'Alasan perpanjangan';
                editReasonIn.className = 'px-2 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-[11px]';

                const editFileIn = document.createElement('input');
                editFileIn.type = 'file';
                editFileIn.name = 'valid_do_file';
                editFileIn.title = 'Ganti / Upload File Valid DO Perpanjangan (opsional)';
                editFileIn.className = 'text-[11px]';

                const editSaveBtn = document.createElement('button');
                editSaveBtn.type = 'submit';
                editSaveBtn.className = 'btn-apple-tinted !h-8 !px-3 !text-[11px] cursor-pointer';
                editSaveBtn.textContent = 'Simpan Perubahan';

                editForm.appendChild(editExpIn);
                editForm.appendChild(editDoNoIn);
                editForm.appendChild(editReasonIn);
                editForm.appendChild(editFileIn);
                editForm.appendChild(editSaveBtn);
                card.appendChild(editForm);

                if (ext.status !== 'EXTENDED') {
                    const compForm = document.createElement('form');
                    compForm.action = `/core/do/${p.id}/extensions/${ext.id}/complete`;
                    compForm.method = 'POST';
                    compForm.enctype = 'multipart/form-data';
                    compForm.className = 'grid grid-cols-1 sm:grid-cols-4 gap-2 items-end pt-1 border-t border-black/5 dark:border-white/5';

                    const csrfIn = document.createElement('input');
                    csrfIn.type = 'hidden';
                    csrfIn.name = '_token';
                    csrfIn.value = DO_CSRF_TOKEN;
                    compForm.appendChild(csrfIn);

                    const expInput = document.createElement('input');
                    expInput.type = 'date';
                    expInput.name = 'approved_expired_at';
                    expInput.required = true;
                    expInput.value = ext.requested_expired || '';
                    expInput.className = 'px-2 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-[11px]';

                    const doNoIn = document.createElement('input');
                    doNoIn.type = 'text';
                    doNoIn.name = 'nomor_do';
                    doNoIn.value = p.nomor_do || '';
                    doNoIn.placeholder = 'No. DO Perpanjangan';
                    doNoIn.className = 'px-2 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-[11px]';

                    const fileIn = document.createElement('input');
                    fileIn.type = 'file';
                    fileIn.name = 'valid_do_file';
                    fileIn.required = false;
                    fileIn.title = 'Upload Valid DO Perpanjangan (opsional jika hanya perbarui tanggal)';
                    fileIn.className = 'text-[11px]';

                    const submitBtn = document.createElement('button');
                    submitBtn.type = 'submit';
                    submitBtn.className = 'btn-apple-filled !h-8 !px-3 !text-[11px] cursor-pointer';
                    submitBtn.textContent = 'Simpan Valid DO Extend';

                    compForm.appendChild(expInput);
                    compForm.appendChild(doNoIn);
                    compForm.appendChild(fileIn);
                    compForm.appendChild(submitBtn);
                    card.appendChild(compForm);
                }

                histWrap.appendChild(card);
            });
        }
    }

    document.getElementById('modal-do-extension').classList.remove('hidden');
}

function openDoExtensionModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-extension');
    if (!raw) return;
    openDoExtensionModalWithPayload(JSON.parse(raw));
}

function openDoDatesModalWithPayload(p) {
    if (!p) return;
    document.getElementById('form-do-dates').action = `/core/do/${p.id}/dates`;
    document.getElementById('do_dates_proj').textContent = p.project_no || '-';
    document.getElementById('do_dates_nomor_do').value = p.nomor_do || '';
    document.getElementById('do_dates_release').value = p.do_requested_at || '';
    document.getElementById('do_dates_expired').value = p.do_expired_at || '';
    document.getElementById('modal-do-dates').classList.remove('hidden');
}

function openDoDatesModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-dates');
    if (!raw) return;
    openDoDatesModalWithPayload(JSON.parse(raw));
}

let currentDoDetailShipmentId = null;

function openDoDetailModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-detail');
    if (!raw) return;
    openDoDetailModal(JSON.parse(raw));
}

function makeDoDetailBtn(label, iconName, cls, handler) {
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

function openDoDetailModal(d) {
    if (!d) return;
    currentDoDetailShipmentId = String(d.id || '');

    const projLink = document.getElementById('do_detail_proj_link');
    if (projLink) {
        projLink.textContent = d.project_no || '-';
        projLink.href = d.show_url || '#';
    }
    const openProj = document.getElementById('do_detail_open_project');
    if (openProj) openProj.href = d.show_url || '#';

    const srvEl = document.getElementById('do_detail_service_pill');
    if (srvEl) srvEl.textContent = d.service_label || '-';

    const workBadge = document.getElementById('do_detail_work_badge');
    const workDot = document.getElementById('do_detail_work_dot');
    const workLabel = document.getElementById('do_detail_work_label');
    if (workBadge) workBadge.className = `inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold ${d.work_status_badge || ''}`;
    if (workDot) workDot.className = `w-1.5 h-1.5 rounded-full ${d.work_status_dot || ''}`;
    if (workLabel) workLabel.textContent = d.work_status_label || '-';

    const stageEl = document.getElementById('do_detail_stage_badge');
    if (stageEl) stageEl.textContent = d.status_tahap || '-';

    const subEl = document.getElementById('do_detail_subtitle');
    if (subEl) subEl.textContent = `${d.client_name || '-'} · B/L ${d.bl || '-'}`;

    document.getElementById('do_detail_client').textContent = d.client_name || '-';
    document.getElementById('do_detail_bl').textContent = d.bl || '-';
    document.getElementById('do_detail_container').textContent = d.container || '-';
    document.getElementById('do_detail_vendor').textContent = d.vendor_name || '-';
    document.getElementById('do_detail_vessel').textContent = d.vessel || '-';
    document.getElementById('do_detail_email').textContent = d.recipient || 'Email belum diset';

    // Quick action bar
    const actionsBar = document.getElementById('do_detail_actions_bar');
    if (actionsBar) {
        actionsBar.replaceChildren();
        if (!d.is_released) {
            actionsBar.appendChild(makeDoDetailBtn('Rilis DO', 'check-circle', 'btn-apple-filled !h-8 !px-3 !text-[12px] cursor-pointer', () => {
                closeDoModal('modal-do-detail');
                openReleaseModal(d.id, d.project_no, d.bl || '-');
            }));
        }
        actionsBar.appendChild(makeDoDetailBtn('Email DO', 'mail', 'btn-apple-tinted !h-8 !px-3 !text-[12px] cursor-pointer', () => {
            closeDoModal('modal-do-detail');
            openDoEmailModalWithPayload(d.email_payload);
        }));
        actionsBar.appendChild(makeDoDetailBtn('Edit ETA', 'clock', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] cursor-pointer', () => {
            closeDoModal('modal-do-detail');
            openEtaModal(d.id, d.eta_input || '', d.project_no || '-');
        }));
        actionsBar.appendChild(makeDoDetailBtn('Sync API ETA', 'radar', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] text-[#0284c7] dark:text-[#38bdf8] cursor-pointer', function () {
            quickSyncDoEta(d.id, this);
        }));
        if (d.can_edit_dates) {
            actionsBar.appendChild(makeDoDetailBtn('Edit Tgl DO', 'calendar', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] cursor-pointer', () => {
                closeDoModal('modal-do-detail');
                openDoDatesModalWithPayload(d.dates_payload);
            }));
        }
        actionsBar.appendChild(makeDoDetailBtn('Upload Berkas', 'upload', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] cursor-pointer', () => {
            closeDoModal('modal-do-detail');
            openDoDocsModal(d.id, d.project_no || '-', d.extensions || [], d.payment_payload?.do_expired_input || '');
        }));
        actionsBar.appendChild(makeDoDetailBtn('Req Bayar DO', 'wallet', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] cursor-pointer', () => {
            closeDoModal('modal-do-detail');
            openDoPaymentModal(d.id, d.vendor_name || '', d.payment_payload);
        }));
        actionsBar.appendChild(makeDoDetailBtn('Perpanjang DO', 'calendar-plus', 'btn-apple-gray !h-8 !px-2.5 !text-[12px] text-amber-700 dark:text-amber-300 cursor-pointer', () => {
            closeDoModal('modal-do-detail');
            openDoExtensionModalWithPayload(d.extension_payload);
        }));
    }

    // ETA & Alerts
    const etaWrap = document.getElementById('do_detail_eta_wrap');
    if (etaWrap) {
        etaWrap.replaceChildren();
        const etaSpan = document.createElement('span');
        etaSpan.id = 'do_detail_eta_display';
        etaSpan.className = 'font-mono font-semibold text-slate-900 dark:text-white tabular-nums';
        etaSpan.textContent = d.eta_display || 'TBA';
        etaWrap.appendChild(etaSpan);

        if (d.eta_alert_level === 'HIGH') {
            const todoLink = document.createElement('a');
            todoLink.href = d.todos_url || '#';
            todoLink.className = 'inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200 text-[11px] font-semibold hover:underline';
            todoLink.textContent = `HIGH · ${d.eta_h_label || ''} · To-Do`;
            etaWrap.appendChild(todoLink);
        } else if (d.eta_alert_level === 'MEDIUM') {
            const medSpan = document.createElement('span');
            medSpan.className = 'inline-flex items-center px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200 text-[11px] font-semibold';
            medSpan.textContent = `MEDIUM · ${d.eta_h_label || ''}`;
            etaWrap.appendChild(medSpan);
        }
    }

    // Status DO + SPJM
    const doStatusWrap = document.getElementById('do_detail_do_status_wrap');
    if (doStatusWrap) {
        doStatusWrap.replaceChildren();
        const stBadge = document.createElement('span');
        stBadge.className = d.is_released
            ? 'inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300'
            : (d.do_status_label === 'DO PROCESSING'
                ? 'inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300'
                : 'inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-700 dark:bg-white/[0.08] dark:text-slate-200');
        stBadge.textContent = d.do_status_label || 'ANTRIAN DO';
        doStatusWrap.appendChild(stBadge);

        if (d.is_spjm) {
            const spjm = document.createElement('span');
            spjm.className = 'inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200';
            spjm.textContent = 'WAJIB SPJM';
            doStatusWrap.appendChild(spjm);
        }
    }

    document.getElementById('do_detail_nomor_do').textContent = d.nomor_do || '-';
    document.getElementById('do_detail_requested_at').textContent = d.do_requested_display || '-';

    const validWrap = document.getElementById('do_detail_valid_wrap');
    if (validWrap) {
        validWrap.replaceChildren();
        if (d.do_expired_display) {
            const valSpan = document.createElement('span');
            valSpan.className = 'font-mono font-semibold text-slate-900 dark:text-white tabular-nums';
            valSpan.textContent = d.do_expired_display;
            validWrap.appendChild(valSpan);
            if (d.do_expiry_badge) {
                const expBadge = document.createElement('span');
                const toneCls = d.do_expiry_tone === 'danger'
                    ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200'
                    : (d.do_expiry_tone === 'warning'
                        ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200'
                        : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200');
                expBadge.className = `px-1.5 py-0.5 rounded text-[11px] font-semibold font-mono ${toneCls}`;
                expBadge.textContent = d.do_expiry_badge;
                validWrap.appendChild(expBadge);
            }
        } else {
            const emptySpan = document.createElement('span');
            emptySpan.className = d.is_released && !d.is_closed ? 'text-indigo-700 dark:text-indigo-300 font-medium' : 'text-slate-400';
            emptySpan.textContent = d.is_released && !d.is_closed ? 'Tgl Valid DO Wajib Diisi' : '-';
            validWrap.appendChild(emptySpan);
        }
    }

    const custPayRow = document.getElementById('do_detail_customer_pay_row');
    if (custPayRow) custPayRow.classList.toggle('hidden', !d.paid_by_customer_remark);

    // Berkas DO
    const docsHeading = document.getElementById('do_detail_docs_heading');
    if (docsHeading) docsHeading.textContent = `Berkas DO (${d.do_docs_count || 0})`;
    const dlAllLink = document.getElementById('do_detail_download_all_link');
    if (dlAllLink) {
        if (d.download_all_url) {
            dlAllLink.href = d.download_all_url;
            dlAllLink.classList.remove('hidden');
        } else {
            dlAllLink.href = '#';
            dlAllLink.classList.add('hidden');
        }
    }
    const docsList = document.getElementById('do_detail_docs_list');
    if (docsList) {
        docsList.replaceChildren();
        const docs = Array.isArray(d.do_docs_all) ? d.do_docs_all : [];
        if (docs.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'text-[12px] text-slate-400 dark:text-slate-500';
            empty.textContent = 'Belum ada berkas DO yang diunggah.';
            docsList.appendChild(empty);
        } else {
            docs.forEach((doc) => {
                const a = document.createElement('a');
                a.href = doc.download_url;
                a.target = '_blank';
                a.rel = 'noopener noreferrer';
                a.className = 'inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11.5px] font-mono bg-slate-100 text-slate-700 hover:bg-sky-50 hover:text-[#0284c7] dark:bg-white/[0.06] dark:text-slate-200 dark:hover:bg-sky-950/50 border border-black/[0.06] dark:border-white/10 transition-colors';
                const ico = document.createElement('i');
                ico.setAttribute('data-lucide', 'file-down');
                ico.setAttribute('aria-hidden', 'true');
                ico.className = 'w-3.5 h-3.5 shrink-0';
                const txt = document.createElement('span');
                txt.textContent = `[${doc.category}] ${doc.title}`;
                a.appendChild(ico);
                a.appendChild(txt);
                docsList.appendChild(a);
            });
        }
    }

    // Payments
    const payList = document.getElementById('do_detail_payments_list');
    if (payList) {
        payList.replaceChildren();
        const payments = Array.isArray(d.payments) ? d.payments : [];
        if (payments.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'text-[12px] text-slate-400 dark:text-slate-500';
            empty.textContent = 'Belum ada pengajuan pembayaran.';
            payList.appendChild(empty);
        } else {
            payments.forEach((pay) => {
                const row = document.createElement('div');
                row.className = 'rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-[11.5px] font-mono';
                const left = document.createElement('div');
                left.className = 'min-w-0 truncate text-slate-700 dark:text-slate-200';
                left.textContent = `${pay.is_extension ? '[Extend] ' : ''}${pay.request_no} (${pay.option_label}) · ${pay.amount_formatted}`;
                const right = document.createElement('div');
                right.className = 'flex items-center gap-1.5 shrink-0';
                const statusBadge = document.createElement('span');
                statusBadge.className = 'font-bold text-slate-900 dark:text-white';
                statusBadge.textContent = pay.status;
                right.appendChild(statusBadge);
                if (pay.invoice_url) {
                    const invLink = document.createElement('a');
                    invLink.href = pay.invoice_url;
                    invLink.target = '_blank';
                    invLink.rel = 'noopener noreferrer';
                    invLink.className = 'px-1.5 py-0.5 rounded bg-sky-100 text-[#0284c7] dark:bg-sky-950/50 dark:text-sky-300 hover:underline';
                    invLink.textContent = 'Invoice';
                    right.appendChild(invLink);
                }
                if (pay.proof_url) {
                    const proofLink = document.createElement('a');
                    proofLink.href = pay.proof_url;
                    proofLink.target = '_blank';
                    proofLink.rel = 'noopener noreferrer';
                    proofLink.className = 'px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 hover:underline';
                    proofLink.textContent = 'Bukti Bayar ↓';
                    right.appendChild(proofLink);
                }
                row.appendChild(left);
                row.appendChild(right);
                payList.appendChild(row);
            });
        }
    }

    // Traffic Expenses Proofs on DO
    const trfExpList = document.getElementById('do_detail_traffic_expenses_list');
    if (trfExpList) {
        trfExpList.replaceChildren();
        const tExps = Array.isArray(d.traffic_expenses) ? d.traffic_expenses : [];
        if (tExps.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'text-[12px] text-slate-400 dark:text-slate-500';
            empty.textContent = 'Belum ada pengajuan pembayaran biaya Traffic.';
            trfExpList.appendChild(empty);
        } else {
            tExps.forEach((exp) => {
                const row = document.createElement('div');
                row.className = 'rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-[11.5px] font-mono';
                const left = document.createElement('div');
                left.className = 'min-w-0 truncate text-slate-700 dark:text-slate-200';
                left.textContent = `${exp.request_no} (${exp.category}) · ${exp.amount_formatted}`;
                const right = document.createElement('div');
                right.className = 'flex items-center gap-1.5 shrink-0';
                const badge = document.createElement('span');
                badge.className = 'font-bold text-slate-900 dark:text-white';
                badge.textContent = exp.status;
                right.appendChild(badge);
                if (exp.proof_url) {
                    const proofLink = document.createElement('a');
                    proofLink.href = exp.proof_url;
                    proofLink.target = '_blank';
                    proofLink.rel = 'noopener noreferrer';
                    proofLink.className = 'px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 hover:underline';
                    proofLink.textContent = 'Bukti Bayar Traffic ↓';
                    right.appendChild(proofLink);
                }
                row.appendChild(left);
                row.appendChild(right);
                trfExpList.appendChild(row);
            });
        }
    }

    // Extensions
    const extList = document.getElementById('do_detail_extensions_list');
    if (extList) {
        extList.replaceChildren();
        const exts = Array.isArray(d.extensions) ? d.extensions : [];
        if (exts.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'text-[12px] text-slate-400 dark:text-slate-500';
            empty.textContent = 'Belum ada riwayat perpanjangan DO.';
            extList.appendChild(empty);
        } else {
            exts.forEach((ext) => {
                const row = document.createElement('div');
                row.className = 'rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] px-3 py-2 flex items-center justify-between gap-2 text-[11.5px] font-mono';
                const left = document.createElement('div');
                left.className = 'min-w-0 truncate text-slate-700 dark:text-slate-200';
                left.textContent = `Extend #${ext.no} · s/d ${ext.status === 'EXTENDED' ? ext.approved_display : ext.requested_display}`;
                const right = document.createElement('span');
                right.className = 'font-bold text-amber-700 dark:text-amber-300 shrink-0';
                right.textContent = ext.status;
                row.appendChild(left);
                row.appendChild(right);
                extList.appendChild(row);
            });
        }
    }

    // Footer PDF links
    document.getElementById('do_detail_pdf_request').href = d.pdf_do_request || '#';
    document.getElementById('do_detail_pdf_tugas_do').href = d.pdf_surat_tugas_do || '#';
    const spjmLink = document.getElementById('do_detail_pdf_tugas_spjm');
    spjmLink.href = d.pdf_surat_tugas_spjm || '#';
    spjmLink.classList.toggle('!text-rose-700', Boolean(d.is_spjm));
    spjmLink.classList.toggle('dark:!text-rose-400', Boolean(d.is_spjm));

    document.getElementById('modal-do-detail').classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}
</script>
@endsection
