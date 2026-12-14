<!-- ============================================================== -->
<!-- GENIE ERP - APPLE macOS / iPadOS NAVIGATION SIDEBAR            -->
<!-- Grouped Sections, Hierarchical Menus & Submenus, Dark/Light    -->
<!-- Zero Duplicate Routes & Optimized Domain Grouping              -->
<!-- ============================================================== -->

@php
    $navLinkBase = 'flex items-center gap-2.5 rounded-[10px] font-medium transition-colors group min-h-[36px] active:scale-[0.98]';
    $navLinkActive = 'bg-[#0284c7] dark:bg-[#0A84FF] text-white font-medium';
    $navLinkIdle = 'text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-black/[0.04] dark:hover:bg-white/[0.06]';

    $navGroupBase = 'flex items-center rounded-[10px] font-medium transition-colors group min-h-[36px] cursor-pointer active:scale-[0.98]';
    $navGroupActive = 'bg-black/[0.05] dark:bg-white/[0.06] text-slate-900 dark:text-white font-semibold';
    $navGroupIdle = 'text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-black/[0.04] dark:hover:bg-white/[0.06]';

    $subLinkBase = 'flex items-center gap-2 px-2.5 py-1.5 rounded-[8px] text-[12px] leading-snug font-medium transition-colors active:scale-[0.98]';
    $subLinkActive = 'bg-[#0284c7] dark:bg-[#0A84FF] text-white font-medium';
    $subLinkIdle = 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-black/[0.04] dark:hover:bg-white/[0.05]';

    $u = auth()->user();
    $isSuper = !$u || $u->isSuperAdmin();
    if ($u && !$isSuper) {
        $u->loadMissing('roles.permissions');
    }
@endphp

<!-- Mobile Backdrop Blur Sheet -->
<div x-show="sidebarOpen"
     x-cloak
     x-transition:enter="transition-opacity ease-out duration-250"
     x-transition:enter-start="opacity-0"
     x-transition:enter-end="opacity-100"
     x-transition:leave="transition-opacity ease-in duration-200"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 lg:hidden"
     @click="sidebarOpen = false"></div>

<!-- Sidebar Container -->
<aside :class="{
           'translate-x-0': sidebarOpen,
           '-translate-x-full lg:translate-x-0': !sidebarOpen,
           'lg:w-[272px]': !sidebarCollapsed,
           'lg:w-[68px] is-collapsed': sidebarCollapsed
       }"
       class="app-sidebar fixed inset-y-0 left-0 z-50 flex flex-col bg-white dark:bg-[#1C1C1E] border-r border-black/[0.08] dark:border-white/[0.08] text-black/80 dark:text-white/80 transition-[transform,width] duration-250 ease-out h-screen max-h-screen w-[272px] max-w-[85vw] flex-shrink-0 shadow-lg lg:shadow-none select-none overflow-x-hidden">

    <!-- 1. APPLE macOS STYLE HEADER & BRAND LOGO -->
    <div :class="sidebarCollapsed ? 'lg:h-auto lg:py-3 lg:px-0 lg:flex-col lg:gap-2 lg:justify-center' : 'h-14 px-3.5 justify-between'"
         class="flex items-center border-b border-black/[0.06] dark:border-white/[0.08] shrink-0 transition-colors duration-200">
        <a href="{{ ($isSuper || $u->hasPermission('dashboard.view')) ? route('dashboard') : ($u->hasAnyPermission(['hrm.portal', 'hrm.view', 'hrm.manage']) ? route('hrm.portal') : route('todos.index')) }}"
           :class="sidebarCollapsed ? 'lg:justify-center' : ''"
           class="flex items-center gap-2.5 overflow-hidden group min-w-0">
            <div class="w-8 h-8 rounded-[9px] bg-[#0284c7] dark:bg-[#0A84FF] flex items-center justify-center text-white font-semibold flex-shrink-0">
                <i data-lucide="ship" class="w-4 h-4 text-white"></i>
            </div>
            <div x-show="!sidebarCollapsed" class="transition-opacity duration-200 min-w-0">
                <div class="flex items-center space-x-1.5 leading-none">
                    <span class="font-semibold text-[15px] tracking-tight text-black dark:text-white">GENIE</span>
                    <span class="text-[11px] font-medium px-1.5 py-0.5 rounded-[5px] bg-[#0284c7]/10 text-[#0284c7] dark:text-[#0A84FF] font-mono leading-none">ERP</span>
                </div>
                <div class="text-[11px] text-black/45 dark:text-white/45 font-medium truncate mt-0.5">Agung Trans Solusindo</div>
            </div>
        </a>

        <!-- Desktop Collapse Button (macOS sidebar toggle) -->
        <button @click="toggleSidebarCollapse()"
                type="button"
                class="hidden lg:flex w-8 h-7 items-center justify-center rounded-[7px] text-black/45 dark:text-white/45 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors cursor-pointer shrink-0"
                aria-label="Sembunyikan atau buka bilah samping"
                title="Sembunyikan / Buka Bilah Samping">
            <i data-lucide="panel-left-close" class="w-4 h-4 transition-transform duration-250" :class="{ 'rotate-180': sidebarCollapsed }"></i>
        </button>

        <!-- Mobile Close Button (44px target) -->
        <button @click="sidebarOpen = false"
                type="button"
                aria-label="Tutup bilah samping"
                class="lg:hidden min-w-[44px] min-h-[44px] flex items-center justify-center rounded-[8px] text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>

    <!-- 2. MAIN NAVIGATION (APPLE HIG 10-GROUP ARCHITECTURE) -->
    <nav :class="sidebarCollapsed ? 'lg:px-0 lg:py-2.5 lg:space-y-1' : 'px-2.5 py-3 space-y-4'"
         class="flex-1 overflow-y-auto overflow-x-hidden custom-scrollbar text-[12.5px] pb-24 lg:pb-4">

        @php
            $canEmailCenter = $isSuper || $u->hasAnyPermission([
                'email.view', 'email.send', 'finance.view', 'document.view',
                'traffic.view', 'hrm.view', 'do.view', 'crm.view', 'setting.manage',
            ]);
        @endphp

        <!-- ============================================================== -->
        <!-- GRUP 1: GENERAL                                                -->
        <!-- ============================================================== -->
        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                General
            </div>

            @if($isSuper || $u->hasPermission('dashboard.view'))
            <a href="{{ route('dashboard') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('dashboard') ? $navLinkActive : $navLinkIdle }}"
               title="Dashboard Operasional &amp; Ringkasan KPI">
                <i data-lucide="layout-dashboard" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('dashboard') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Dashboard</span>
            </a>
            @endif

            @php
                $myOpenTodosCount = $myOpenTodosCount ?? 0;
            @endphp
            <a href="{{ route('todos.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2 justify-between'"
               class="{{ $navLinkBase }} {{ request()->routeIs('todos.*') ? $navLinkActive : $navLinkIdle }}"
               title="To-Do List, Tugas Harian &amp; Delegasi Kerja">
                <div :class="sidebarCollapsed ? 'lg:flex-none lg:justify-center' : 'min-w-0 flex-1 mr-1.5'" class="flex items-center gap-2.5">
                    <i data-lucide="check-square" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('todos.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                    <span x-show="!sidebarCollapsed" class="truncate">To-Do List</span>
                </div>
                @if($myOpenTodosCount > 0)
                    <span x-show="!sidebarCollapsed" class="px-1.5 py-0.5 rounded-full text-[11px] font-semibold tabular-nums {{ request()->routeIs('todos.*') ? 'bg-white/20 text-white' : 'bg-[#0284c7]/10 text-[#0284c7] dark:bg-[#0A84FF]/20 dark:text-[#60A5FA]' }}">
                        {{ $myOpenTodosCount > 99 ? '99+' : $myOpenTodosCount }}
                    </span>
                @endif
            </a>

            @if($isSuper || $u->hasAnyPermission(['approval.view', 'approval.manage', 'finance.ap_approve', 'finance.manage', 'document.approve', 'hrm.manage', 'crm.deal', 'setting.manage']))
            @php
                $pendingApprovalsSidebarCount = $pendingApprovalsSidebarCount ?? 0;
            @endphp
            <a href="{{ route('approvals.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2 justify-between'"
               class="{{ $navLinkBase }} {{ request()->routeIs('approvals.*') ? $navLinkActive : $navLinkIdle }}"
               title="Approval Center (Persetujuan Lintas Divisi)">
                <div :class="sidebarCollapsed ? 'lg:flex-none lg:justify-center' : 'min-w-0 flex-1 mr-1.5'" class="flex items-center gap-2.5">
                    <i data-lucide="shield-check" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('approvals.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                    <span x-show="!sidebarCollapsed" class="truncate">Approval Center</span>
                </div>
                @if($pendingApprovalsSidebarCount > 0)
                    <span x-show="!sidebarCollapsed" class="px-1.5 py-0.5 rounded-full text-[11px] font-semibold tabular-nums {{ request()->routeIs('approvals.*') ? 'bg-white/20 text-white' : 'bg-amber-500/15 text-amber-700 dark:text-amber-300' }}">
                        {{ $pendingApprovalsSidebarCount > 99 ? '99+' : $pendingApprovalsSidebarCount }}
                    </span>
                @endif
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['document.view', 'traffic.view', 'do.view']))
            <a href="{{ route('core.tracking.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.tracking.*') && request('open') !== 'sla' ? $navLinkActive : $navLinkIdle }}"
               title="Tracking 11 Pos &amp; Alur Operasional Pengapalan">
                <i data-lucide="milestone" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.tracking.*') && request('open') !== 'sla' ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Tracking 11 Pos</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['project.view', 'project.create', 'project.edit', 'project.manage', 'dashboard.view', 'document.view', 'hrm.view', 'crm.view']))
            <a href="{{ route('projects.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('projects.*') ? $navLinkActive : $navLinkIdle }}"
               title="Project Management &amp; Tugas Lintas Divisi">
                <i data-lucide="folder-kanban" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('projects.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Project Management</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['calendar.view', 'calendar.manage', 'dashboard.view', 'document.view', 'hrm.view', 'crm.view']))
            <a href="{{ route('calendar.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('calendar.*') ? $navLinkActive : $navLinkIdle }}"
               title="Kalender Perusahaan, Jatuh Tempo &amp; Sinkronisasi Agenda">
                <i data-lucide="calendar-days" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('calendar.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Kalender &amp; Agenda</span>
            </a>
            @endif

            @if($canEmailCenter)
            @php
                $sidebarUnreadEmails = 0;
                try {
                    $accessibleEmailAccountIds = app(\App\Services\Email\EmailAccountService::class)
                        ->accessibleAccounts($u)
                        ->pluck('id');
                    if ($accessibleEmailAccountIds->isNotEmpty()) {
                        $sidebarUnreadEmails = \App\Models\EmailMessage::whereIn('email_account_id', $accessibleEmailAccountIds)
                            ->where('folder', 'inbox')
                            ->where('is_read', false)
                            ->count();
                    }
                } catch (\Throwable) {
                    $sidebarUnreadEmails = 0;
                }
            @endphp
            <a href="{{ route('email-center.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2 justify-between'"
               class="{{ $navLinkBase }} {{ request()->routeIs('email-center.index', 'email-center.thread*', 'email-center.automations*') ? $navLinkActive : $navLinkIdle }}"
               title="Email Center Multi-Divisi (IMAP/SMTP)">
                <span class="flex items-center gap-2.5 min-w-0 relative">
                    <i data-lucide="mail" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('email-center.index', 'email-center.thread*', 'email-center.automations*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                    @if($sidebarUnreadEmails > 0)
                        <span x-show="sidebarCollapsed" class="w-2 h-2 rounded-full bg-rose-500 absolute -top-0.5 -right-0.5"></span>
                    @endif
                    <span x-show="!sidebarCollapsed" class="truncate">Email Center</span>
                </span>
                @if($sidebarUnreadEmails > 0)
                    <span x-show="!sidebarCollapsed"
                          class="px-1.5 py-0.5 rounded-full text-[11px] font-mono font-bold tabular-nums leading-none {{ request()->routeIs('email-center.index', 'email-center.thread*', 'email-center.automations*') ? 'bg-white text-[#0284c7]' : 'bg-rose-500 text-white' }}">
                        {{ $sidebarUnreadEmails > 99 ? '99+' : $sidebarUnreadEmails }}
                    </span>
                @endif
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['report.view', 'report.export', 'dashboard.financial', 'accounting.view', 'finance.view']))
            <a href="{{ route('reports.division.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('reports.division.*') ? $navLinkActive : $navLinkIdle }}"
               title="Laporan 4 Divisi &amp; Ekspor Excel (.xlsx)">
                <i data-lucide="sheet" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('reports.division.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Laporan 4 Divisi</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['report.view', 'report.export', 'dashboard.financial', 'finance.view', 'accounting.view', 'document.view', 'do.view']))
            <a href="{{ route('reports.workflow-kpi.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('reports.workflow-kpi.*') ? $navLinkActive : $navLinkIdle }}"
               title="KPI Per Step &amp; SLA Lead Time (Pabean &amp; DO)">
                <i data-lucide="activity" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('reports.workflow-kpi.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">KPI Per Step</span>
            </a>
            @endif
        </div>

        <!-- ============================================================== -->
        <!-- GRUP 2: DOKUMEN                                                -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasPermission('document.view'))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Dokumen
            </div>
            @php
                $isBc20Active = request()->routeIs('bc20.*') || (request()->routeIs('core.document.show') && isset($shipment) && $shipment->type === 'IMPORT');
                $isBc30Active = request()->routeIs('bc30.*') || (request()->routeIs('core.document.show') && isset($shipment) && $shipment->type === 'EXPORT');
                $isImportBatchActive = request()->routeIs('core.import.*');
                $isCoreIndexActive = request()->routeIs('core.document.index') || (!$isBc20Active && !$isBc30Active && !$isImportBatchActive && request()->routeIs('core.document.*'));
            @endphp
            {{-- Dinonaktifkan sementara dari sidebar (jangan dihapus — rute & fitur /core/document tetap aktif) --}}
            @if(false)
            <a href="{{ route('core.document.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ $isCoreIndexActive ? $navLinkActive : $navLinkIdle }}"
               title="Semua Proyek &amp; Dokumen Pabean">
                <i data-lucide="files" class="w-4 h-4 flex-shrink-0 {{ $isCoreIndexActive ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Semua Proyek</span>
            </a>
            @endif
            <a href="{{ route('bc20.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ $isBc20Active ? $navLinkActive : $navLinkIdle }}"
               title="Pemberitahuan Impor Barang — PIB (BC 2.0 CEISA 4.0)">
                <i data-lucide="file-input" class="w-4 h-4 flex-shrink-0 {{ $isBc20Active ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">BC 2.0 (PIB Impor)</span>
            </a>
            <a href="{{ route('bc30.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ $isBc30Active ? $navLinkActive : $navLinkIdle }}"
               title="Pemberitahuan Ekspor Barang — PEB (BC 3.0 CEISA 4.0)">
                <i data-lucide="file-output" class="w-4 h-4 flex-shrink-0 {{ $isBc30Active ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">BC 3.0 (PEB Ekspor)</span>
            </a>
            @if($isSuper || $u->hasAnyPermission(['ceisa.config', 'document.view', 'setting.manage']))
            <a href="{{ route('config.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('config.*') ? $navLinkActive : $navLinkIdle }}"
               title="Referensi CEISA 4.0, Gateway &amp; Tarif HS BTKI">
                <i data-lucide="sliders-horizontal" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('config.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Referensi CEISA &amp; Gateway</span>
            </a>
            @endif
            {{-- Dinonaktifkan sementara dari sidebar (jangan dihapus — rute & fitur /core/import/sources tetap aktif) --}}
            @if(false && ($isSuper || $u->hasAnyPermission(['setting.manage', 'document.edit'])))
            <a href="{{ route('core.import.sources.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.import.sources.*') ? $navLinkActive : $navLinkIdle }}"
               title="Mapping Batch Import Dokumen &amp; OCR">
                <i data-lucide="upload-cloud" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.import.sources.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Mapping Batch Import</span>
            </a>
            @endif
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 3: DO                                                     -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasPermission('do.view'))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                DO
            </div>
            <a href="{{ route('core.do.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.do.*', 'do.*') ? $navLinkActive : $navLinkIdle }}"
               title="DO Pelayaran, Rilis DO &amp; Monitoring Free Time">
                <i data-lucide="clipboard-check" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.do.*', 'do.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">DO Pelayaran</span>
            </a>
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 4: TRAFFIC                                                -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasPermission('traffic.view'))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Traffic
            </div>
            <a href="{{ route('core.traffic.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.traffic.*', 'traffic.*') ? $navLinkActive : $navLinkIdle }}"
               title="Traffic Pelabuhan, SPPB, Gate Out TPS, Trucking &amp; POD">
                <i data-lucide="truck" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.traffic.*', 'traffic.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Traffic &amp; Pelabuhan</span>
            </a>
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 5: FINANCE                                                -->
        <!-- ============================================================== -->
        @php
            $canFinanceGroup = $isSuper || $u->hasAnyPermission([
                'finance.view', 'finance.invoice', 'finance.invoice.create', 'finance.invoice.edit',
                'finance.deposit.manage', 'finance.bill', 'finance.pay', 'finance.ap_approve',
                'finance.cash_bank.manage', 'finance.export', 'finance.manage',
            ]);
        @endphp
        @if($canFinanceGroup)
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Finance
            </div>
            @if($isSuper || $u->hasAnyPermission(['finance.view', 'finance.manage']))
            <a href="{{ route('finance.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.index') ? $navLinkActive : $navLinkIdle }}"
               title="Ringkasan Finance &amp; Treasury Korporasi">
                <i data-lucide="pie-chart" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.index') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Finance &amp; Treasury</span>
            </a>
            @endif
            @if($isSuper || $u->hasAnyPermission(['finance.view', 'finance.invoice', 'finance.invoice.create', 'finance.invoice.edit', 'finance.manage']))
            <a href="{{ route('finance.invoices.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.invoices.*') ? $navLinkActive : $navLinkIdle }}"
               title="Piutang &amp; Penagihan Invoice Klien">
                <i data-lucide="file-text" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.invoices.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Piutang &amp; Invoice Klien</span>
            </a>
            @endif
            @if($isSuper || $u->hasAnyPermission(['finance.view', 'finance.deposit.manage', 'finance.manage']))
            <a href="{{ route('finance.deposits.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.deposits.*') ? $navLinkActive : $navLinkIdle }}"
               title="Saldo Deposit Klien &amp; Uang Muka Kepabeanan">
                <i data-lucide="wallet" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.deposits.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Deposit Klien (Saldo)</span>
            </a>
            @endif
            @if($isSuper || $u->hasAnyPermission(['finance.view', 'finance.manage']))
            <a href="{{ route('finance.pnl') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.pnl*') ? $navLinkActive : $navLinkIdle }}"
               title="Laporan Laba Rugi (PnL) per Job Pengapalan">
                <i data-lucide="trending-up" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.pnl*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Laporan PnL per Job</span>
            </a>
            @endif
            @if($isSuper || $u->hasAnyPermission(['finance.view', 'finance.bill', 'finance.ap_approve', 'finance.manage']))
            <a href="{{ route('finance.bills.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.bills.*') ? $navLinkActive : $navLinkIdle }}"
               title="Hutang &amp; Tagihan Vendor Pelayaran">
                <i data-lucide="receipt" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.bills.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Hutang Vendor Pelayaran</span>
            </a>
            @endif
            @if($isSuper || $u->hasAnyPermission(['finance.view', 'finance.pay', 'finance.ap_approve', 'finance.manage']))
            <a href="{{ route('finance.approvals') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.approvals*') ? $navLinkActive : $navLinkIdle }}"
               title="Pengajuan Expense &amp; Pencairan Kas Operasional">
                <i data-lucide="banknote" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.approvals*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Expense &amp; Pencairan Kas</span>
            </a>
            @endif
            @if($isSuper || $u->hasAnyPermission(['finance.view', 'finance.cash_bank.manage', 'finance.manage']))
            <a href="{{ route('finance.cash-bank.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.cash-bank.index') ? $navLinkActive : $navLinkIdle }}"
               title="Kas, Rekening Bank &amp; Mutasi">
                <i data-lucide="landmark" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.cash-bank.index') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Kas &amp; Rekening Bank</span>
            </a>
            <a href="{{ route('finance.cash-bank.recon.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.cash-bank.recon.*') ? $navLinkActive : $navLinkIdle }}"
               title="Rekonsiliasi Rekening Koran BCA &amp; Mandiri">
                <i data-lucide="git-compare" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.cash-bank.recon.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Rekonsiliasi Bank</span>
            </a>
            @endif
            @if($isSuper || $u->hasAnyPermission(['finance.view', 'finance.export', 'finance.manage']))
            <a href="{{ route('finance.reports') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.reports*') ? $navLinkActive : $navLinkIdle }}"
               title="Pusat Laporan Keuangan &amp; Arus Kas">
                <i data-lucide="bar-chart-3" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.reports*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Pusat Laporan Keuangan</span>
            </a>
            @endif
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 6: ACCOUNTING                                             -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasPermission('accounting.view'))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Accounting
            </div>
            <a href="{{ route('accounting.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('accounting.index', 'accounting.journals*') && request('tab') !== 'cash_flow' ? $navLinkActive : $navLinkIdle }}"
               title="Akuntansi, Jurnal Umum, Neraca &amp; Buku Besar">
                <i data-lucide="book-open" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('accounting.index', 'accounting.journals*') && request('tab') !== 'cash_flow' ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Akuntansi &amp; Jurnal</span>
            </a>
            <a href="{{ route('accounting.index', ['tab' => 'cash_flow']) }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('accounting.index') && request('tab') === 'cash_flow' ? $navLinkActive : $navLinkIdle }}"
               title="Laporan Arus Kas Korporasi (PSAK 2)">
                <i data-lucide="arrow-left-right" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('accounting.index') && request('tab') === 'cash_flow' ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Arus Kas (PSAK 2)</span>
            </a>
            <a href="{{ route('accounting.governance.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('accounting.governance.*') ? $navLinkActive : $navLinkIdle }}"
               title="Depresiasi Aset Tetap, Revaluasi &amp; RKAP Tahunan">
                <i data-lucide="calculator" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('accounting.governance.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Depresiasi, Revaluasi &amp; RKAP</span>
            </a>
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 7: HRM                                                    -->
        <!-- ============================================================== -->
        @php
            $canHrmGroup = $isSuper || $u->hasAnyPermission(['hrm.portal', 'hrm.view', 'hrm.manage']);
        @endphp
        @if($canHrmGroup)
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                HRM
            </div>
            @if($isSuper || $u->hasAnyPermission(['hrm.portal', 'hrm.view', 'hrm.manage']))
            <a href="{{ route('hrm.portal') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('hrm.portal*') ? $navLinkActive : $navLinkIdle }}"
               title="Absen Harian, Slip Gaji &amp; Portal Karyawan (ESS)">
                <i data-lucide="user-check" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('hrm.portal*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Absen &amp; Portal (ESS)</span>
            </a>
            @endif
            @if($isSuper || $u->hasPermission('hrm.view'))
            <a href="{{ route('hrm.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('hrm.index', 'hrm.employees.*') ? $navLinkActive : $navLinkIdle }}"
               title="Data Karyawan, Absensi &amp; Pengaturan Shift">
                <i data-lucide="id-card" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('hrm.index', 'hrm.employees.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Karyawan, Absensi &amp; Shift</span>
            </a>
            @endif
            @if($isSuper || $u->hasAnyPermission(['hrm.view', 'hrm.ops.manage']))
            <a href="{{ route('hrm.ops.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('hrm.ops.*') ? $navLinkActive : $navLinkIdle }}"
               title="Kontrak Kerja, Hari Libur, PTKP &amp; Exit Clearance">
                <i data-lucide="clipboard-list" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('hrm.ops.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Kontrak, Libur, PTKP &amp; Exit</span>
            </a>
            @endif
            @if($isSuper || $u->hasAnyPermission(['hrm.payroll.create', 'hrm.manage']))
            <a href="{{ route('hrm.payrolls.create') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('hrm.payrolls.*') || request()->routeIs('hrm.payroll.*') ? $navLinkActive : $navLinkIdle }}"
               title="Proses Payroll Bulanan, PPh 21 &amp; BPJS">
                <i data-lucide="briefcase" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('hrm.payrolls.*') || request()->routeIs('hrm.payroll.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Proses Payroll Bulanan</span>
            </a>
            @endif
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 8: CRM                                                    -->
        <!-- ============================================================== -->
        @php
            $canCrmGroup = $isSuper || $u->hasAnyPermission([
                'crm.view', 'crm.manage', 'crm.deal',
                'crm.quotation.create', 'crm.quotation.edit',
                'crm.visit.manage', 'crm.inbox.manage',
            ]);
        @endphp
        @if($canCrmGroup)
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                CRM
            </div>
            @if($isSuper || $u->hasAnyPermission(['crm.view', 'crm.quotation.create', 'crm.quotation.edit']))
            <a href="{{ route('crm.quotations.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('crm.quotations.*') ? $navLinkActive : $navLinkIdle }}"
               title="Penawaran Harga (Quotation) &amp; Sales Order">
                <i data-lucide="file-spreadsheet" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('crm.quotations.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Penawaran (Quotation &amp; SO)</span>
            </a>
            @endif
            @if($isSuper || $u->hasAnyPermission(['crm.view', 'crm.visit.manage']))
            <a href="{{ route('crm.sales-visits.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('crm.sales-visits.*') ? $navLinkActive : $navLinkIdle }}"
               title="Catatan Kunjungan Sales &amp; Verifikasi GPS">
                <i data-lucide="map-pin" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('crm.sales-visits.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Kunjungan Sales (GPS Log)</span>
            </a>
            <a href="{{ route('crm.sales-tracking.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('crm.sales-tracking.*') ? $navLinkActive : $navLinkIdle }}"
               title="Pemantauan Rute &amp; Aktivitas Sales Lapangan">
                <i data-lucide="radar" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('crm.sales-tracking.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Salesman Tracking (Enterprise)</span>
            </a>
            @endif
            @if($isSuper || $u->hasAnyPermission(['crm.view', 'crm.inbox.manage']))
            <a href="{{ route('inbox.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('inbox.*') ? $navLinkActive : $navLinkIdle }}"
               title="Kotak Masuk Terpadu Pelanggan">
                <i data-lucide="inbox" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('inbox.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Kotak Masuk Terpadu</span>
            </a>
            <a href="{{ route('whatsapp.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('whatsapp.*') ? $navLinkActive : $navLinkIdle }}"
               title="WhatsApp Business API (WABA)">
                <i data-lucide="message-circle" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('whatsapp.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">WhatsApp WABA Cloud</span>
            </a>
            <a href="{{ route('social-media.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('social-media.*') ? $navLinkActive : $navLinkIdle }}"
               title="Pengelolaan Media Sosial Multi-Channel">
                <i data-lucide="share-2" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('social-media.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Media Sosial Multi-Channel</span>
            </a>
            @endif
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 9: MASTER DATA (PURE MASTER & REFERENSI DATA ONLY)        -->
        <!-- ============================================================== -->
        @php
            $canMasterData = $isSuper || $u->hasAnyPermission([
                'crm.view', 'crm.client.create', 'crm.client.edit',
                'vendor.view', 'vendor.create', 'vendor.edit', 'do.view', 'traffic.view', 'document.view',
                'accounting.view', 'finance.view', 'tax.view', 'tax.manage', 'tax.export',
                'asset.view', 'asset.create', 'asset.edit', 'hrm.view',
                'setting.view', 'setting.manage',
            ]);
        @endphp
        @if($canMasterData)
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Master Data
            </div>

            @if($isSuper || $u->hasAnyPermission(['crm.view', 'crm.client.create', 'crm.client.edit']))
            <a href="{{ route('crm.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('crm.index', 'crm.clients.*') ? $navLinkActive : $navLinkIdle }}"
               title="Master Klien, PIC &amp; Gudang">
                <i data-lucide="building-2" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('crm.index', 'crm.clients.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Master Klien, PIC &amp; Gudang</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['vendor.view', 'vendor.create', 'vendor.edit', 'crm.view', 'do.view', 'traffic.view', 'setting.view']))
            <a href="{{ route('vendors.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('vendors.*') ? $navLinkActive : $navLinkIdle }}"
               title="Master Vendor Pelayaran, Truk &amp; Tarif">
                <i data-lucide="container" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('vendors.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Vendor Pelayaran &amp; Truk</span>
            </a>
            @endif

            @if($isSuper || $u->hasPermission('document.view'))
            <a href="{{ route('core.client-hs-codes.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.client-hs-codes.*') ? $navLinkActive : $navLinkIdle }}"
               title="Kamus HS Code Klien &amp; Klasifikasi Barang">
                <i data-lucide="book-marked" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.client-hs-codes.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Kamus HS Code Klien</span>
            </a>
            @endif

            @if($isSuper || $u->hasPermission('accounting.view'))
            <a href="{{ route('accounting.coa.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('accounting.coa.*') ? $navLinkActive : $navLinkIdle }}"
               title="Master Akun Perkiraan (Chart of Accounts)">
                <i data-lucide="list-tree" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('accounting.coa.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Master Akun (COA)</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['finance.view', 'accounting.view', 'crm.view', 'setting.view', 'setting.manage']))
            <a href="{{ route('finance.cost-items.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.cost-items.*') ? $navLinkActive : $navLinkIdle }}"
               title="Master Komponen Biaya &amp; Pemetaan COA">
                <i data-lucide="tags" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.cost-items.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Master Komponen Biaya</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['tax.view', 'tax.manage', 'tax.export', 'finance.view', 'accounting.view']))
            <a href="{{ route('finance.tax.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.tax.*') ? $navLinkActive : $navLinkIdle }}"
               title="Aturan Pajak (PPN/PPh) &amp; Kurs CEISA">
                <i data-lucide="percent" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.tax.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Aturan Pajak &amp; Kurs CEISA</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['asset.view', 'asset.create', 'asset.edit', 'hrm.view']))
            <a href="{{ route('assets.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('assets.*') ? $navLinkActive : $navLinkIdle }}"
               title="Master Aset Tetap, Kategori &amp; Penanggung Jawab">
                <i data-lucide="package" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('assets.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Master Aset &amp; Kategori</span>
            </a>
            @endif
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 10: SETTING                                               -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasAnyPermission(['setting.view', 'setting.manage', 'setting.user.manage', 'setting.role.manage', 'setting.template.view', 'setting.template.manage', 'setting.recycle_bin.manage', 'setting.error_log.view', 'setting.error_log.manage', 'setting.system.configure', 'email.manage', 'ai.view']))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Setting
            </div>

            <!-- MENU 1: PUSAT PENGATURAN TERPADU (ALL SETTINGS CENTRALIZED) -->
            @php
                $isSettingActive = request()->routeIs('settings.*', 'setting.*', 'email-center.accounts*', 'ai.*', 'mcp.*');
                $settingCollapseHref = ($isSuper || $u->hasAnyPermission(['setting.view', 'setting.manage', 'setting.user.manage', 'setting.system.configure']))
                    ? route('setting.index')
                    : ($u->hasAnyPermission(['setting.recycle_bin.manage', 'setting.manage'])
                        ? route('settings.recycle-bin.index')
                        : ($u->hasAnyPermission(['setting.role.manage'])
                            ? route('settings.roles.index')
                            : ($u->hasAnyPermission(['setting.template.view', 'setting.template.manage'])
                                ? route('settings.templates.index')
                                : ($u->hasAnyPermission(['setting.error_log.view', 'setting.error_log.manage'])
                                    ? route('settings.error-logs.index')
                                    : ($u->hasPermission('email.manage') ? route('email-center.accounts') : route('ai.index'))))));
            @endphp
            <div x-data="{ open: {{ $isSettingActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ $settingCollapseHref }}'; } else { open = !open; }"
                        :aria-expanded="open.toString()"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isSettingActive ? 'lg:bg-black/[0.08] dark:lg:bg-white/[0.12]' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isSettingActive ? $navGroupActive : $navGroupIdle }}"
                        title="Pengaturan Sistem, RBAC, Template, Akun Email, Log, AI &amp; MCP">
                    <div :class="sidebarCollapsed ? 'lg:flex-none lg:mr-0 lg:justify-center' : 'flex-1 mr-1.5'"
                         class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="settings" class="w-4 h-4 flex-shrink-0 {{ $isSettingActive ? 'text-slate-900 dark:text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">Pengaturan Sistem</span>
                    </div>
                    <i x-show="!sidebarCollapsed"
                       data-lucide="chevron-right"
                       class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isSettingActive ? 'text-slate-600 dark:text-slate-300' : 'text-slate-400 dark:text-slate-500' }}"
                       :class="{ 'rotate-90': open }"></i>
                </button>

                <!-- SUBMENU PENGATURAN TERPUSAT -->
                <div x-show="open && !sidebarCollapsed"
                     x-collapse
                     class="ml-3.5 pl-2.5 border-l border-black/[0.08] dark:border-white/[0.1] space-y-0.5 mt-1 mb-1">
                    @if($isSuper || $u->hasPermission('setting.view'))
                    <a href="{{ route('setting.index', ['tab' => 'feature_modules']) }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('setting.index') && request('tab') === 'feature_modules' ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('setting.index') && request('tab') === 'feature_modules' ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Pengaturan Modul &amp; Fitur</span>
                    </a>
                    @endif
                    @if($isSuper || $u->hasAnyPermission(['setting.view', 'setting.manage', 'setting.user.manage', 'setting.system.configure']))
            <a href="{{ route('setting.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('setting.*') && request('tab') !== 'feature_modules' && !request()->routeIs('settings.roles*') && !request()->routeIs('settings.templates*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('setting.*') && request('tab') !== 'feature_modules' && !request()->routeIs('settings.roles*') && !request()->routeIs('settings.templates*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Pengguna, WABA &amp; Sistem</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasAnyPermission(['setting.role.manage', 'setting.manage', 'setting.view']))
                    <a href="{{ route('settings.roles.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.roles*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.roles*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Master Peran &amp; Akses (RBAC)</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasAnyPermission(['setting.template.view', 'setting.template.manage', 'setting.view']))
                    <a href="{{ route('settings.templates.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.templates*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.templates*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Template Surat &amp; Dokumen</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasAnyPermission(['email.manage', 'setting.manage']))
                    <a href="{{ route('email-center.accounts') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('email-center.accounts*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('email-center.accounts*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Akun Email Divisi (IMAP/SMTP)</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasAnyPermission(['setting.recycle_bin.manage', 'setting.manage']))
                    <a href="{{ route('settings.recycle-bin.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.recycle-bin*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.recycle-bin*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Recycle Bin &amp; Pemulihan</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasAnyPermission(['setting.error_log.view', 'setting.error_log.manage', 'setting.view', 'setting.manage']))
                    <a href="{{ route('settings.error-logs.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.error-logs*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.error-logs*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Error Log &amp; Diagnostik</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasPermission('ai.view') || $u->hasPermission('setting.view'))
                    <a href="{{ route('settings.mcp') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.mcp*') || request()->routeIs('mcp.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.mcp*') || request()->routeIs('mcp.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">MCP Server Protocol</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasPermission('ai.view'))
                    <a href="{{ route('ai.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('ai.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('ai.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Asisten AI &amp; HS Code</span>
                    </a>
                    @endif
                </div>
            </div>
        </div>
        @endif

    </nav>

    <!-- 3. MINIMALIST FOOTER STATUS (Version & System Identity) -->
    <div :class="sidebarCollapsed ? 'lg:px-1 lg:justify-center' : 'px-3.5 justify-between'"
         class="py-2.5 border-t border-black/[0.06] dark:border-white/[0.08] text-[11px] text-black/45 dark:text-white/45 flex items-center shrink-0">
        <span x-show="!sidebarCollapsed" class="truncate font-medium">GENIE ERP v2.4.0</span>
        <span x-show="!sidebarCollapsed" class="inline-flex items-center gap-1.5 font-mono text-[11px] text-[#248A3D] dark:text-[#30D158] font-medium">
            <span class="w-1.5 h-1.5 rounded-full bg-[#34C759]"></span>
            <span>Ready</span>
        </span>
        <span x-show="sidebarCollapsed" class="font-mono text-[11px] text-center w-full">v2.4</span>
    </div>
</aside>
