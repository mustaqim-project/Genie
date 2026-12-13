@extends('layouts.app')

@section('title', 'Detail Proyek Pengapalan - ' . ($shipment->shipment_number ?? $shipment->project_no))

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{
         activeTab: 'docs',
         previewModalOpen: false,
         previewUrl: '',
         previewTitle: '',
         previewIsImage: false,
         openDocPreview(url, title, isImg) {
             this.previewUrl = url || '';
             this.previewTitle = title || '';
             this.previewIsImage = !!isImg;
             this.previewModalOpen = true;
         }
     }"
     x-on:switch-workspace-tab.window="activeTab = $event.detail"
     x-on:open-doc-preview.window="openDocPreview($event.detail.url, $event.detail.title, $event.detail.isImg)">

    <!-- 0. Header Proyek & 11 Pos Workflow Stepper -->
    @include('core.components.workflow_pos_stepper')

    <!-- 0B. Enterprise Risk Management & Flexible Next-Stage Progression Bar -->
    @include('core.partials.show._risk_bar')

    <!-- Alert Demurrage & Free Time Warning -->
    @include('core.partials.show._demurrage_alert')

    <!-- 1. Tim & PIC Project (Pembagian Tugas 11 Pos & Delegasi SLA) -->
    <div id="pos-assignment">
        @include('core.components.project_pic_assignment_card')
    </div>

    <!-- 2. Ringkasan Proyek 3 Kolom Bento -->
    @include('core.partials.show._bento_summary')

    <!-- 2B. KPI Workflow Per Step Tracker (11 Step Drafter & 9 Step DO) -->
    @php
        $kpiStepLogs = $shipment->stepLogs ?? collect();
        $drafterLogs = $kpiStepLogs->where('track', 'DRAFTER')->sortBy('step_number');
        $doLogs = $kpiStepLogs->where('track', 'DO')->sortBy('step_number');
        $drafterDoneCount = $drafterLogs->where('status', 'COMPLETED')->count();
        $doDoneCount = $doLogs->where('status', 'COMPLETED')->count();
    @endphp
    @if($kpiStepLogs->isNotEmpty())
    <div x-data="{ showKpiDetail: false }" class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-4 space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-3 text-xs">
                <span class="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                    <i data-lucide="activity" class="w-4 h-4 text-[#0284c7] dark:text-[#0A84FF]"></i>
                    <span>KPI SLA Per Step</span>
                </span>
                <span class="text-[11px] font-mono tabular-nums text-[#0284c7] dark:text-[#0A84FF] font-semibold">
                    Tim Dok: {{ $drafterDoneCount }}/11 Step
                </span>
                <span class="text-black/20 dark:text-white/20">&middot;</span>
                <span class="text-[11px] font-mono tabular-nums text-amber-700 dark:text-amber-300 font-semibold">
                    Tim DO: {{ $doDoneCount }}/9 Step
                </span>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="showKpiDetail = !showKpiDetail" class="btn-apple-gray !h-8 !px-3 !text-[11px] cursor-pointer">
                    <span x-text="showKpiDetail ? 'Sembunyikan Detail Step' : 'Lihat Rincian 20 Step KPI'"></span>
                </button>
                <a href="{{ route('reports.workflow-kpi.index', ['shipment_id' => $shipment->id]) }}" class="btn-apple-tinted !h-8 !px-3 !text-[11px]">
                    Laporan KPI
                </a>
            </div>
        </div>
        <div x-show="showKpiDetail" x-cloak class="grid grid-cols-1 lg:grid-cols-2 gap-4 pt-3 border-t border-black/[0.06] dark:border-white/[0.08] text-xs">
            @foreach([['Tim Dok (Drafter - 11 Step)', $drafterLogs], ['Tim Dok (DO - 9 Step)', $doLogs]] as [$trackLabel, $trackRows])
            <div>
                <div class="font-bold text-slate-800 dark:text-slate-100 mb-2">{{ $trackLabel }}</div>
                <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] rounded-xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
                    @foreach($trackRows as $st)
                    <div class="flex items-center justify-between gap-2 px-3 py-2 bg-black/[0.015] dark:bg-white/[0.02]">
                        <div class="min-w-0">
                            <span class="font-mono font-bold text-slate-500 dark:text-slate-400 mr-1">#{{ $st->step_number }}</span>
                            <span class="text-slate-800 dark:text-slate-200">{{ $st->step_title }}</span>
                            @if($st->revision_count > 0)
                                <span class="ml-1 text-[11px] font-mono text-amber-700 dark:text-amber-300">(Rev {{ $st->revision_count }}x)</span>
                            @endif
                        </div>
                        <div class="flex items-center gap-2 shrink-0 font-mono text-[11px] tabular-nums">
                            @if($st->duration_minutes !== null)
                                <span class="text-slate-500 dark:text-slate-400">{{ $st->duration_minutes }}m/{{ $st->target_sla_minutes }}m</span>
                            @endif
                            <span class="px-2 py-0.5 rounded-full font-semibold
                                {{ $st->sla_status === 'LATE' ? 'bg-rose-500/12 text-rose-700 dark:text-rose-300'
                                    : ($st->status === 'COMPLETED' ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300'
                                    : ($st->status === 'IN_PROGRESS' ? 'bg-sky-500/12 text-[#0284c7] dark:text-[#0A84FF]'
                                    : 'bg-black/[0.05] text-slate-500 dark:bg-white/10 dark:text-slate-400')) }}">
                                {{ $st->status === 'COMPLETED' && $st->sla_status ? $st->sla_status : $st->status }}
                            </span>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    <!-- 3. TABS NAVIGASI WORKSPACE UTAMA (Khusus Operasional Proyek — Pabean dikelola di BC 2.0 / BC 3.0) -->
    @php
        $wsIsExport = ($shipment->type === 'EXPORT' || $shipment->ceisaDocument?->jenis_dokumen === '30');
        $wsBcLabel = $wsIsExport ? 'BC 3.0 (PEB)' : 'BC 2.0 (PIB)';
        $wsBcEditUrl = $shipment->ceisaDocument
            ? ($wsIsExport ? route('bc30.edit', $shipment->ceisaDocument->id) : route('bc20.edit', $shipment->ceisaDocument->id))
            : ($wsIsExport ? route('bc30.create', ['shipment_id' => $shipment->id]) : route('bc20.create', ['shipment_id' => $shipment->id]));
        $wsBcShowUrl = $shipment->ceisaDocument
            ? ($wsIsExport ? route('bc30.show', $shipment->ceisaDocument->id) : route('bc20.show', $shipment->ceisaDocument->id))
            : $wsBcEditUrl;
    @endphp
    <div id="workspace-tabs" 
         x-data="{ activeTab: 'docs' }"
         x-on:switch-workspace-tab.window="activeTab = $event.detail"
         class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden scroll-mt-6">
        
        <div class="border-b border-black/[0.06] dark:border-white/[0.08] bg-black/[0.02] dark:bg-white/[0.02] p-2.5 flex flex-wrap items-center justify-between gap-2 text-xs font-semibold">
            <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar">
                <button type="button" @click="activeTab = 'docs'"
                        :class="activeTab === 'docs' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF]' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                        class="min-h-[40px] sm:min-h-0 py-2 px-3.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 cursor-pointer">
                    <i data-lucide="files" class="w-3.5 h-3.5"></i>
                    <span>Berkas Proyek &amp; Lampiran</span>
                    <span class="font-mono tabular-nums text-[11px] text-black/50 dark:text-white/50">({{ $shipment->documents->count() }})</span>
                </button>

                <button type="button" @click="activeTab = 'ops'"
                        :class="activeTab === 'ops' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF]' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                        class="min-h-[40px] sm:min-h-0 py-2 px-3.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 cursor-pointer">
                    <i data-lucide="truck" class="w-3.5 h-3.5"></i>
                    <span>DO Pelayaran &amp; Lapangan</span>
                </button>
            </div>

            <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar">
                <a href="{{ $wsBcEditUrl }}"
                   class="min-h-[38px] sm:min-h-0 py-1.5 px-3 rounded-xl border border-[#0284c7]/25 bg-[#0284c7]/8 hover:bg-[#0284c7]/14 text-[#0284c7] dark:text-[#0A84FF] transition-colors whitespace-nowrap inline-flex items-center gap-1.5 text-[11px] font-semibold">
                    <i data-lucide="package" class="w-3.5 h-3.5"></i>
                    <span>Barang, HS &amp; Dokumen ({{ $wsBcLabel }})</span>
                    <span class="font-mono tabular-nums">({{ $shipment->items->count() }})</span>
                    <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                </a>

                <a href="{{ $wsBcShowUrl }}"
                   class="min-h-[38px] sm:min-h-0 py-1.5 px-3 rounded-xl border border-indigo-300/60 dark:border-indigo-700/60 bg-indigo-500/8 hover:bg-indigo-500/14 text-indigo-700 dark:text-indigo-300 transition-colors whitespace-nowrap inline-flex items-center gap-1.5 text-[11px] font-semibold">
                    <i data-lucide="landmark" class="w-3.5 h-3.5"></i>
                    <span>Approval &amp; CEISA ({{ $wsBcLabel }})</span>
                    <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                </a>
            </div>
        </div>

        @include('core.partials.show._tab_docs')
        @include('core.partials.show._tab_ops')
    </div>
</div>

@include('core.partials.show._modal_doc_preview')
@include('core.partials.show._lazy_modals_script')
@endsection
