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
       class="app-sidebar fixed inset-y-0 left-0 z-50 flex flex-col bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-2xl border-r border-black/[0.08] dark:border-white/[0.08] text-black/80 dark:text-white/80 transition-[transform,width] duration-250 ease-out h-screen max-h-screen w-[272px] max-w-[85vw] flex-shrink-0 shadow-xl lg:shadow-none select-none overflow-x-hidden">

    <!-- 1. APPLE macOS STYLE HEADER & BRAND LOGO -->
    <div :class="sidebarCollapsed ? 'lg:h-auto lg:py-3 lg:px-0 lg:flex-col lg:gap-2 lg:justify-center' : 'h-14 px-3.5 justify-between'"
         class="flex items-center border-b border-black/[0.06] dark:border-white/[0.08] bg-white/40 dark:bg-white/[0.02] shrink-0 transition-colors duration-200">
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
                title="Sembunyikan / Buka Bilah Samping">
            <i data-lucide="panel-left-close" class="w-4 h-4 transition-transform duration-250" :class="{ 'rotate-180': sidebarCollapsed }"></i>
        </button>

        <!-- Mobile Close Button (44px target) -->
        <button @click="sidebarOpen = false"
                type="button"
                class="lg:hidden min-w-[44px] min-h-[44px] flex items-center justify-center rounded-[8px] text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>

    <!-- 2. MAIN NAVIGATION (APPLE HIG 10-GROUP ARCHITECTURE) -->
    <nav :class="sidebarCollapsed ? 'lg:px-0 lg:py-2.5 lg:space-y-1' : 'px-2.5 py-3 space-y-4'"
         class="flex-1 overflow-y-auto overflow-x-hidden custom-scrollbar text-[12.5px] pb-24 lg:pb-4">

        @php
            $canEmailCenter = $isSuper || $u->hasPermission('finance.view')
                || $u->hasPermission('document.view')
                || $u->hasPermission('traffic.view')
                || $u->hasPermission('hrm.view')
                || $u->hasPermission('do.view')
                || $u->hasPermission('crm.view')
                || $u->hasPermission('setting.manage');
        @endphp

        <!-- ============================================================== -->
        <!-- GRUP 1: WORKSPACE                                              -->
        <!-- ============================================================== -->
        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Workspace
            </div>

            @if($isSuper || $u->hasPermission('dashboard.view'))
            <a href="{{ route('dashboard') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('dashboard') ? $navLinkActive : $navLinkIdle }}"
               title="Executive Operations Dashboard &amp; KPI">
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
               title="Task Management, Daily To-Do &amp; Delegasi Tugas">
                <div :class="sidebarCollapsed ? 'lg:flex-none lg:justify-center' : 'min-w-0 flex-1 mr-1.5'" class="flex items-center gap-2.5">
                    <i data-lucide="check-square" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('todos.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                    <span x-show="!sidebarCollapsed" class="truncate">Task Management</span>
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
               title="Unified Approval Center (Otorisasi Lintas Divisi)">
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
               title="Shipment Tracking &amp; 11-Stage Operational Workflow">
                <i data-lucide="milestone" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.tracking.*') && request('open') !== 'sla' ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Shipment Tracking</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['project.view', 'dashboard.view', 'document.view', 'hrm.view', 'crm.view']))
            <a href="{{ route('projects.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('projects.*') ? $navLinkActive : $navLinkIdle }}"
               title="Enterprise Project Management &amp; Cross-Division Tasks">
                <i data-lucide="folder-kanban" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('projects.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Project Management</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['dashboard.view', 'document.view', 'hrm.view', 'crm.view']))
            <a href="{{ route('calendar.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('calendar.*') ? $navLinkActive : $navLinkIdle }}"
               title="Corporate Calendar, Deadlines &amp; Google Calendar Sync">
                <i data-lucide="calendar-days" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('calendar.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Corporate Calendar</span>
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
               title="Enterprise Email Center (IMAP/SMTP Multi-Division)">
                <span class="flex items-center gap-2.5 min-w-0 relative">
                    <i data-lucide="mail" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('email-center.index', 'email-center.thread*', 'email-center.automations*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                    @if($sidebarUnreadEmails > 0)
                        <span x-show="sidebarCollapsed" class="w-2 h-2 rounded-full bg-rose-500 absolute -top-0.5 -right-0.5"></span>
                    @endif
                    <span x-show="!sidebarCollapsed" class="truncate">Email Center</span>
                </span>
                @if($sidebarUnreadEmails > 0)
                    <span x-show="!sidebarCollapsed"
                          class="px-1.5 py-0.5 rounded-full text-[10px] font-mono font-bold leading-none {{ request()->routeIs('email-center.index', 'email-center.thread*', 'email-center.automations*') ? 'bg-white text-[#0284c7]' : 'bg-rose-500 text-white' }}">
                        {{ $sidebarUnreadEmails > 99 ? '99+' : $sidebarUnreadEmails }}
                    </span>
                @endif
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['dashboard.financial', 'accounting.view', 'finance.view']))
            <a href="{{ route('reports.division.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('reports.division.*') ? $navLinkActive : $navLinkIdle }}"
               title="Division Reports &amp; Excel Export (.xlsx)">
                <i data-lucide="sheet" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('reports.division.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Division Reports</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['dashboard.financial', 'finance.view', 'accounting.view', 'document.view', 'do.view']))
            <a href="{{ route('reports.workflow-kpi.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('reports.workflow-kpi.*') ? $navLinkActive : $navLinkIdle }}"
               title="Operational KPI &amp; SLA Lead Time (Customs &amp; DO)">
                <i data-lucide="activity" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('reports.workflow-kpi.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Operational KPI</span>
            </a>
            @endif
        </div>

        <!-- ============================================================== -->
        <!-- GRUP 2: CUSTOMS & CLEARANCE                                    -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasPermission('document.view'))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Customs &amp; Clearance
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
               title="Shipment Orders &amp; Customs Documentation">
                <i data-lucide="files" class="w-4 h-4 flex-shrink-0 {{ $isCoreIndexActive ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Shipment Orders</span>
            </a>
            @endif
            <a href="{{ route('bc20.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ $isBc20Active ? $navLinkActive : $navLinkIdle }}"
               title="Import Declaration — PIB (BC 2.0 CEISA 4.0)">
                <i data-lucide="file-input" class="w-4 h-4 flex-shrink-0 {{ $isBc20Active ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Import Declaration (PIB)</span>
            </a>
            <a href="{{ route('bc30.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ $isBc30Active ? $navLinkActive : $navLinkIdle }}"
               title="Export Declaration — PEB (BC 3.0 CEISA 4.0)">
                <i data-lucide="file-output" class="w-4 h-4 flex-shrink-0 {{ $isBc30Active ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Export Declaration (PEB)</span>
            </a>
            <a href="{{ route('config.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('config.*') ? $navLinkActive : $navLinkIdle }}"
               title="CEISA 4.0 Gateway &amp; BTKI HS Tariff Reference">
                <i data-lucide="sliders-horizontal" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('config.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">CEISA 4.0 &amp; HS Tariff</span>
            </a>
            {{-- Dinonaktifkan sementara dari sidebar (jangan dihapus — rute & fitur /core/import/sources tetap aktif) --}}
            @if(false && ($isSuper || $u->hasAnyPermission(['setting.manage', 'document.edit'])))
            <a href="{{ route('core.import.sources.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.import.sources.*') ? $navLinkActive : $navLinkIdle }}"
               title="Batch Document Import &amp; OCR Mapping">
                <i data-lucide="upload-cloud" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.import.sources.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Batch Document Import</span>
            </a>
            @endif
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 3: DELIVERY ORDER (DO)                                    -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasPermission('do.view'))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Delivery Order
            </div>
            <a href="{{ route('core.do.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.do.*', 'do.*') ? $navLinkActive : $navLinkIdle }}"
               title="Delivery Order (DO) Release, Shipping Line &amp; Free Time">
                <i data-lucide="clipboard-check" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.do.*', 'do.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Delivery Order (DO)</span>
            </a>
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 4: TRAFFIC & LOGISTICS                                    -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasPermission('traffic.view'))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Traffic &amp; Logistics
            </div>
            <a href="{{ route('core.traffic.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.traffic.*', 'traffic.*') ? $navLinkActive : $navLinkIdle }}"
               title="Port Clearance (SPPB), Gate Out TPS, Trucking &amp; POD">
                <i data-lucide="truck" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.traffic.*', 'traffic.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Port Clearance &amp; Trucking</span>
            </a>
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 5: FINANCE & TREASURY                                     -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasPermission('finance.view'))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Finance &amp; Treasury
            </div>
            <a href="{{ route('finance.invoices.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.invoices.*') ? $navLinkActive : $navLinkIdle }}"
               title="Accounts Receivable (AR) — Client Invoicing &amp; Billing">
                <i data-lucide="file-text" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.invoices.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Accounts Receivable (AR)</span>
            </a>
            <a href="{{ route('finance.deposits.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.deposits.*') ? $navLinkActive : $navLinkIdle }}"
               title="Customer Deposits &amp; Customs Escrow Ledger">
                <i data-lucide="wallet" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.deposits.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Customer Deposits</span>
            </a>
            <a href="{{ route('finance.pnl') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.pnl*') ? $navLinkActive : $navLinkIdle }}"
               title="Job Profit &amp; Loss (P&amp;L) &amp; Shipment Margin Analysis">
                <i data-lucide="trending-up" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.pnl*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Job Profit &amp; Loss (P&amp;L)</span>
            </a>
            <a href="{{ route('finance.bills.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.bills.*') ? $navLinkActive : $navLinkIdle }}"
               title="Accounts Payable (AP) — Vendor Bills &amp; Settlement">
                <i data-lucide="receipt" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.bills.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Accounts Payable (AP)</span>
            </a>
            <a href="{{ route('finance.approvals') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.approvals*') ? $navLinkActive : $navLinkIdle }}"
               title="Expense Requests, Disbursement &amp; Finance Verification">
                <i data-lucide="banknote" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.approvals*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Expense &amp; Disbursement</span>
            </a>
            <a href="{{ route('finance.cash-bank.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.cash-bank.*') ? $navLinkActive : $navLinkIdle }}"
               title="Cash &amp; Bank (Treasury), Transfers &amp; Bank Reconciliation">
                <i data-lucide="landmark" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.cash-bank.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Cash &amp; Bank</span>
            </a>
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
               class="{{ $navLinkBase }} {{ request()->routeIs('accounting.index', 'accounting.journals*') ? $navLinkActive : $navLinkIdle }}"
               title="General Ledger (GL), P&amp;L, Balance Sheet, Trial Balance &amp; Aging">
                <i data-lucide="book-open" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('accounting.index', 'accounting.journals*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">General Ledger (GL)</span>
            </a>
            <a href="{{ route('accounting.governance.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('accounting.governance.*') ? $navLinkActive : $navLinkIdle }}"
               title="Fixed Asset Depreciation, Corporate Legal Deeds &amp; Annual Budget">
                <i data-lucide="calculator" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('accounting.governance.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Fixed Assets &amp; Budget</span>
            </a>
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 7: HUMAN CAPITAL (HRM)                                    -->
        <!-- ============================================================== -->
        @php
            $canHrmGroup = $isSuper || $u->hasAnyPermission(['hrm.portal', 'hrm.view', 'hrm.manage']);
        @endphp
        @if($canHrmGroup)
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Human Capital (HRM)
            </div>
            @if($isSuper || $u->hasAnyPermission(['hrm.portal', 'hrm.view', 'hrm.manage']))
            <a href="{{ route('hrm.portal') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('hrm.portal*') ? $navLinkActive : $navLinkIdle }}"
               title="Employee Self-Service (ESS) — Attendance, Payslips &amp; Leave">
                <i data-lucide="user-check" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('hrm.portal*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Employee Self-Service (ESS)</span>
            </a>
            @endif
            @if($isSuper || $u->hasPermission('hrm.view'))
            <a href="{{ route('hrm.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('hrm.index', 'hrm.employees.*') ? $navLinkActive : $navLinkIdle }}"
               title="Personnel Directory, Attendance, Shifts &amp; Geofencing">
                <i data-lucide="id-card" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('hrm.index', 'hrm.employees.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Personnel &amp; Attendance</span>
            </a>
            <a href="{{ route('hrm.ops.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('hrm.ops.*') ? $navLinkActive : $navLinkIdle }}"
               title="Employment Contracts (PKWT), Cut-Off, Holidays, PTKP &amp; Exit Clearance">
                <i data-lucide="clipboard-list" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('hrm.ops.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">HR Compliance &amp; Contracts</span>
            </a>
            @endif
            @if($isSuper || $u->hasPermission('hrm.manage'))
            <a href="{{ route('hrm.payrolls.create') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('hrm.payrolls.*') || request()->routeIs('hrm.payroll.*') ? $navLinkActive : $navLinkIdle }}"
               title="Monthly Payroll Run, PPh 21 TER &amp; BPJS">
                <i data-lucide="briefcase" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('hrm.payrolls.*') || request()->routeIs('hrm.payroll.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Payroll Management</span>
            </a>
            @endif
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 8: COMMERCIAL & CRM                                       -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasPermission('crm.view'))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Commercial &amp; CRM
            </div>
            <a href="{{ route('crm.quotations.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('crm.quotations.*') ? $navLinkActive : $navLinkIdle }}"
               title="Commercial Quotations &amp; Sales Orders (SO)">
                <i data-lucide="file-spreadsheet" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('crm.quotations.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Quotations &amp; Sales Orders</span>
            </a>
            <a href="{{ route('crm.sales-visits.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('crm.sales-visits.*') ? $navLinkActive : $navLinkIdle }}"
               title="Sales Field Visits &amp; GPS Verification">
                <i data-lucide="map-pin" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('crm.sales-visits.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Sales Field Visits</span>
            </a>
            <a href="{{ route('crm.sales-tracking.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('crm.sales-tracking.*') ? $navLinkActive : $navLinkIdle }}"
               title="Field Sales Tracking &amp; Route Monitoring">
                <i data-lucide="radar" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('crm.sales-tracking.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Field Sales Tracking</span>
            </a>
            <a href="{{ route('inbox.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('inbox.*') ? $navLinkActive : $navLinkIdle }}"
               title="Unified Omnichannel Customer Inbox">
                <i data-lucide="inbox" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('inbox.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Omnichannel Inbox</span>
            </a>
            <a href="{{ route('whatsapp.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('whatsapp.*') ? $navLinkActive : $navLinkIdle }}"
               title="WhatsApp Business API (WABA)">
                <i data-lucide="message-circle" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('whatsapp.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">WhatsApp Business (WABA)</span>
            </a>
            <a href="{{ route('social-media.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('social-media.*') ? $navLinkActive : $navLinkIdle }}"
               title="Multi-Channel Social Media Hub">
                <i data-lucide="share-2" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('social-media.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Social Media Hub</span>
            </a>
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 9: MASTER DATA (PURE MASTER & REFERENSI DATA ONLY)        -->
        <!-- ============================================================== -->
        @php
            $canMasterData = $isSuper || $u->hasAnyPermission([
                'crm.view', 'do.view', 'traffic.view', 'document.view',
                'accounting.view', 'finance.view', 'hrm.view',
                'setting.view', 'setting.manage',
            ]);
        @endphp
        @if($canMasterData)
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Master Data
            </div>

            @if($isSuper || $u->hasPermission('crm.view'))
            <a href="{{ route('crm.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('crm.index', 'crm.clients.*') ? $navLinkActive : $navLinkIdle }}"
               title="Customer Master, PIC Contacts &amp; Warehouses">
                <i data-lucide="building-2" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('crm.index', 'crm.clients.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Customer Master</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['crm.view', 'do.view', 'traffic.view', 'setting.view']))
            <a href="{{ route('vendors.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('vendors.*') ? $navLinkActive : $navLinkIdle }}"
               title="Vendor Master — Shipping Lines, Trucking &amp; Tariffs">
                <i data-lucide="container" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('vendors.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Vendor Master</span>
            </a>
            @endif

            @if($isSuper || $u->hasPermission('document.view'))
            <a href="{{ route('core.client-hs-codes.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.client-hs-codes.*') ? $navLinkActive : $navLinkIdle }}"
               title="Client HS Code Directory &amp; Product Classification">
                <i data-lucide="book-marked" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.client-hs-codes.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">HS Code Directory</span>
            </a>
            @endif

            @if($isSuper || $u->hasPermission('accounting.view'))
            <a href="{{ route('accounting.coa.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('accounting.coa.*') ? $navLinkActive : $navLinkIdle }}"
               title="Chart of Accounts (COA) Master">
                <i data-lucide="list-tree" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('accounting.coa.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Chart of Accounts (COA)</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['finance.view', 'accounting.view', 'crm.view', 'setting.view', 'setting.manage']))
            <a href="{{ route('finance.cost-items.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.cost-items.*') ? $navLinkActive : $navLinkIdle }}"
               title="Cost &amp; Tariff Master &amp; COA Mapping">
                <i data-lucide="tags" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.cost-items.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Cost &amp; Tariff Master</span>
            </a>
            @endif

            @if($isSuper || $u->hasAnyPermission(['finance.view', 'accounting.view']))
            <a href="{{ route('finance.tax.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('finance.tax.*') ? $navLinkActive : $navLinkIdle }}"
               title="Tax Compliance (PPN/PPh) &amp; CEISA Exchange Rates">
                <i data-lucide="percent" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('finance.tax.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Tax &amp; Exchange Rates</span>
            </a>
            @endif

            @if($isSuper || $u->hasPermission('hrm.view'))
            <a href="{{ route('assets.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('assets.*') ? $navLinkActive : $navLinkIdle }}"
               title="Fixed Asset Master, Categories &amp; Employee Custody">
                <i data-lucide="package" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('assets.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Fixed Asset Master</span>
            </a>
            @endif
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 10: ADMINISTRATION                                        -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasPermission('setting.view') || $u->hasPermission('setting.manage') || $u->hasPermission('ai.view'))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 pt-2 mb-1.5 text-[11px] font-semibold text-black/45 dark:text-white/45">
                Administration
            </div>

            <!-- MENU 1: PUSAT PENGATURAN TERPADU (ALL SETTINGS CENTRALIZED) -->
            @php
                $isSettingActive = request()->routeIs('settings.*', 'setting.*', 'email-center.accounts*', 'ai.*', 'mcp.*');
                $settingCollapseHref = ($isSuper || $u->hasPermission('setting.view'))
                    ? route('setting.index')
                    : ($u->hasPermission('setting.manage') ? route('settings.recycle-bin.index') : route('ai.index'));
            @endphp
            <div x-data="{ open: {{ $isSettingActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ $settingCollapseHref }}'; } else { open = !open; }"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isSettingActive ? 'lg:bg-black/[0.08] dark:lg:bg-white/[0.12]' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isSettingActive ? $navGroupActive : $navGroupIdle }}"
                        title="System Settings, RBAC, Templates, Email Accounts, Logs, AI &amp; MCP">
                    <div :class="sidebarCollapsed ? 'lg:flex-none lg:mr-0 lg:justify-center' : 'flex-1 mr-1.5'"
                         class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="settings" class="w-4 h-4 flex-shrink-0 {{ $isSettingActive ? 'text-slate-900 dark:text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">System Settings</span>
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
                        <span class="truncate">Module Configuration</span>
                    </a>
                    <a href="{{ route('setting.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('setting.*') && request('tab') !== 'feature_modules' && !request()->routeIs('settings.roles*') && !request()->routeIs('settings.templates*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('setting.*') && request('tab') !== 'feature_modules' && !request()->routeIs('settings.roles*') && !request()->routeIs('settings.templates*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Users &amp; General Settings</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasPermission('setting.manage') || $u->hasPermission('setting.view'))
                    <a href="{{ route('settings.roles.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.roles*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.roles*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Roles &amp; Permissions (RBAC)</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasPermission('setting.view'))
                    <a href="{{ route('settings.templates.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.templates*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.templates*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Document Templates</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasPermission('setting.manage'))
                    <a href="{{ route('email-center.accounts') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('email-center.accounts*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('email-center.accounts*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Email Accounts (IMAP/SMTP)</span>
                    </a>
                    <a href="{{ route('settings.recycle-bin.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.recycle-bin*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.recycle-bin*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Recycle Bin &amp; Recovery</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasPermission('setting.view') || $u->hasPermission('setting.manage'))
                    <a href="{{ route('settings.error-logs.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.error-logs*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.error-logs*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">System Logs &amp; Diagnostics</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasPermission('ai.view') || $u->hasPermission('setting.view'))
                    <a href="{{ route('settings.mcp') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.mcp*') || request()->routeIs('mcp.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.mcp*') || request()->routeIs('mcp.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">MCP Integration Hub</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasPermission('ai.view'))
                    <a href="{{ route('ai.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('ai.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('ai.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">AI Customs Assistant</span>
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
