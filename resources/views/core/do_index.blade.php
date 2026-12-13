@extends('layouts.app')

@section('title', 'Delivery Order (DO) Management')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Delivery Order (DO) Management"
        subtitle="Email DO pelayaran dengan body & subjek editable + multi-CC, jadwal ETA, bundel dokumen PDF, Surat Tugas DO & SPJM, serta pengajuan pembayaran."
        badge="DO Release & Free Time"
        badge-tone="amber"
        :breadcrumbs="[
            ['label' => 'Operations'],
            ['label' => 'Delivery Order (DO)'],
        ]"
    >
        <x-slot name="actions">
            <x-contextual-email-trigger account-code="do" linked-module="do" linkable-type="App\Models\Shipment" label="Email Center DO" />
            <a href="{{ route('core.document.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Shipment Orders</span>
            </a>
            <x-action-menu label="Lainnya" size="md" :width="235">
                <a href="{{ route('reports.workflow-kpi.index') }}" class="action-menu-item">
                    <i data-lucide="bar-chart-3" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                    <span>Operational KPI &amp; SLA</span>
                </a>
                <a href="{{ route('crm.index') }}" class="action-menu-item">
                    <i data-lucide="building-2" class="w-4 h-4 text-emerald-500 shrink-0"></i>
                    <span>Daftar Customer &amp; KYC</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    {{-- Enterprise KPI Summary Strip DO --}}
    @php
        $doKpiTotal = (int) ($doSummary['total_active'] ?? $shipments->total());
        $doKpiPending = (int) ($doSummary['pending_count'] ?? 0);
        $doKpiReleased = (int) ($doSummary['released_count'] ?? 0);
        $doKpiSpjm = (int) ($doSummary['spjm_count'] ?? 0);
        $doKpiAlert = (int) ($doSummary['alert_count'] ?? 0);
    @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-[12px]">
        <a href="{{ route('core.do.index') }}"
           class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] p-4 shadow-2xs hover:border-[#0284c7]/40 transition-colors">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400 font-medium">
                <span>Total Antrian DO Aktif</span>
                <i data-lucide="layers" class="w-4 h-4 text-[#0284c7]"></i>
            </div>
            <div class="mt-1.5 text-2xl font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ number_format($doKpiTotal) }}</div>
            <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Semua proyek PIB &amp; PEB berjalan</div>
        </a>
        <a href="{{ route('core.do.index', array_merge(request()->except('status_do', 'page'), ['status_do' => 'REQUESTED'])) }}"
           class="rounded-2xl bg-white dark:bg-[#1C1C1E] border {{ request('status_do') === 'REQUESTED' ? 'border-amber-500 ring-1 ring-amber-500/30' : 'border-black/[0.08] dark:border-white/[0.1]' }} p-4 shadow-2xs hover:border-amber-400 transition-colors">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400 font-medium">
                <span>Dalam Proses Penebusan</span>
                <i data-lucide="clock" class="w-4 h-4 text-amber-500"></i>
            </div>
            <div class="mt-1.5 text-2xl font-bold text-amber-600 dark:text-amber-400 font-mono tabular-nums">{{ number_format($doKpiPending) }}</div>
            <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Menunggu email / pembayaran / rilis DO</div>
        </a>
        <a href="{{ route('core.do.index', array_merge(request()->except('status_do', 'page'), ['status_do' => 'RELEASED'])) }}"
           class="rounded-2xl bg-white dark:bg-[#1C1C1E] border {{ request('status_do') === 'RELEASED' ? 'border-emerald-500 ring-1 ring-emerald-500/30' : 'border-black/[0.08] dark:border-white/[0.1]' }} p-4 shadow-2xs hover:border-emerald-400 transition-colors">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400 font-medium">
                <span>DO Released (Valid)</span>
                <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-500"></i>
            </div>
            <div class="mt-1.5 text-2xl font-bold text-emerald-600 dark:text-emerald-400 font-mono tabular-nums">{{ number_format($doKpiReleased) }}</div>
            <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">DO resmi terbit &amp; siap pengeluaran</div>
        </a>
        <a href="{{ route('core.do.index', array_merge(request()->except('status_do', 'page'), ['status_do' => 'SPJM'])) }}"
           class="rounded-2xl bg-white dark:bg-[#1C1C1E] border {{ request('status_do') === 'SPJM' ? 'border-rose-500 ring-1 ring-rose-500/30' : 'border-black/[0.08] dark:border-white/[0.1]' }} p-4 shadow-2xs hover:border-rose-400 transition-colors">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400 font-medium">
                <span>Valid Alert &amp; SPJM</span>
                <i data-lucide="shield-alert" class="w-4 h-4 text-rose-500"></i>
            </div>
            <div class="mt-1.5 flex items-baseline gap-2">
                <span class="text-2xl font-bold text-rose-600 dark:text-rose-400 font-mono tabular-nums">{{ number_format($doKpiAlert) }}</span>
                <span class="px-2 py-0.5 rounded-full text-[10.5px] font-semibold bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300 font-mono">SPJM: {{ $doKpiSpjm }}</span>
            </div>
            <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Expired/Alert &le;3h &amp; Jalur Merah</div>
        </a>
    </div>

    {{-- Peringatan Operasional Free Time & SPJM (Tenang & Terintegrasi) --}}
    <div class="rounded-xl bg-amber-50/70 dark:bg-amber-950/20 border border-amber-200/80 dark:border-amber-800/40 px-4 py-3 text-[13px] text-amber-900 dark:text-amber-200 flex items-start gap-3">
        <i data-lucide="alert-triangle" aria-hidden="true" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5"></i>
        <p class="leading-relaxed">
            <strong class="font-semibold">Monitoring Free Time &amp; SPJM:</strong> Kontainer wajib ditebus sebelum masa free time habis. Jika proyek berstatus <strong class="font-semibold">SPJM / Jalur Merah</strong>, terbitkan Surat Tugas SPJM untuk tim lapangan.
        </p>
    </div>

    {{-- Monitoring Masa Berlaku Valid DO (Neutral Surface + Grouped Inset List, Tanpa Card Nesting) --}}
    @php
        $summaryExpired = (int) ($validDoSummary['expired_count'] ?? 0);
        $summaryCritical = (int) ($validDoSummary['critical_count'] ?? 0);
        $summaryWarning = (int) ($validDoSummary['warning_count'] ?? 0);
        $summaryMissing = (int) ($validDoSummary['missing_date_count'] ?? 0);
        $hasValidDoAlert = ($summaryExpired + $summaryCritical + $summaryWarning + $summaryMissing) > 0;
        $activeValidStatus = request('valid_do_status');
    @endphp
    <section aria-labelledby="valid-do-monitoring-heading" class="rounded-2xl bg-white dark:bg-[#1C1C1E] border {{ $hasValidDoAlert ? 'border-rose-200/90 dark:border-rose-900/60' : 'border-black/[0.08] dark:border-white/[0.1]' }} shadow-2xs p-4 sm:p-5 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex items-start gap-3 min-w-0">
                <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $hasValidDoAlert ? 'bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-400' : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-400' }}">
                    <i data-lucide="{{ $hasValidDoAlert ? 'alarm-clock' : 'shield-check' }}" aria-hidden="true" class="w-4 h-4"></i>
                </div>
                <div class="min-w-0">
                    <h2 id="valid-do-monitoring-heading" class="text-[14px] font-semibold text-slate-900 dark:text-white leading-snug">
                        Monitoring Masa Berlaku Valid DO &amp; Persiapan Perpanjangan DO
                    </h2>
                    <p class="text-[12px] text-slate-600 dark:text-slate-400 mt-0.5 leading-relaxed">
                        Tanggal Valid DO wajib dicatat saat upload Valid DO agar tim siap mengajukan perpanjangan DO sebelum masa berlaku habis.
                    </p>
                </div>
            </div>

            {{-- Horizontal Snap Pill Strip on Mobile / Clean Filter Pills on Desktop --}}
            <div class="flex items-center gap-2 overflow-x-auto snap-x pb-1 lg:pb-0 text-[12px] font-medium tabular-nums shrink-0">
                <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'expired'])) }}"
                   class="snap-start inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] {{ $activeValidStatus === 'expired' ? 'bg-rose-600 text-white border-rose-600 font-semibold' : ($summaryExpired > 0 ? 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-100 dark:bg-rose-950/40 dark:text-rose-200 dark:border-rose-800/60' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100 dark:bg-white/[0.04] dark:text-slate-300 dark:border-white/10') }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeValidStatus === 'expired' ? 'bg-white' : ($summaryExpired > 0 ? 'bg-rose-500' : 'bg-slate-400') }}" aria-hidden="true"></span>
                    <span>Expired: {{ $summaryExpired }}</span>
                </a>
                <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'expiring'])) }}"
                   class="snap-start inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] {{ $activeValidStatus === 'expiring' ? 'bg-amber-600 text-white border-amber-600 font-semibold' : ($summaryCritical > 0 ? 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-100 dark:bg-rose-950/40 dark:text-rose-200 dark:border-rose-800/60' : ($summaryWarning > 0 ? 'bg-amber-50 text-amber-900 border-amber-200 hover:bg-amber-100 dark:bg-amber-950/40 dark:text-amber-200 dark:border-amber-800/60' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100 dark:bg-white/[0.04] dark:text-slate-300 dark:border-white/10')) }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeValidStatus === 'expiring' ? 'bg-white' : ($summaryCritical > 0 ? 'bg-rose-500' : ($summaryWarning > 0 ? 'bg-amber-500' : 'bg-slate-400')) }}" aria-hidden="true"></span>
                    <span>Alert &le; H-5: {{ $summaryCritical + $summaryWarning }} (Merah H-2: {{ $summaryCritical }} &bull; Kuning: {{ $summaryWarning }})</span>
                </a>
                @if($summaryMissing > 0)
                    <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'missing_date'])) }}"
                       class="snap-start inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] {{ $activeValidStatus === 'missing_date' ? 'bg-indigo-600 text-white border-indigo-600 font-semibold' : 'bg-indigo-50 text-indigo-800 border-indigo-200 hover:bg-indigo-100 dark:bg-indigo-950/40 dark:text-indigo-200 dark:border-indigo-800/60' }}">
                        <span>Tanpa Tgl Valid: {{ $summaryMissing }}</span>
                    </a>
                @endif
                @if($activeValidStatus)
                    <a href="{{ route('core.do.index', request()->except('valid_do_status', 'page')) }}"
                       class="snap-start inline-flex items-center gap-1 min-h-[36px] px-2.5 py-1.5 rounded-xl text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/[0.08] transition-colors whitespace-nowrap shrink-0">
                        <i data-lucide="x" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Reset</span>
                    </a>
                @endif
            </div>
        </div>

        @if(($expiringDoAlerts ?? collect())->isNotEmpty())
            <div class="rounded-xl border border-black/[0.08] dark:border-white/[0.1] divide-y divide-black/[0.06] dark:divide-white/[0.08] overflow-hidden bg-slate-50/60 dark:bg-white/[0.02]">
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
                            'current_expired' => $alertShp->do_expired_at->format('d/m/Y H:i'),
                            'default_next_expired' => $alertShp->do_expired_at->copy()->addDays(5)->format('Y-m-d\TH:i'),
                            'recipient' => (string) $alertRecipient,
                            'vendor_name' => (string) ($alertShp->shippingVendor?->name ?? 'Pelayaran'),
                            'client_name' => (string) ($alertShp->client?->nama_perusahaan ?? $alertShp->client?->name ?? 'Customer'),
                            'extensions' => ($alertShp->doExtensions ?? collect())->sortBy('extension_no')->map(fn ($ext) => [
                                'id' => (string) $ext->id,
                                'no' => (int) $ext->extension_no,
                                'status' => (string) $ext->status,
                                'requested_expired' => $ext->requested_expired_at ? $ext->requested_expired_at->format('Y-m-d\TH:i') : '',
                                'requested_display' => $ext->requested_expired_at ? $ext->requested_expired_at->format('d/m/Y H:i') : '-',
                                'approved_expired' => $ext->approved_expired_at ? $ext->approved_expired_at->format('Y-m-d\TH:i') : '',
                                'approved_display' => $ext->approved_expired_at ? $ext->approved_expired_at->format('d/m/Y H:i') : '-',
                                'reason' => (string) ($ext->reason ?? ''),
                                'valid_do_uploaded' => !empty($ext->valid_do_file_path),
                            ])->values()->all(),
                        ];
                        $alertExtPayloadJson = htmlspecialchars(json_encode($alertExtPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    @endphp
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 px-3.5 py-2.5">
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex items-center gap-2 flex-wrap">
                                <a href="{{ route('core.document.show', $alertShp->id) }}" class="font-mono font-semibold text-[13px] text-[#0284c7] dark:text-[#38bdf8] hover:underline tabular-nums">{{ $alertShp->project_no }}</a>
                                @php $isCriticalH2 = $isPastAlert || $hoursLeft <= 48; @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold tabular-nums {{ $isCriticalH2 ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200' : 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200' }}">
                                    {{ $isPastAlert ? 'EXPIRED (MERAH)' : ($hoursLeft <= 48 ? "KRITIS H-2 ({$hoursLeft}j)" : 'ALERT H-' . max(3, (int) ceil($hoursLeft / 24))) }}
                                </span>
                            </div>
                            <div class="text-[12px] text-slate-600 dark:text-slate-300 truncate">
                                {{ $alertShp->client?->nama_perusahaan ?? $alertShp->client?->name ?? 'Customer' }} &bull; Valid DO s/d <strong class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">{{ $alertShp->do_expired_at->format('d/m/Y H:i') }}</strong>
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
        $hasDoAnyFilter = collect([
            'search', 'q', 'work_status', 'jenis', 'status_do', 'vendor_id', 'valid_do_status', 'eta_alert',
            'filter_project', 'filter_client', 'filter_vessel_email', 'eta_from', 'eta_to',
            'filter_nomor_do', 'filter_do_docs', 'filter_payment_status',
        ])->contains(fn ($k) => request()->filled($k));
        $doCurrentPerPage = (int) request('per_page', 10);
    @endphp
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] shadow-2xs overflow-hidden flex flex-col">
        {{-- Segmented Tab Status Pekerjaan DO (Semua / Draft / Di Proses / Selesai) --}}
        <div class="px-4 sm:px-5 pt-3.5 pb-2.5 border-b border-black/[0.06] dark:border-white/[0.08] bg-slate-50/60 dark:bg-white/[0.02] flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar text-[12px] font-semibold">
                <a href="{{ route('core.do.index', request()->except('work_status', 'page')) }}"
                   class="inline-flex items-center gap-1.5 min-h-[34px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeDoWorkStatus === '' ? 'bg-[#0284c7] text-white border-[#0284c7] shadow-2xs' : 'bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200 border-black/10 dark:border-white/15 hover:bg-slate-100 dark:hover:bg-white/10' }}">
                    <span>Semua</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10.5px] font-mono tabular-nums {{ $activeDoWorkStatus === '' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300' }}">{{ number_format((int) ($doCounts['all'] ?? 0)) }}</span>
                </a>
                <a href="{{ route('core.do.index', array_merge(request()->except('work_status', 'page'), ['work_status' => 'DRAFT'])) }}"
                   class="inline-flex items-center gap-1.5 min-h-[34px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeDoWorkStatus === 'DRAFT' ? 'bg-slate-800 dark:bg-slate-100 text-white dark:text-slate-900 border-slate-800 dark:border-slate-100 shadow-2xs' : 'bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200 border-black/10 dark:border-white/15 hover:bg-slate-100 dark:hover:bg-white/10' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeDoWorkStatus === 'DRAFT' ? 'bg-slate-300 dark:bg-slate-600' : 'bg-slate-400' }}"></span>
                    <span>Draft</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10.5px] font-mono tabular-nums {{ $activeDoWorkStatus === 'DRAFT' ? 'bg-white/20 dark:bg-black/10' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300' }}">{{ number_format((int) ($doCounts['draft'] ?? 0)) }}</span>
                </a>
                <a href="{{ route('core.do.index', array_merge(request()->except('work_status', 'page'), ['work_status' => 'PROSES'])) }}"
                   class="inline-flex items-center gap-1.5 min-h-[34px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeDoWorkStatus === 'PROSES' ? 'bg-amber-600 text-white border-amber-600 shadow-2xs' : 'bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200 border-black/10 dark:border-white/15 hover:bg-amber-50 dark:hover:bg-amber-950/30' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeDoWorkStatus === 'PROSES' ? 'bg-white' : 'bg-amber-500' }}"></span>
                    <span>Di Proses</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10.5px] font-mono tabular-nums {{ $activeDoWorkStatus === 'PROSES' ? 'bg-white/20 text-white' : 'bg-amber-50 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300' }}">{{ number_format((int) ($doCounts['proses'] ?? 0)) }}</span>
                </a>
                <a href="{{ route('core.do.index', array_merge(request()->except('work_status', 'page'), ['work_status' => 'SELESAI'])) }}"
                   class="inline-flex items-center gap-1.5 min-h-[34px] px-3 py-1 rounded-xl border transition-colors whitespace-nowrap {{ $activeDoWorkStatus === 'SELESAI' ? 'bg-emerald-600 text-white border-emerald-600 shadow-2xs' : 'bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200 border-black/10 dark:border-white/15 hover:bg-emerald-50 dark:hover:bg-emerald-950/30' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeDoWorkStatus === 'SELESAI' ? 'bg-white' : 'bg-emerald-500' }}"></span>
                    <span>Selesai</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10.5px] font-mono tabular-nums {{ $activeDoWorkStatus === 'SELESAI' ? 'bg-white/20 text-white' : 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300' }}">{{ number_format((int) ($doCounts['selesai'] ?? 0)) }}</span>
                </a>
            </div>
            <span class="text-[11px] text-slate-500 dark:text-slate-400">Semua pekerjaan DO ditampilkan (termasuk Draft &amp; Selesai). Filter tersedia di setiap kolom tabel.</span>
        </div>

        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0">
                <h2 class="font-semibold text-[14px] text-slate-900 dark:text-white truncate">Antrian Shipment Tim DO</h2>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] bg-slate-100 dark:bg-white/[0.08] text-slate-700 dark:text-slate-200 font-mono font-medium tabular-nums shrink-0">{{ $shipments->total() }} Data</span>
            </div>
            <form id="do-filter-form" method="GET" action="{{ route('core.do.index') }}" class="flex flex-wrap items-center gap-2 text-[12px]">
                @if(request()->filled('eta_alert'))
                    <input type="hidden" name="eta_alert" value="{{ request('eta_alert') }}">
                @endif
                <div class="relative min-w-[220px] sm:w-[270px]">
                    <i data-lucide="search" aria-hidden="true" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="text"
                           name="search"
                           value="{{ request('search', request('q')) }}"
                           placeholder="Cari Global (Proyek, B/L, DO, Pelayaran, Klien)..."
                           class="w-full min-h-[44px] sm:min-h-[38px] pl-8 pr-3 py-1.5 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <select name="per_page" aria-label="Baris per halaman" onchange="this.form.submit()" class="min-h-[44px] sm:min-h-[38px] px-2.5 py-1.5 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] font-mono tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    @foreach([10, 25, 50, 100] as $pp)
                        <option value="{{ $pp }}" {{ $doCurrentPerPage === $pp ? 'selected' : '' }}>{{ $pp }} / hal</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-apple-tinted !min-h-[38px] !px-3 !text-[12px] cursor-pointer">
                    <i data-lucide="search" class="w-3.5 h-3.5"></i>
                    <span>Cari</span>
                </button>
                @if($hasDoAnyFilter)
                    <a href="{{ route('core.do.index') }}" class="inline-flex items-center gap-1 min-h-[38px] px-2.5 rounded-xl text-[12px] font-medium text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/[0.08] transition-colors whitespace-nowrap">
                        <i data-lucide="rotate-ccw" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Reset</span>
                    </a>
                @endif
            </form>
        </div>

        <div class="table-responsive overflow-x-auto flex-1">
            <table class="w-full min-w-[1220px] text-left text-[13px]">
                <thead class="text-[11px] font-semibold text-slate-600 dark:text-slate-300 bg-slate-50/80 dark:bg-white/[0.03] border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Status Kerja</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">No. Proyek &amp; B/L</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Pelayaran &amp; ETA</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Status DO &amp; SPJM</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Dokumen &amp; Pembayaran</th>
                        <th scope="col" class="py-3 px-4 text-right whitespace-nowrap">Aksi</th>
                    </tr>
                    <tr class="table-filter-row bg-slate-100/70 dark:bg-white/[0.02] border-t border-black/[0.05] dark:border-white/[0.06] text-[11px] font-normal align-top">
                        <th class="p-2 min-w-[130px] align-top">
                            <div class="flex flex-col gap-1.5 min-w-0">
                                <select name="work_status" form="do-filter-form" aria-label="Filter Status Kerja DO" onchange="this.form.submit()"
                                        class="block w-full min-w-0 h-8 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                    <option value="">Semua Status</option>
                                    <option value="DRAFT" {{ $activeDoWorkStatus === 'DRAFT' ? 'selected' : '' }}>Draft</option>
                                    <option value="PROSES" {{ $activeDoWorkStatus === 'PROSES' ? 'selected' : '' }}>Di Proses</option>
                                    <option value="SELESAI" {{ $activeDoWorkStatus === 'SELESAI' ? 'selected' : '' }}>Selesai</option>
                                </select>
                            </div>
                        </th>
                        <th class="p-2 min-w-[230px] align-top">
                            <div class="flex flex-col gap-1.5 min-w-0">
                                <input type="text" name="filter_project" form="do-filter-form" value="{{ request('filter_project') }}" placeholder="Filter Proyek / B/L / Kont..." aria-label="Filter No. Proyek atau B/L"
                                       class="block w-full min-w-0 h-8 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                <div class="grid grid-cols-2 gap-1.5 min-w-0">
                                    <input type="text" name="filter_client" form="do-filter-form" value="{{ request('filter_client') }}" placeholder="Filter Klien..." aria-label="Filter Nama Klien"
                                           class="block w-full min-w-0 h-7 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                    <select name="jenis" form="do-filter-form" aria-label="Filter Jenis Layanan" onchange="this.form.submit()"
                                            class="block w-full min-w-0 h-7 px-1.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                        <option value="">PIB &amp; PEB</option>
                                        <option value="IMPORT" {{ request('jenis') === 'IMPORT' ? 'selected' : '' }}>BC 2.0 PIB</option>
                                        <option value="EXPORT" {{ request('jenis') === 'EXPORT' ? 'selected' : '' }}>BC 3.0 PEB</option>
                                    </select>
                                </div>
                            </div>
                        </th>
                        <th class="p-2 min-w-[260px] align-top">
                            <div class="flex flex-col gap-1.5 min-w-0">
                                <select name="vendor_id" form="do-filter-form" aria-label="Filter Maskapai Pelayaran" onchange="this.form.submit()"
                                        class="block w-full min-w-0 h-8 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                    <option value="">Semua Pelayaran</option>
                                    @foreach($vendors as $v)
                                        <option value="{{ $v->id }}" {{ request('vendor_id') == $v->id ? 'selected' : '' }}>{{ $v->name }}</option>
                                    @endforeach
                                </select>
                                <input type="text" name="filter_vessel_email" form="do-filter-form" value="{{ request('filter_vessel_email') }}" placeholder="Kapal / Email Pelayaran..." aria-label="Filter Kapal atau Email Pelayaran"
                                       class="block w-full min-w-0 h-7 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                <div class="grid grid-cols-2 gap-1.5 min-w-0">
                                    <input type="date" name="eta_from" form="do-filter-form" value="{{ request('eta_from') }}" title="ETA Dari" aria-label="ETA Dari"
                                           class="block w-full min-w-0 h-7 px-1.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[10.5px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                    <input type="date" name="eta_to" form="do-filter-form" value="{{ request('eta_to') }}" title="ETA Sampai" aria-label="ETA Sampai"
                                           class="block w-full min-w-0 h-7 px-1.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[10.5px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                </div>
                            </div>
                        </th>
                        <th class="p-2 min-w-[215px] align-top">
                            <div class="flex flex-col gap-1.5 min-w-0">
                                <select name="status_do" form="do-filter-form" aria-label="Filter Status DO" onchange="this.form.submit()"
                                        class="block w-full min-w-0 h-8 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                    <option value="">Semua Status DO</option>
                                    <option value="PENDING" {{ request('status_do') === 'PENDING' ? 'selected' : '' }}>Menunggu Request DO</option>
                                    <option value="REQUESTED" {{ request('status_do') === 'REQUESTED' ? 'selected' : '' }}>DO Processing / Email Terkirim</option>
                                    <option value="RELEASED" {{ request('status_do') === 'RELEASED' ? 'selected' : '' }}>DO Released</option>
                                    <option value="SPJM" {{ request('status_do') === 'SPJM' ? 'selected' : '' }}>Wajib SPJM / Jalur Merah</option>
                                </select>
                                <input type="text" name="filter_nomor_do" form="do-filter-form" value="{{ request('filter_nomor_do') }}" placeholder="Filter No. DO..." aria-label="Filter Nomor DO"
                                       class="block w-full min-w-0 h-7 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                <select name="valid_do_status" form="do-filter-form" aria-label="Filter Masa Berlaku Valid DO" onchange="this.form.submit()"
                                        class="block w-full min-w-0 h-7 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                    <option value="">Semua Masa Berlaku DO</option>
                                    <option value="expiring" {{ request('valid_do_status') === 'expiring' ? 'selected' : '' }}>Alert (&le; H-5 / Merah &le; H-2)</option>
                                    <option value="expired" {{ request('valid_do_status') === 'expired' ? 'selected' : '' }}>Sudah Expired</option>
                                    <option value="missing_date" {{ request('valid_do_status') === 'missing_date' ? 'selected' : '' }}>Rilis Tanpa Tgl Valid</option>
                                </select>
                            </div>
                        </th>
                        <th class="p-2 min-w-[210px] align-top">
                            <div class="flex flex-col gap-1.5 min-w-0">
                                <select name="filter_do_docs" form="do-filter-form" aria-label="Filter Berkas DO" onchange="this.form.submit()"
                                        class="block w-full min-w-0 h-8 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                                    <option value="">Semua Berkas DO</option>
                                    <option value="HAS_DOCS" {{ request('filter_do_docs') === 'HAS_DOCS' ? 'selected' : '' }}>Sudah Ada Berkas</option>
                                    <option value="NO_DOCS" {{ request('filter_do_docs') === 'NO_DOCS' ? 'selected' : '' }}>Belum Ada Berkas</option>
                                    <option value="INVOICE_DO" {{ request('filter_do_docs') === 'INVOICE_DO' ? 'selected' : '' }}>Invoice DO</option>
                                    <option value="VALID_DO" {{ request('filter_do_docs') === 'VALID_DO' ? 'selected' : '' }}>Valid DO Resmi</option>
                                    <option value="EXTENSION_INVOICE" {{ request('filter_do_docs') === 'EXTENSION_INVOICE' ? 'selected' : '' }}>Invoice Perpanjangan</option>
                                    <option value="EXTENSION_DO" {{ request('filter_do_docs') === 'EXTENSION_DO' ? 'selected' : '' }}>Valid DO Perpanjangan</option>
                                    <option value="OTHER" {{ request('filter_do_docs') === 'OTHER' ? 'selected' : '' }}>Dokumen Lainnya</option>
                                </select>
                                <select name="filter_payment_status" form="do-filter-form" aria-label="Filter Pembayaran DO" onchange="this.form.submit()"
                                        class="block w-full min-w-0 h-7 px-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[11px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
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
                        </th>
                        <th class="p-2 min-w-[130px] text-right align-top">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                <button type="submit" form="do-filter-form" class="h-8 px-3 rounded-lg bg-[#0284c7] hover:bg-[#0369a1] text-white text-[11px] font-semibold cursor-pointer whitespace-nowrap">
                                    Filter
                                </button>
                                @if($hasDoAnyFilter)
                                    <a href="{{ route('core.do.index') }}" class="inline-flex items-center justify-center h-8 px-2.5 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-600 dark:text-slate-300 text-[11px] font-medium hover:bg-slate-100 whitespace-nowrap">
                                        Reset
                                    </a>
                                @endif
                            </div>
                        </th>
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
                            $etaInputVal = $shp->eta_date ? $shp->eta_date->format('Y-m-d\TH:i') : now()->addDays(2)->format('Y-m-d\TH:i');
                            $isSpjm = (bool) $shp->spjm_received || strtoupper((string) $shp->customs_channel) === 'MERAH';
                            $vesselLabel = trim(($shp->nama_kapal ?? '') . ($shp->voyage_no ? ' / ' . $shp->voyage_no : '')) ?: ($shp->vessel_name ?? '-');
                            $doEmailPayload = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->project_no ?? '-'),
                                'recipient' => (string) $defaultRecipient,
                                'bl' => (string) ($shp->nomor_bl_awb ?? ''),
                                'eta' => (string) $etaInputVal,
                                'eta_display' => $shp->eta_date ? $shp->eta_date->format('d/m/Y H:i') : '-',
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
                                'requested_expired' => $ext->requested_expired_at ? $ext->requested_expired_at->format('Y-m-d\TH:i') : '',
                                'requested_display' => $ext->requested_expired_at ? $ext->requested_expired_at->format('d/m/Y H:i') : '-',
                                'approved_expired' => $ext->approved_expired_at ? $ext->approved_expired_at->format('Y-m-d\TH:i') : '',
                                'approved_display' => $ext->approved_expired_at ? $ext->approved_expired_at->format('d/m/Y H:i') : '-',
                                'reason' => (string) ($ext->reason ?? ''),
                                'valid_do_uploaded' => !empty($ext->valid_do_file_path),
                            ])->values()->all();

                            $doPaymentPayload = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->project_no ?? '-'),
                                'vendor_name' => (string) ($shp->shippingVendor?->name ?? ''),
                                'client_name' => (string) ($shp->client?->nama_perusahaan ?? $shp->client?->name ?? 'Customer'),
                                'client_email' => (string) ($shp->client?->email ?? ''),
                                'do_expired_input' => $shp->do_expired_at ? $shp->do_expired_at->format('Y-m-d\TH:i') : '',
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
                                'current_expired' => $shp->do_expired_at ? $shp->do_expired_at->format('d/m/Y H:i') : 'Belum diset',
                                'default_next_expired' => ($shp->do_expired_at ? $shp->do_expired_at->copy()->addDays(5) : now()->addDays(7))->format('Y-m-d\TH:i'),
                                'recipient' => (string) $defaultRecipient,
                                'vendor_name' => (string) ($shp->shippingVendor?->name ?? 'Pelayaran'),
                                'client_name' => (string) ($shp->client?->nama_perusahaan ?? $shp->client?->name ?? 'Customer'),
                                'extensions' => $extensionsSummary,
                            ];
                            $doExtensionPayloadJson = htmlspecialchars(json_encode($doExtensionPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                        @endphp
                        @php $doWorkMeta = $shp->do_work_status_meta; @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02] transition-colors align-top">
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $doWorkMeta['badge_class'] }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $doWorkMeta['dot_class'] }}"></span>
                                    <span>{{ $doWorkMeta['label'] }}</span>
                                </span>
                                <div class="text-[10.5px] font-mono text-slate-500 dark:text-slate-400 mt-1">{{ $shp->status_tahap ?? 'DRAFT' }}</div>
                            </td>
                            <td class="py-3.5 px-4 min-w-[200px]">
                                <div class="flex flex-wrap items-center gap-1.5 font-mono">
                                    <a href="{{ route('core.document.show', $shp->id) }}" class="font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline tabular-nums">{{ $shp->project_no }}</a>
                                    @if($shp->jenis_layanan === 'EKSPORT_BC30')
                                        <span class="px-1.5 py-0.5 rounded-md text-[11px] font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-800/50">BC 3.0 PEB</span>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded-md text-[11px] font-semibold bg-sky-50 text-[#0284c7] dark:bg-sky-950/50 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/50">BC 2.0 PIB</span>
                                    @endif
                                </div>
                                <div class="text-[12px] text-slate-600 dark:text-slate-300 font-mono mt-1 tabular-nums">BL: {{ $shp->nomor_bl_awb ?? '-' }}</div>
                                <div class="text-[12px] text-slate-500 dark:text-slate-400 truncate max-w-[240px]">{{ $shp->client?->nama_perusahaan ?? $shp->client?->name ?? '-' }}</div>
                            </td>
                            <td class="py-3.5 px-4 min-w-[210px]">
                                <div class="font-semibold text-slate-900 dark:text-white truncate max-w-[230px]">{{ $shp->shippingVendor?->name ?? ($shp->nama_kapal ?? 'Pelayaran') }}</div>
                                <div class="text-[12px] text-slate-500 dark:text-slate-400 font-mono truncate max-w-[230px]">{{ $defaultRecipient ?: 'Email belum diset' }}</div>
                                <div class="text-[12px] mt-1.5 flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-slate-700 dark:text-slate-300 tabular-nums">ETA: <span id="do_row_eta_{{ $shp->id }}">{{ $shp->eta_date?->format('d/m/Y H:i') ?? 'TBA' }}</span></span>
                                    @php $doEtaInfo = $shp->eta_status_info; @endphp
                                    @if(($doEtaInfo['alert_level'] ?? '') === 'HIGH')
                                        <a href="{{ route('todos.index') }}" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200 text-[10.5px] font-bold hover:underline" title="Alert HIGH ETA <= H-1 (Otomatis masuk To-Do List)">
                                            <span>HIGH &bull; {{ $doEtaInfo['h_label'] }} &bull; To-Do</span>
                                        </a>
                                    @elseif(($doEtaInfo['alert_level'] ?? '') === 'MEDIUM')
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200 text-[10.5px] font-semibold" title="Alert MEDIUM ETA >= H-2">
                                            MEDIUM &bull; {{ $doEtaInfo['h_label'] }}
                                        </span>
                                    @endif
                                    <button type="button"
                                            onclick="openEtaModal('{{ $shp->id }}', '{{ $etaInputVal }}', '{{ $shp->project_no }}')"
                                            class="text-[12px] font-medium text-[#0284c7] dark:text-[#38bdf8] hover:underline whitespace-nowrap cursor-pointer">Edit ETA</button>
                                    <button type="button"
                                            onclick="quickSyncDoEta('{{ $shp->id }}', this)"
                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-sky-50 dark:bg-sky-950/40 text-[#0284c7] dark:text-[#38bdf8] border border-sky-200/80 dark:border-sky-800/50 text-[10.5px] font-semibold hover:bg-sky-100 whitespace-nowrap cursor-pointer"
                                            title="Sinkronkan ETA langsung dari Sistem API ETA">
                                        <i data-lucide="radar" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                        <span>Sync API ETA</span>
                                    </button>
                                </div>
                            </td>
                            @php
                                $isClosedShipment = in_array($shp->status_tahap, \App\Models\Shipment::DO_FINISHED_STAGES, true) || $shp->closed_at !== null;
                                $doHoursLeft = $shp->do_expired_at ? (int) now()->diffInHours($shp->do_expired_at, false) : null;
                                $doDaysLeft = $shp->do_expired_at ? (int) ceil($doHoursLeft / 24) : null;
                                $isRedDoAlert = $shp->do_expired_at && ($shp->do_expired_at->isPast() || $doHoursLeft <= 48);
                                $isYellowDoAlert = $shp->do_expired_at && !$isRedDoAlert && $doHoursLeft <= 120;
                                $needsExtendAlert = $shp->do_expired_at && !$isClosedShipment && ($isRedDoAlert || $isYellowDoAlert);
                                $doDatesPayload = htmlspecialchars(json_encode([
                                    'id' => (string) $shp->id,
                                    'project_no' => (string) ($shp->project_no ?? '-'),
                                    'nomor_do' => (string) ($shp->nomor_do ?? $shp->do_number ?? ''),
                                    'do_requested_at' => $shp->do_requested_at ? $shp->do_requested_at->format('Y-m-d\TH:i') : '',
                                    'do_expired_at' => $shp->do_expired_at ? $shp->do_expired_at->format('Y-m-d\TH:i') : '',
                                ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            @endphp
                            <td class="py-3.5 px-4 space-y-1.5 min-w-[220px]">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($shp->status_do === 'DO_RELEASED' || $shp->do_is_released)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800/60">
                                            <i data-lucide="check" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                            <span>DO RELEASED</span>
                                        </span>
                                    @elseif($shp->status_tahap === 'DO_PROCESSING' || $shp->do_email_sent_at)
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
                                </div>

                                @if(($shp->status_do === 'DO_RELEASED' || $shp->do_is_released) && ($shp->nomor_do || $shp->do_number))
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums">No: {{ $shp->nomor_do ?? $shp->do_number }}</div>
                                @endif

                                @if($shp->do_expired_at)
                                    <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-mono tabular-nums">
                                        <span class="{{ $isRedDoAlert ? 'text-rose-700 dark:text-rose-400 font-semibold' : ($isYellowDoAlert ? 'text-amber-800 dark:text-amber-300 font-semibold' : 'text-emerald-700 dark:text-emerald-400 font-semibold') }}">
                                            Valid DO s/d {{ $shp->do_expired_at->format('d/m/Y H:i') }}
                                        </span>
                                        @if(!$isClosedShipment)
                                            @if($shp->do_expired_at->isPast())
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200">EXPIRED</span>
                                            @elseif($isRedDoAlert)
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200">H-2 ({{ max(0, $doHoursLeft) }}j lagi)</span>
                                            @elseif($isYellowDoAlert)
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">ALERT ({{ max(3, $doDaysLeft) }}h lagi)</span>
                                            @else
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">AMAN ({{ $doDaysLeft }}h lagi)</span>
                                            @endif
                                        @endif
                                        @if(auth()->user()?->hasAnyPermission(['do.process', 'do.manage', 'do.release']))
                                            <button type="button" data-do-dates="{!! $doDatesPayload !!}" onclick="openDoDatesModalFromBtn(this)"
                                                    class="font-sans text-[11px] font-medium text-[#0284c7] dark:text-[#38bdf8] hover:underline cursor-pointer">Edit Tgl DO</button>
                                        @endif
                                    </div>
                                @elseif(($shp->status_do === 'DO_RELEASED' || $shp->do_is_released) && !$isClosedShipment)
                                    <div class="flex flex-wrap items-center gap-2 text-[11px] font-medium text-indigo-700 dark:text-indigo-300">
                                        <span>Tgl Valid DO Wajib Diisi</span>
                                        @if(auth()->user()?->hasAnyPermission(['do.process', 'do.manage', 'do.release']))
                                            <button type="button" data-do-dates="{!! $doDatesPayload !!}" onclick="openDoDatesModalFromBtn(this)"
                                                    class="text-[#0284c7] dark:text-[#38bdf8] hover:underline cursor-pointer">Input Tgl DO</button>
                                        @endif
                                    </div>
                                @elseif(auth()->user()?->hasAnyPermission(['do.process', 'do.manage', 'do.release']) && !$isClosedShipment)
                                    <div>
                                        <button type="button" data-do-dates="{!! $doDatesPayload !!}" onclick="openDoDatesModalFromBtn(this)"
                                                class="text-[11px] font-medium text-[#0284c7] dark:text-[#38bdf8] hover:underline cursor-pointer">+ Input Tgl DO</button>
                                    </div>
                                @endif

                                @if($shp->do_paid_by_customer_remark || ($shp->doExtensions ?? collect())->isNotEmpty())
                                    <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-600 dark:text-slate-300">
                                        @if($shp->do_paid_by_customer_remark)
                                            <span class="font-medium text-indigo-700 dark:text-indigo-300">DO DIBAYAR CUSTOMER</span>
                                        @endif
                                        @if(($shp->doExtensions ?? collect())->isNotEmpty())
                                            @php $latestExt = $shp->doExtensions->sortByDesc('extension_no')->first(); @endphp
                                            <span class="font-mono text-amber-800 dark:text-amber-300 tabular-nums">Extend #{{ $latestExt->extension_no }}: {{ $latestExt->status }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-xs space-y-1.5 min-w-[200px]">
                                <div class="text-slate-700 dark:text-slate-300 font-mono tabular-nums">
                                    {{ $shp->doDocuments->count() }} Berkas DO
                                    @if($shp->doDocuments->count() > 0)
                                        &bull; <a href="{{ route('core.do.download-all-pdf', $shp->id) }}" class="text-[#0284c7] dark:text-[#38bdf8] font-semibold hover:underline">Download All (1 PDF)</a>
                                    @endif
                                </div>
                                @if($shp->doDocuments->isNotEmpty())
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach($shp->doDocuments->take(4) as $catDoc)
                                            <a href="{{ route('core.do.documents.download', [$shp->id, $catDoc->id]) }}"
                                               target="_blank"
                                               rel="noopener noreferrer"
                                               title="Unduh {{ $catDoc->original_filename ?? $catDoc->title }}"
                                               class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-mono bg-slate-100 text-slate-700 hover:bg-sky-50 hover:text-[#0284c7] dark:bg-white/[0.06] dark:text-slate-200 dark:hover:bg-sky-950/50 border border-black/[0.06] dark:border-white/10 transition-colors">
                                                <i data-lucide="file-down" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                                <span>{{ $catDoc->doc_category ?: 'DO_DOC' }}</span>
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                                @foreach($shp->doPaymentRequests->take(2) as $dpr)
                                    <div class="text-[11px] font-mono tabular-nums text-slate-600 dark:text-slate-300">
                                        {{ $dpr->is_extension ? '[Extend] ' : '' }}{{ $dpr->request_no }} ({{ $dpr->payment_option === 'CLIENT_PAY' ? 'Customer' : 'Finance' }}): <strong class="font-semibold text-slate-900 dark:text-white">{{ $dpr->status }}</strong>
                                    </div>
                                @endforeach
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-2">
                                    @if($needsExtendAlert)
                                        <button type="button"
                                                data-do-extension="{!! $doExtensionPayloadJson !!}"
                                                onclick="openDoExtensionModalFromBtn(this)"
                                                class="btn-apple-tinted !min-h-[36px] !px-3 !text-[12px] !bg-amber-500/15 !text-amber-800 dark:!text-amber-300 whitespace-nowrap cursor-pointer">
                                            <i data-lucide="calendar-plus" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Perpanjang DO</span>
                                        </button>
                                    @endif
                                    @if(!$shp->do_is_released && $shp->status_do !== 'DO_RELEASED')
                                        <button type="button"
                                                onclick="openReleaseModal('{{ $shp->id }}', '{{ $shp->project_no }}', '{{ addslashes($shp->nomor_bl_awb ?: '-') }}')"
                                                class="btn-apple-filled !min-h-[36px] !px-3.5 !text-[12px] whitespace-nowrap cursor-pointer">
                                            <i data-lucide="check-circle" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Rilis DO</span>
                                        </button>
                                    @elseif(!$needsExtendAlert)
                                        <button type="button"
                                                data-do-email="{!! $doEmailPayloadJson !!}"
                                                onclick="openDoEmailModalFromBtn(this)"
                                                class="btn-apple-tinted !min-h-[36px] !px-3 !text-[12px] whitespace-nowrap cursor-pointer">
                                            <i data-lucide="mail" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Email DO</span>
                                        </button>
                                    @endif

                                    <x-action-menu :width="245" title="Opsi Dokumen DO">
                                        @if((!$shp->do_is_released && $shp->status_do !== 'DO_RELEASED') || $needsExtendAlert)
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

                                        <div class="action-menu-divider"></div>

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
                            <td colspan="6" class="py-12 text-center text-black/40 dark:text-white/40 text-[13px]">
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
    <div onclick="closeDoModal('modal-release-do')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full max-w-7xl max-h-[92vh] overflow-y-auto rounded-2xl sm:rounded-3xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-2xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
            <div class="max-w-2xl mx-auto w-full flex items-center justify-between gap-3">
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
        <div class="flex-1 w-full px-5 sm:px-8 py-8 flex items-center justify-center">
            <form id="form-release-do" action="" method="POST" class="max-w-2xl w-full space-y-5">
                @csrf
                <div class="rounded-2xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.08] dark:border-white/[0.1] p-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">No. Proyek</div>
                        <div id="release_do_proj" class="font-mono font-bold text-[15px] text-slate-900 dark:text-white">-</div>
                    </div>
                    <div class="text-right">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">No. B/L</div>
                        <div id="release_do_bl" class="font-mono font-semibold text-[13px] text-slate-700 dark:text-slate-200">-</div>
                    </div>
                </div>

                <!-- Langkah 1: Konfirmasi Awal + Input Tanggal & No. DO -->
                <div id="release_do_step1" class="rounded-2xl border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/50 dark:bg-emerald-950/20 p-5 space-y-4">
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
                            <input type="datetime-local" id="release_do_date" name="do_requested_at" value="{{ now()->format('Y-m-d\TH:i') }}"
                                   class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                        </div>
                        <div>
                            <label for="release_do_expired" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Valid DO s/d</label>
                            <input type="datetime-local" id="release_do_expired" name="do_expired_at"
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
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                            <i data-lucide="check-circle" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                            <span>Ya, Rilis DO Sekarang</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 2: Email DO (Real Email Client: Header, Body, Footer, Multi-CC & Attachments + Live Preview) -->
<div id="modal-do-email" role="dialog" aria-modal="true" aria-labelledby="modal-do-email-title" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6">
    <div onclick="closeDoModal('modal-do-email')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full max-w-7xl max-h-[92vh] overflow-y-auto rounded-2xl sm:rounded-3xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-2xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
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
    <div onclick="closeDoModal('modal-do-eta')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full max-w-7xl max-h-[92vh] overflow-y-auto rounded-2xl sm:rounded-3xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-2xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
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
                        <label for="do_only_eta" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Tanggal &amp; Jam ETA (Manual / Hasil Sync) *</label>
                        <input type="datetime-local" id="do_only_eta" name="eta_date" required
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
    <div onclick="closeDoModal('modal-do-docs')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full max-w-7xl max-h-[92vh] overflow-y-auto rounded-2xl sm:rounded-3xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-2xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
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
                    <input type="datetime-local" id="do_docs_expired_at" name="do_expired_at"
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
    <div onclick="closeDoModal('modal-do-payment')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full max-w-7xl max-h-[92vh] overflow-y-auto rounded-2xl sm:rounded-3xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-2xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
            <div class="max-w-5xl mx-auto w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <i data-lucide="wallet" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-do-payment-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">Pengajuan Pembayaran DO</h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400">Ajukan pembayaran ke Finance atau langsung ke Customer (CC Finance) beserta lampiran Invoice DO.</p>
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
                        <option value="FINANCE_PAY">Opsi 1 - Diajukan &amp; Dibayar oleh Finance (Email Finance + Attachment Inv DO)</option>
                        <option value="CLIENT_PAY">Opsi 2 - Dibayar Langsung oleh Customer (Email Customer + CC Finance + Attachment Inv DO)</option>
                    </select>
                </div>

                <div id="do_pay_client_notice" class="hidden rounded-xl bg-indigo-50/80 dark:bg-indigo-950/35 border border-indigo-200 dark:border-indigo-800/60 p-4 text-xs text-indigo-900 dark:text-indigo-200 space-y-3">
                    <div class="font-semibold flex items-center gap-1.5">
                        <i data-lucide="info" aria-hidden="true" class="w-4 h-4 shrink-0 text-indigo-600 dark:text-indigo-300"></i>
                        <span>Remark Pembayaran Customer &amp; Pengiriman Email</span>
                    </div>
                    <p class="text-[12px] leading-relaxed">
                        Sistem otomatis memberi remark <strong>DO DIBAYAR LANGSUNG OLEH CUSTOMER</strong> di sistem &amp; email, mengirim email beserta lampiran Invoice DO <strong>To Customer</strong>, dan <strong>CC Finance</strong> agar tidak tercatat sebagai beban talangan perusahaan.
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <label for="do_pay_recipient" class="block font-semibold mb-1 text-[11px]">Email Customer (To) *</label>
                            <input type="email" id="do_pay_recipient" name="recipient_email" placeholder="import@customer.co.id"
                                   class="w-full min-h-[38px] px-3 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_pay_cc" class="block font-semibold mb-1 text-[11px]">CC Email (Finance Otomatis + Tambahan)</label>
                            <input type="text" id="do_pay_cc" name="cc_emails" placeholder="finance@company.co.id, pic@customer.co.id"
                                   class="w-full min-h-[38px] px-3 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                    </div>
                    <div>
                        <label for="do_pay_remark" class="block font-semibold mb-1 text-[11px]">Remark Pembayaran DO (Muncul di Email &amp; Finance)</label>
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
                <div class="rounded-xl border border-black/[0.08] dark:border-white/[0.1] p-4 space-y-3.5 bg-slate-50/70 dark:bg-white/[0.02]">
                    <div class="text-xs font-semibold text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                        <i data-lucide="mail" aria-hidden="true" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                        <span>Kustomisasi Email Pembayaran (Opsional - Kosongkan untuk Template Otomatis Sistem)</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="do_pay_email_header" class="block font-semibold mb-1 text-[11px] text-slate-700 dark:text-slate-300">Header Email</label>
                            <textarea id="do_pay_email_header" name="email_header" rows="2" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailHeaderDefault ?? '' }}</textarea>
                        </div>
                        <div>
                            <label for="do_pay_email_footer" class="block font-semibold mb-1 text-[11px] text-slate-700 dark:text-slate-300">Footer Email</label>
                            <textarea id="do_pay_email_footer" name="email_footer" rows="2" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailFooterDefault ?? '' }}</textarea>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="do_pay_email_subject" class="block font-semibold mb-1 text-[11px] text-slate-700 dark:text-slate-300">Subjek Email Pembayaran</label>
                            <input type="text" id="do_pay_email_subject" name="email_subject" placeholder="Otomatis dari no request jika dikosongkan"
                                   class="w-full min-h-[38px] px-3 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_pay_attachments" class="block font-semibold mb-1 text-[11px] text-slate-700 dark:text-slate-300">Lampiran Tambahan Email (Multi-File)</label>
                            <input type="file" id="do_pay_attachments" name="attachments[]" multiple onchange="renderDoAttachmentList('do_pay_attachments', 'do_pay_att_list')"
                                   class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                            <div id="do_pay_att_list" class="flex flex-wrap gap-1 mt-1 empty:hidden"></div>
                        </div>
                    </div>
                    <div>
                        <label for="do_pay_email_body" class="block font-semibold mb-1 text-[11px] text-slate-700 dark:text-slate-300">Body Email Kustom (Opsional)</label>
                        <textarea id="do_pay_email_body" name="email_body" rows="3" placeholder="Isi email tambahan kepada Finance / Customer..."
                                  class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]"></textarea>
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
                        <span>Kirim Pengajuan DO (+ Email &amp; Inv)</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 6: Perpanjangan DO -->
<div id="modal-do-extension" role="dialog" aria-modal="true" aria-labelledby="modal-do-extension-title" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6">
    <div onclick="closeDoModal('modal-do-extension')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full max-w-7xl max-h-[92vh] overflow-y-auto rounded-2xl sm:rounded-3xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-2xl border border-black/[0.08] dark:border-white/[0.12]">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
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
                            <input type="datetime-local" id="do_ext_requested_at" name="requested_expired_at" required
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
    <div onclick="closeDoModal('modal-do-dates')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full max-w-xl rounded-2xl bg-white dark:bg-[#1C1C1E] text-[13px] shadow-2xl border border-black/[0.08] dark:border-white/[0.12] overflow-hidden">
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
                    <input type="datetime-local" id="do_dates_release" name="do_requested_at"
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                </div>
                <div>
                    <label for="do_dates_expired" class="block text-[12px] font-semibold text-slate-800 dark:text-slate-200 mb-1">Tanggal Valid / Expired DO</label>
                    <input type="datetime-local" id="do_dates_expired" name="do_expired_at"
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" onclick="closeDoModal('modal-do-dates')" class="btn-apple-gray !min-h-[38px] !px-4 cursor-pointer">Batal</button>
                <button type="submit" class="btn-apple-filled !min-h-[38px] !px-5 cursor-pointer">Simpan Tanggal DO</button>
            </div>
        </form>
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
    const recipientInput = document.getElementById('do_pay_recipient');
    if (!select || !notice) return;
    const isClientPay = select.value === 'CLIENT_PAY';
    notice.classList.toggle('hidden', !isClientPay);
    if (recipientInput) {
        recipientInput.required = isClientPay;
    }
}

function openDoPaymentModal(shipmentId, vendorName, payload) {
    const p = payload || {};
    document.getElementById('form-do-payment').action = `/core/do/${shipmentId}/payment-request`;
    document.getElementById('do_pay_vendor').value = vendorName || p.vendor_name || '';

    const recipientEl = document.getElementById('do_pay_recipient');
    const ccEl = document.getElementById('do_pay_cc');
    const remarkEl = document.getElementById('do_pay_remark');
    if (recipientEl) recipientEl.value = p.client_email || '';
    if (ccEl) ccEl.value = DO_DEFAULT_FINANCE_EMAIL || '';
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

function openDoExtensionModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-extension');
    if (!raw) return;
    const p = JSON.parse(raw);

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
                badge.className = 'px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
                badge.textContent = ext.status === 'EXTENDED' ? `EXTENDED (s/d ${ext.approved_display})` : ext.status;
                const toggleEditBtn = document.createElement('button');
                toggleEditBtn.type = 'button';
                toggleEditBtn.className = 'px-2 py-0.5 rounded-lg border border-sky-300 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 text-[#0284c7] dark:text-[#38bdf8] text-[10.5px] font-semibold cursor-pointer';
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
                editExpIn.type = 'datetime-local';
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
                    expInput.type = 'datetime-local';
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

function openDoDatesModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-dates');
    if (!raw) return;
    const p = JSON.parse(raw);
    document.getElementById('form-do-dates').action = `/core/do/${p.id}/dates`;
    document.getElementById('do_dates_proj').textContent = p.project_no || '-';
    document.getElementById('do_dates_nomor_do').value = p.nomor_do || '';
    document.getElementById('do_dates_release').value = p.do_requested_at || '';
    document.getElementById('do_dates_expired').value = p.do_expired_at || '';
    document.getElementById('modal-do-dates').classList.remove('hidden');
}
</script>
@endsection
