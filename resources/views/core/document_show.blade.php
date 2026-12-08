@extends('layouts.app')

@section('title', 'Detail Proyek Pengapalan — ' . ($shipment->shipment_number ?? $shipment->project_no))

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

    <!-- 3. TABS NAVIGASI WORKSPACE UTAMA -->
    <div id="workspace-tabs" 
         x-data="{ activeTab: 'docs' }"
         x-on:switch-workspace-tab.window="activeTab = $event.detail"
         class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] shadow-xs overflow-hidden scroll-mt-6">
        
        <div class="border-b border-black/[0.06] dark:border-white/[0.06] bg-black/[0.02] dark:bg-white/[0.02] p-2 flex items-center gap-1.5 overflow-x-auto text-xs font-semibold">
            <button type="button" @click="activeTab = 'docs'"
                    :class="activeTab === 'docs' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                    class="py-2 px-3.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 cursor-pointer">
                <i data-lucide="files" class="w-3.5 h-3.5"></i>
                <span>Berkas Lampiran &amp; Lartas</span>
                <span class="px-1.5 py-0.2 rounded-md text-[11px] bg-black/5 dark:bg-white/10 font-mono">{{ $shipment->documents->count() }}</span>
            </button>

            <button type="button" @click="activeTab = 'items'"
                    :class="activeTab === 'items' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                    class="py-2 px-3.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 cursor-pointer">
                <i data-lucide="package" class="w-3.5 h-3.5"></i>
                <span>Item Barang &amp; Pos Tarif (HS)</span>
                <span class="px-1.5 py-0.2 rounded-md text-[11px] bg-black/5 dark:bg-white/10 font-mono">{{ $shipment->items->count() }}</span>
            </button>

            <button type="button" @click="activeTab = 'ops'"
                    :class="activeTab === 'ops' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                    class="py-2 px-3.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 cursor-pointer">
                <i data-lucide="truck" class="w-3.5 h-3.5"></i>
                <span>DO Pelayaran &amp; Lapangan</span>
            </button>

            <button type="button" @click="activeTab = 'ceisa'"
                    :class="activeTab === 'ceisa' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                    class="py-2 px-3.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 cursor-pointer">
                <i data-lucide="landmark" class="w-3.5 h-3.5"></i>
                <span>Draf Pabean &amp; Log CEISA</span>
            </button>
        </div>

        @include('core.partials.show._tab_docs')
        @include('core.partials.show._tab_items')
        @include('core.partials.show._tab_ops')
        @include('core.partials.show._tab_ceisa')
    </div>
</div>

@include('core.partials.show._modal_doc_preview')
@include('core.partials.show._lazy_modals_script')
@endsection
