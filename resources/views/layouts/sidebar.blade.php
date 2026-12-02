<!-- ============================================================== -->
<!-- GENIE ERP - APPLE macOS / iPadOS NAVIGATION SIDEBAR            -->
<!-- Grouped Sections, Hierarchical Menus & Submenus, Dark/Light    -->
<!-- Zero Duplicate Routes & Optimized Domain Grouping              -->
<!-- ============================================================== -->

@php
    $navLinkBase = 'flex items-center gap-2.5 rounded-[10px] font-medium transition-all group min-h-[36px] active:scale-[0.98]';
    $navLinkActive = 'bg-[#0284c7] text-white font-semibold shadow-[0_2px_8px_rgba(2,132,199,0.30)]';
    $navLinkIdle = 'text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-black/[0.04] dark:hover:bg-white/[0.06]';

    $navGroupBase = 'flex items-center rounded-[10px] font-medium transition-all group min-h-[36px] cursor-pointer active:scale-[0.98]';
    $navGroupActive = 'bg-black/[0.05] dark:bg-white/[0.06] text-slate-900 dark:text-white font-semibold';
    $navGroupIdle = 'text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-black/[0.04] dark:hover:bg-white/[0.06]';

    $subLinkBase = 'flex items-center gap-2 px-2.5 py-1.5 rounded-[8px] text-[12px] leading-snug font-medium transition-all active:scale-[0.98]';
    $subLinkActive = 'bg-[#0284c7] text-white font-semibold shadow-[0_1.5px_4px_rgba(2,132,199,0.28)]';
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
     class="fixed inset-0 bg-black/50 backdrop-blur-sm z-40 lg:hidden"
     @click="sidebarOpen = false"></div>

<!-- Sidebar Container -->
<aside :class="{
           'translate-x-0': sidebarOpen,
           '-translate-x-full lg:translate-x-0': !sidebarOpen,
           'lg:w-[272px]': !sidebarCollapsed,
           'lg:w-[68px] is-collapsed': sidebarCollapsed
       }"
       class="app-sidebar fixed inset-y-0 left-0 z-40 flex flex-col bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-2xl border-r border-black/[0.08] dark:border-white/[0.08] text-black/80 dark:text-white/80 transition-all duration-250 ease-out h-screen max-h-screen w-[272px] max-w-[85vw] flex-shrink-0 shadow-xl lg:shadow-none select-none overflow-x-hidden">

    <!-- 1. APPLE macOS STYLE HEADER & BRAND LOGO -->
    <div :class="sidebarCollapsed ? 'lg:h-auto lg:py-3 lg:px-0 lg:flex-col lg:gap-2 lg:justify-center' : 'h-14 px-3.5 justify-between'"
         class="flex items-center border-b border-black/[0.06] dark:border-white/[0.08] bg-white/40 dark:bg-white/[0.02] shrink-0 transition-all duration-200">
        <a href="{{ ($isSuper || $u->hasPermission('dashboard.view')) ? route('dashboard') : route('hrm.portal') }}"
           :class="sidebarCollapsed ? 'lg:justify-center' : ''"
           class="flex items-center gap-2.5 overflow-hidden group min-w-0">
            <div class="w-8 h-8 rounded-[9px] bg-gradient-to-tr from-[#0284c7] to-[#5856D6] flex items-center justify-center text-white font-bold shadow-xs flex-shrink-0">
                <i data-lucide="ship" class="w-4 h-4 text-white"></i>
            </div>
            <div x-show="!sidebarCollapsed" class="transition-opacity duration-200 min-w-0">
                <div class="flex items-center space-x-1.5 leading-none">
                    <span class="font-bold text-[14px] tracking-tight text-black dark:text-white">GENIE</span>
                    <span class="text-[9px] font-bold px-1.5 py-0.5 rounded-[5px] bg-[#0284c7]/10 text-[#0284c7] font-mono leading-none">ERP</span>
                </div>
                <div class="text-[10px] text-black/45 dark:text-white/45 font-medium truncate mt-0.5">Agung Trans Solusindo</div>
            </div>
        </a>

        <!-- Desktop Collapse Button (macOS sidebar toggle) -->
        <button @click="toggleSidebarCollapse()"
                type="button"
                class="hidden lg:flex w-8 h-7 items-center justify-center rounded-[7px] text-black/45 dark:text-white/45 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors cursor-pointer shrink-0"
                title="Sembunyikan / Buka Bilah Samping">
            <i data-lucide="panel-left-close" class="w-4 h-4 transition-transform duration-250" :class="{ 'rotate-180': sidebarCollapsed }"></i>
        </button>

        <!-- Mobile Close Button (40px target) -->
        <button @click="sidebarOpen = false"
                type="button"
                class="lg:hidden min-w-[40px] min-h-[40px] flex items-center justify-center rounded-[8px] text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>

    <!-- 2. MAIN NAVIGATION (APPLE HIG STYLE GROUPED LIST WITH SUBMENUS) -->
    <nav :class="sidebarCollapsed ? 'lg:px-0 lg:py-2.5 lg:space-y-1' : 'px-2.5 py-3 space-y-4'"
         class="flex-1 overflow-y-auto overflow-x-hidden custom-scrollbar text-[12.5px] pb-24 lg:pb-4">

        <!-- ============================================================== -->
        <!-- GRUP 1: UTAMA                                                 -->
        <!-- ============================================================== -->
        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 mb-1.5 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                Utama
            </div>
            @if($isSuper || $u->hasPermission('dashboard.view'))
            <a href="{{ ($isSuper || $u->hasPermission('dashboard.view')) ? route('dashboard') : route('hrm.portal') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('dashboard') ? $navLinkActive : $navLinkIdle }}"
               title="Dashboard & KPI Operasional">
                <i data-lucide="layout-dashboard" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('dashboard') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Dashboard</span>
            </a>
            @endif

            <!-- MENU ABSEN / PORTAL MANDIRI PRIBADI (TERBUKA UNTUK SEMUA ROLE YANG LOGIN) -->
            <a href="{{ route('hrm.portal') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('hrm.portal*') ? $navLinkActive : $navLinkIdle }}"
               title="Absen & Portal Mandiri Karyawan (Presensi, Slip Gaji, Cuti & Kasbon)">
                <i data-lucide="user-check" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('hrm.portal*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Absen</span>
            </a>

            <!-- MENU TO-DO LIST OTOMATIS HARIAN (TERBUKA UNTUK SEMUA ROLE YANG LOGIN) -->
            @php
                $myOpenTodosCount = auth()->check()
                    ? \App\Models\Todo::where('assigned_to_user_id', auth()->id())
                        ->whereIn('status', ['TODO', 'IN_PROGRESS'])
                        ->count()
                    : 0;
            @endphp
            <a href="{{ route('todos.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2 justify-between'"
               class="{{ $navLinkBase }} {{ request()->routeIs('todos.*') ? $navLinkActive : $navLinkIdle }}"
               title="To-Do List Harian Otomatis (07:00 WIB sesuai role) & Delegasi Tugas">
                <div :class="sidebarCollapsed ? 'lg:flex-none lg:justify-center' : 'min-w-0 flex-1 mr-1.5'" class="flex items-center gap-2.5">
                    <i data-lucide="check-square" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('todos.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                    <span x-show="!sidebarCollapsed" class="truncate">To-Do List</span>
                </div>
                @if($myOpenTodosCount > 0)
                    <span x-show="!sidebarCollapsed" class="px-1.5 py-0.5 rounded-full text-[10px] font-bold tabular-nums {{ request()->routeIs('todos.*') ? 'bg-white/20 text-white' : 'bg-[#0284c7]/10 text-[#0284c7] dark:bg-[#0A84FF]/20 dark:text-[#60A5FA]' }}">
                        {{ $myOpenTodosCount > 99 ? '99+' : $myOpenTodosCount }}
                    </span>
                @endif
            </a>

            <!-- MENU APPROVAL CENTER -->
            @if($isSuper || $u->hasAnyPermission(['approval.view', 'approval.manage', 'finance.ap_approve', 'finance.manage', 'document.approve', 'hrm.manage', 'crm.deal', 'setting.manage']))
            @php
                $pendingApprovalsSidebarCount = (auth()->check() && \Illuminate\Support\Facades\Schema::hasTable('approvals'))
                    ? \App\Models\Approval::where('status', 'PENDING')->count()
                    : 0;
            @endphp
            <a href="{{ route('approvals.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2 justify-between'"
               class="{{ $navLinkBase }} {{ request()->routeIs('approvals.*') ? $navLinkActive : $navLinkIdle }}"
               title="Pusat Persetujuan Terpadu (Unified Approval Center)">
                <div :class="sidebarCollapsed ? 'lg:flex-none lg:justify-center' : 'min-w-0 flex-1 mr-1.5'" class="flex items-center gap-2.5">
                    <i data-lucide="shield-check" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('approvals.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                    <span x-show="!sidebarCollapsed" class="truncate">Approval Center</span>
                </div>
                @if($pendingApprovalsSidebarCount > 0)
                    <span x-show="!sidebarCollapsed" class="px-1.5 py-0.5 rounded-full text-[10px] font-bold tabular-nums {{ request()->routeIs('approvals.*') ? 'bg-white/20 text-white' : 'bg-amber-500/15 text-amber-700 dark:text-amber-300' }}">
                        {{ $pendingApprovalsSidebarCount > 99 ? '99+' : $pendingApprovalsSidebarCount }}
                    </span>
                @endif
            </a>
            @endif
        </div>

        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <!-- ============================================================== -->
        <!-- GRUP 2: OPERASIONAL & KEPABEANAN                             -->
        <!-- ============================================================== -->
        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 mb-1.5 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                Operasional & Pabean
            </div>

            <!-- MENU 1: PROYEK PENGAPALAN & DOKUMEN PABEAN (ACCORDION SUBMENU) -->
            @if($isSuper || $u->hasPermission('document.view'))
            @php $isDocActive = request()->routeIs('core.document.*', 'bc20.*', 'bc30.*', 'core.import.index', 'core.import.jump*'); @endphp
            <div x-data="{ open: {{ $isDocActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ route('core.document.index') }}'; } else { open = !open; }"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isDocActive ? 'lg:bg-[#0284c7]/15 dark:lg:bg-[#0A84FF]/20' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isDocActive ? $navGroupActive : $navGroupIdle }}"
                        title="Proyek Pengapalan & Pabean (PIB/PEB)">
                    <div :class="sidebarCollapsed ? 'lg:flex-none lg:mr-0 lg:justify-center' : 'flex-1 mr-1.5'"
                         class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="file-text" class="w-4 h-4 flex-shrink-0 {{ $isDocActive ? 'text-[#0284c7] dark:text-[#0A84FF]' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">Proyek & Pabean</span>
                    </div>
                    <i x-show="!sidebarCollapsed"
                       data-lucide="chevron-right"
                       class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isDocActive ? 'text-slate-600 dark:text-slate-300' : 'text-slate-400 dark:text-slate-500' }}"
                       :class="{ 'rotate-90': open }"></i>
                </button>

                <!-- SUBMENU PROYEK & PABEAN -->
                <div x-show="open && !sidebarCollapsed"
                     x-collapse
                     class="ml-3.5 pl-2.5 border-l border-black/[0.08] dark:border-white/[0.1] space-y-0.5 mt-1 mb-1">
                    @php
                        $isBc20Active = request()->routeIs('bc20.*') || (request()->routeIs('core.document.show') && isset($shipment) && $shipment->type === 'IMPORT');
                        $isBc30Active = request()->routeIs('bc30.*') || (request()->routeIs('core.document.show') && isset($shipment) && $shipment->type === 'EXPORT');
                        $isImportBatchActive = request()->routeIs('core.import.*');
                        $isCoreIndexActive = request()->routeIs('core.document.index') || (!$isBc20Active && !$isBc30Active && !$isImportBatchActive && request()->routeIs('core.document.*'));
                    @endphp
                    <a href="{{ route('core.document.index') }}"
                       class="{{ $subLinkBase }} {{ $isCoreIndexActive ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $isCoreIndexActive ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Semua Proyek</span>
                    </a>
                    <a href="{{ route('bc20.index') }}"
                       class="{{ $subLinkBase }} {{ $isBc20Active ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $isBc20Active ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">BC 2.0 (PIB Impor)</span>
                    </a>
                    <a href="{{ route('bc30.index') }}"
                       class="{{ $subLinkBase }} {{ $isBc30Active ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $isBc30Active ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">BC 3.0 (PEB Ekspor)</span>
                    </a>
                </div>
            </div>
            @endif

            <!-- MENU TRACKING PROJECT (11 POS WORKFLOW) -->
            @if($isSuper || $u->hasPermission('document.view') || $u->hasPermission('traffic.view') || $u->hasPermission('do.view'))
            <a href="{{ route('core.tracking.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.tracking.*') && request('open') !== 'sla' ? $navLinkActive : $navLinkIdle }}"
               title="Tracking Project & Workflow 11 Pos">
                <i data-lucide="milestone" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.tracking.*') && request('open') !== 'sla' ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Tracking 11 Pos</span>
            </a>
            @endif

            <!-- MENU 2: TIM DO (DELIVERY ORDER) -->
            @if($isSuper || $u->hasPermission('do.view'))
            <a href="{{ route('core.do.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.do.*', 'do.*') ? $navLinkActive : $navLinkIdle }}"
               title="Penebusan Delivery Order Pelayaran & Free Time">
                <i data-lucide="clipboard-check" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.do.*', 'do.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">DO Pelayaran</span>
            </a>
            @endif

            <!-- MENU 3: TIM TRAFFIC & LAPANGAN -->
            @if($isSuper || $u->hasPermission('traffic.view'))
            <a href="{{ route('core.traffic.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('core.traffic.*', 'traffic.*') ? $navLinkActive : $navLinkIdle }}"
               title="Penjaluran SPPB, Gate Out TPS & Bukti Serah Terima (POD)">
                <i data-lucide="truck" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('core.traffic.*', 'traffic.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Traffic & Pelabuhan</span>
            </a>
            @endif

        </div>

        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <!-- ============================================================== -->
        <!-- GRUP 3: KEUANGAN & PERPAJAKAN                                 -->
        <!-- ============================================================== -->
        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 mb-1.5 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                Keuangan & Akuntansi
            </div>

            <!-- MENU 1: KEUANGAN (FINANCE) - ACCORDION SUBMENU -->
            @if($isSuper || $u->hasPermission('finance.view'))
            @php $isFinActive = request()->routeIs('finance.invoices.*', 'finance.deposits.*', 'finance.pnl*', 'finance.bills.*', 'finance.approvals*'); @endphp
            <div x-data="{ open: {{ $isFinActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ route('finance.invoices.index') }}'; } else { open = !open; }"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isFinActive ? 'lg:bg-[#34C759]/15 dark:lg:bg-[#30D158]/20' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isFinActive ? $navGroupActive : $navGroupIdle }}"
                        title="Modul Keuangan (Piutang, Deposit, Laba Rugi, Hutang)">
                    <div :class="sidebarCollapsed ? 'lg:flex-none lg:mr-0 lg:justify-center' : 'flex-1 mr-1.5'"
                         class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="wallet" class="w-4 h-4 flex-shrink-0 {{ $isFinActive ? 'text-[#34C759]' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">Keuangan & Kas</span>
                    </div>
                    <i x-show="!sidebarCollapsed"
                       data-lucide="chevron-right"
                       class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isFinActive ? 'text-slate-600 dark:text-slate-300' : 'text-slate-400 dark:text-slate-500' }}"
                       :class="{ 'rotate-90': open }"></i>
                </button>

                <!-- SUBMENU FINANCE -->
                <div x-show="open && !sidebarCollapsed"
                     x-collapse
                     class="ml-3.5 pl-2.5 border-l border-black/[0.08] dark:border-white/[0.1] space-y-0.5 mt-1 mb-1">
                    <a href="{{ route('finance.invoices.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('finance.invoices.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('finance.invoices.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Piutang & Invoice Klien</span>
                    </a>
                    <a href="{{ route('finance.deposits.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('finance.deposits.*') ? $subLinkActive : $subLinkIdle }}"
                       title="Pencatatan Deposit Klien & Pemotongan Piutang">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('finance.deposits.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Deposit Klien (Saldo)</span>
                    </a>
                    <a href="{{ route('finance.pnl') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('finance.pnl*') ? $subLinkActive : $subLinkIdle }}"
                       title="Laporan Profit & Loss (PnL) per Job Order & Margin">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('finance.pnl*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Laporan PnL per Job</span>
                    </a>
                    <a href="{{ route('finance.bills.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('finance.bills.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('finance.bills.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Hutang Vendor Pelayaran</span>
                    </a>
                    <a href="{{ route('finance.approvals') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('finance.approvals*') ? $subLinkActive : $subLinkIdle }}"
                       title="Pengajuan Expense Umum / Non-Proyek, Pencairan Kas & Verifikasi Keuangan">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('finance.approvals*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Expense &amp; Pencairan Kas</span>
                    </a>
                </div>
            </div>
            @endif

            <!-- MENU 2: AKUNTANSI & BUKU BESAR -->
            @if($isSuper || $u->hasPermission('accounting.view'))
            <a href="{{ route('accounting.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('accounting.index', 'accounting.journals*') ? $navLinkActive : $navLinkIdle }}"
               title="Buku Besar, Jurnal Umum, Laba Rugi & Neraca">
                <i data-lucide="book-open" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('accounting.index', 'accounting.journals*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Akuntansi & Jurnal</span>
            </a>
            @endif

            <!-- MENU 3: LAPORAN 4 DIVISI (.XLSX) -->
            @if($isSuper || $u->hasAnyPermission(['dashboard.financial', 'accounting.view', 'finance.view']))
            <a href="{{ route('reports.division.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('reports.division.*') ? $navLinkActive : $navLinkIdle }}"
               title="Reporting 4 Divisi & Ekspor Spreadsheet Excel (.xlsx)">
                <i data-lucide="sheet" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('reports.division.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Laporan 4 Divisi (.xlsx)</span>
            </a>
            @endif

            <!-- MENU 4: PROJECT MANAGEMENT & TO-DO -->
            @if($isSuper || $u->hasAnyPermission(['project.view', 'dashboard.view', 'document.view', 'hrm.view', 'crm.view']))
            <a href="{{ route('projects.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('projects.*') ? $navLinkActive : $navLinkIdle }}"
               title="Project Management & Manajemen Tugas Lintas Divisi">
                <i data-lucide="folder-kanban" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('projects.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Project Management</span>
            </a>
            @endif

            <!-- MENU 6: KALENDER KEGIATAN & AGENDA (GOOGLE CALENDAR) -->
            @if($isSuper || $u->hasAnyPermission(['dashboard.view', 'document.view', 'hrm.view', 'crm.view']))
            <a href="{{ route('calendar.index') }}"
               :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'w-full px-2.5 py-2'"
               class="{{ $navLinkBase }} {{ request()->routeIs('calendar.*') ? $navLinkActive : $navLinkIdle }}"
               title="Kalender Kegiatan, Tenggat & Sinkronisasi Google Calendar">
                <i data-lucide="calendar-days" class="w-4 h-4 flex-shrink-0 {{ request()->routeIs('calendar.*') ? 'text-white' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                <span x-show="!sidebarCollapsed" class="truncate">Kalender &amp; Agenda</span>
            </a>
            @endif
        </div>

        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <!-- ============================================================== -->
        <!-- GRUP 4: KOMERSIAL & SDM                                        -->
        <!-- ============================================================== -->
        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 mb-1.5 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                Komersial & SDM
            </div>

            <!-- MENU 1: CRM & RELASI BISNIS (ACCORDION SUBMENU) -->
            @if($isSuper || $u->hasPermission('crm.view'))
            @php $isCrmActive = request()->routeIs('crm.quotations.*', 'crm.sales-*'); @endphp
            <div x-data="{ open: {{ $isCrmActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ route('crm.quotations.index') }}'; } else { open = !open; }"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isCrmActive ? 'lg:bg-[#0284c7]/15 dark:lg:bg-[#0A84FF]/20' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isCrmActive ? $navGroupActive : $navGroupIdle }}"
                        title="Penawaran Quotation/SO & Aktivitas Kunjungan Sales">
                    <div :class="sidebarCollapsed ? 'lg:flex-none lg:mr-0 lg:justify-center' : 'flex-1 mr-1.5'"
                         class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="users" class="w-4 h-4 flex-shrink-0 {{ $isCrmActive ? 'text-[#0284c7] dark:text-[#0A84FF]' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">CRM &amp; Penjualan</span>
                    </div>
                    <i x-show="!sidebarCollapsed"
                       data-lucide="chevron-right"
                       class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isCrmActive ? 'text-slate-600 dark:text-slate-300' : 'text-slate-400 dark:text-slate-500' }}"
                       :class="{ 'rotate-90': open }"></i>
                </button>

                <!-- SUBMENU CRM & PENJUALAN -->
                <div x-show="open && !sidebarCollapsed"
                     x-collapse
                     class="ml-3.5 pl-2.5 border-l border-black/[0.08] dark:border-white/[0.1] space-y-0.5 mt-1 mb-1">
                    <a href="{{ route('crm.quotations.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('crm.quotations.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('crm.quotations.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Penawaran (Quotation &amp; SO)</span>
                    </a>
                    <a href="{{ route('crm.sales-visits.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('crm.sales-visits.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('crm.sales-visits.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Kunjungan Sales (GPS Log)</span>
                    </a>
                    <a href="{{ route('crm.sales-tracking.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('crm.sales-tracking.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('crm.sales-tracking.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Salesman Tracking (Enterprise)</span>
                    </a>
                </div>
            </div>
            @endif

            <!-- MENU 2: KOMUNIKASI & OMNICHANNEL (ACCORDION SUBMENU) -->
            @php
                $canEmailCenter = $isSuper || $u->hasPermission('finance.view')
                    || $u->hasPermission('document.view')
                    || $u->hasPermission('traffic.view')
                    || $u->hasPermission('hrm.view')
                    || $u->hasPermission('do.view')
                    || $u->hasPermission('setting.manage');
                $canCrmComm = $isSuper || $u->hasPermission('crm.view');
            @endphp
            @if($canCrmComm || $canEmailCenter)
            @php $isCommActive = request()->routeIs('inbox.*', 'whatsapp.*', 'social-media.*', 'email-center.index', 'email-center.thread*', 'email-center.automations*'); @endphp
            <div x-data="{ open: {{ $isCommActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ $canEmailCenter ? route('email-center.index') : route('inbox.index') }}'; } else { open = !open; }"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isCommActive ? 'lg:bg-[#0284c7]/15 dark:lg:bg-[#0A84FF]/20' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isCommActive ? $navGroupActive : $navGroupIdle }}"
                        title="Email Center, Kotak Masuk, WhatsApp Business Cloud & Media Sosial">
                    <div :class="sidebarCollapsed ? 'lg:flex-none lg:mr-0 lg:justify-center' : 'flex-1 mr-1.5'"
                         class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="message-square" class="w-4 h-4 flex-shrink-0 {{ $isCommActive ? 'text-[#0284c7] dark:text-[#0A84FF]' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">Komunikasi & Saluran</span>
                    </div>
                    <i x-show="!sidebarCollapsed"
                       data-lucide="chevron-right"
                       class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isCommActive ? 'text-slate-600 dark:text-slate-300' : 'text-slate-400 dark:text-slate-500' }}"
                       :class="{ 'rotate-90': open }"></i>
                </button>

                <!-- SUBMENU KOMUNIKASI -->
                <div x-show="open && !sidebarCollapsed"
                     x-collapse
                     class="ml-3.5 pl-2.5 border-l border-black/[0.08] dark:border-white/[0.1] space-y-0.5 mt-1 mb-1">
                    @if($canEmailCenter)
                    <a href="{{ route('email-center.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('email-center.index', 'email-center.thread*', 'email-center.automations*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('email-center.index', 'email-center.thread*', 'email-center.automations*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Email Center</span>
                    </a>
                    @endif
                    @if($canCrmComm)
                    <a href="{{ route('inbox.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('inbox.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('inbox.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Kotak Masuk Terpadu</span>
                    </a>
                    <a href="{{ route('whatsapp.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('whatsapp.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('whatsapp.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">WhatsApp WABA Cloud</span>
                    </a>
                    <a href="{{ route('social-media.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('social-media.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('social-media.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Media Sosial Multi-Channel</span>
                    </a>
                    @endif
                </div>
            </div>
            @endif

            <!-- MENU 3: KEPEGAWAIAN (HRM) - ACCORDION SUBMENU -->
            @if($isSuper || $u->hasPermission('hrm.view'))
            @php $isHrmActive = request()->routeIs('hrm.payrolls.*', 'hrm.payroll.*', 'hrm.portal*'); @endphp
            <div x-data="{ open: {{ $isHrmActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ ($isSuper || $u->hasPermission('hrm.manage')) ? route('hrm.payrolls.create') : route('hrm.portal') }}'; } else { open = !open; }"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isHrmActive ? 'lg:bg-[#AF52DE]/15 dark:lg:bg-[#BF5AF2]/20' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isHrmActive ? $navGroupActive : $navGroupIdle }}"
                        title="Penggajian Bulanan & Portal Mandiri Karyawan">
                    <div :class="sidebarCollapsed ? 'lg:flex-none lg:mr-0 lg:justify-center' : 'flex-1 mr-1.5'"
                         class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="briefcase" class="w-4 h-4 flex-shrink-0 {{ $isHrmActive ? 'text-[#AF52DE]' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">Kepegawaian (HRM)</span>
                    </div>
                    <i x-show="!sidebarCollapsed"
                       data-lucide="chevron-right"
                       class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isHrmActive ? 'text-slate-600 dark:text-slate-300' : 'text-slate-400 dark:text-slate-500' }}"
                       :class="{ 'rotate-90': open }"></i>
                </button>

                <!-- SUBMENU HRM -->
                <div x-show="open && !sidebarCollapsed"
                     x-collapse
                     class="ml-3.5 pl-2.5 border-l border-black/[0.08] dark:border-white/[0.1] space-y-0.5 mt-1 mb-1">
                    @if($isSuper || $u->hasPermission('hrm.manage'))
                    <a href="{{ route('hrm.payrolls.create') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('hrm.payrolls.*') || request()->routeIs('hrm.payroll.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('hrm.payrolls.*') || request()->routeIs('hrm.payroll.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Proses Payroll Bulanan</span>
                    </a>
                    @endif
                    <a href="{{ route('hrm.portal') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('hrm.portal*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('hrm.portal*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Portal Mandiri Karyawan (ESS)</span>
                    </a>
                </div>
            </div>
            @endif
        </div>

        <!-- ============================================================== -->
        <!-- GRUP 5: MASTER DATA DINAMIS (TERPUSAT)                         -->
        <!-- ============================================================== -->
        @php
            $canMasterCommercial = $isSuper || $u->hasAnyPermission(['crm.view', 'do.view', 'traffic.view', 'document.view', 'setting.view']);
            $canMasterFinance = $isSuper || $u->hasAnyPermission(['accounting.view', 'finance.view', 'crm.view', 'setting.view', 'setting.manage']);
            $canMasterCustoms = $isSuper || $u->hasAnyPermission(['setting.view', 'setting.manage', 'document.view', 'document.edit', 'do.view', 'traffic.view']);
            $canMasterHrmComms = $isSuper || $u->hasAnyPermission(['hrm.view', 'setting.view', 'setting.manage']);
        @endphp
        @if($canMasterCommercial || $canMasterFinance || $canMasterCustoms || $canMasterHrmComms)
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 mb-1.5 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                Master Data
            </div>

            <!-- 5.1 MASTER KOMERSIAL & LOGISTIK -->
            @if($canMasterCommercial)
            @php $isMasterComActive = request()->routeIs('crm.index', 'crm.clients.*', 'vendors.*', 'core.client-hs-codes.*'); @endphp
            <div x-data="{ open: {{ $isMasterComActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ ($isSuper || $u->hasPermission('crm.view')) ? route('crm.index') : ($u->hasAnyPermission(['do.view', 'traffic.view', 'setting.view']) ? route('vendors.index') : route('core.client-hs-codes.index')) }}'; } else { open = !open; }"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isMasterComActive ? 'lg:bg-[#0284c7]/15 dark:lg:bg-[#0A84FF]/20' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isMasterComActive ? $navGroupActive : $navGroupIdle }}"
                        title="Master Klien, Gudang, Vendor Pelayaran & Truk, Kamus HS Klien">
                    <div :class="sidebarCollapsed ? 'lg:flex-none lg:mr-0 lg:justify-center' : 'flex-1 mr-1.5'"
                         class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="database" class="w-4 h-4 flex-shrink-0 {{ $isMasterComActive ? 'text-[#0284c7] dark:text-[#0A84FF]' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">Komersial &amp; Logistik</span>
                    </div>
                    <i x-show="!sidebarCollapsed"
                       data-lucide="chevron-right"
                       class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isMasterComActive ? 'text-slate-600 dark:text-slate-300' : 'text-slate-400 dark:text-slate-500' }}"
                       :class="{ 'rotate-90': open }"></i>
                </button>
                <div x-show="open && !sidebarCollapsed"
                     x-collapse
                     class="ml-3.5 pl-2.5 border-l border-black/[0.08] dark:border-white/[0.1] space-y-0.5 mt-1 mb-1">
                    @if($isSuper || $u->hasPermission('crm.view'))
                    <a href="{{ route('crm.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('crm.index', 'crm.clients.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('crm.index', 'crm.clients.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Master Klien, PIC &amp; Gudang</span>
                    </a>
                    @endif
                    @if($isSuper || $u->hasAnyPermission(['crm.view', 'do.view', 'traffic.view', 'setting.view']))
                    <a href="{{ route('vendors.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('vendors.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('vendors.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Vendor Pelayaran &amp; Truk</span>
                    </a>
                    @endif
                    @if($isSuper || $u->hasPermission('document.view'))
                    <a href="{{ route('core.client-hs-codes.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('core.client-hs-codes.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('core.client-hs-codes.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Kamus HS Code Klien</span>
                    </a>
                    @endif
                </div>
            </div>
            @endif

            <!-- 5.2 MASTER KEUANGAN, AKUNTANSI & PAJAK -->
            @if($canMasterFinance)
            @php $isMasterFinActive = request()->routeIs('accounting.coa.*', 'finance.cost-items.*', 'finance.cash-bank.*', 'finance.tax.*', 'accounting.governance.*'); @endphp
            <div x-data="{ open: {{ $isMasterFinActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ ($isSuper || $u->hasPermission('accounting.view')) ? route('accounting.coa.index') : route('finance.cost-items.index') }}'; } else { open = !open; }"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isMasterFinActive ? 'lg:bg-[#34C759]/15 dark:lg:bg-[#30D158]/20' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isMasterFinActive ? $navGroupActive : $navGroupIdle }}"
                        title="Master COA, Komponen Biaya, Rekening Kas/Bank, Pajak & Tata Kelola">
                    <div :class="sidebarCollapsed ? 'lg:flex-none lg:mr-0 lg:justify-center' : 'flex-1 mr-1.5'"
                         class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="landmark" class="w-4 h-4 flex-shrink-0 {{ $isMasterFinActive ? 'text-[#34C759]' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">Keuangan &amp; Pajak</span>
                    </div>
                    <i x-show="!sidebarCollapsed"
                       data-lucide="chevron-right"
                       class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isMasterFinActive ? 'text-slate-600 dark:text-slate-300' : 'text-slate-400 dark:text-slate-500' }}"
                       :class="{ 'rotate-90': open }"></i>
                </button>
                <div x-show="open && !sidebarCollapsed"
                     x-collapse
                     class="ml-3.5 pl-2.5 border-l border-black/[0.08] dark:border-white/[0.1] space-y-0.5 mt-1 mb-1">
                    @if($isSuper || $u->hasPermission('accounting.view'))
                    <a href="{{ route('accounting.coa.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('accounting.coa.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('accounting.coa.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Master Akun (COA)</span>
                    </a>
                    @endif
                    @if($isSuper || $u->hasAnyPermission(['finance.view', 'accounting.view', 'crm.view', 'setting.view', 'setting.manage']))
                    <a href="{{ route('finance.cost-items.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('finance.cost-items.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('finance.cost-items.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Master Komponen Biaya</span>
                    </a>
                    @endif
                    @if($isSuper || $u->hasPermission('finance.view'))
                    <a href="{{ route('finance.cash-bank.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('finance.cash-bank.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('finance.cash-bank.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Kas &amp; Rekening Bank</span>
                    </a>
                    @endif
                    @if($isSuper || $u->hasAnyPermission(['finance.view', 'accounting.view']))
                    <a href="{{ route('finance.tax.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('finance.tax.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('finance.tax.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Aturan Pajak &amp; Kurs CEISA</span>
                    </a>
                    @endif
                    @if($isSuper || $u->hasPermission('accounting.view'))
                    <a href="{{ route('accounting.governance.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('accounting.governance.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('accounting.governance.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Akta, Saham &amp; RKAP</span>
                    </a>
                    @endif
                </div>
            </div>
            @endif

            <!-- 5.3 MASTER KEPABEANAN, REFERENSI & SLA -->
            @if($canMasterCustoms)
            @php $isMasterCustomsActive = request()->routeIs('config.*', 'core.import.sources.*') || (request()->routeIs('core.tracking.*') && request('open') === 'sla'); @endphp
            <div x-data="{ open: {{ $isMasterCustomsActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ ($isSuper || $u->hasAnyPermission(['setting.view', 'setting.manage', 'document.view'])) ? route('config.index') : route('core.tracking.index', ['open' => 'sla']) }}'; } else { open = !open; }"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isMasterCustomsActive ? 'lg:bg-[#0284c7]/15 dark:lg:bg-[#0A84FF]/20' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isMasterCustomsActive ? $navGroupActive : $navGroupIdle }}"
                        title="Referensi CEISA 4.0, KPPBC, Pelabuhan, Prasyarat & SLA">
                    <div :class="sidebarCollapsed ? 'lg:flex-none lg:mr-0 lg:justify-center' : 'flex-1 mr-1.5'"
                         class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="sliders-horizontal" class="w-4 h-4 flex-shrink-0 {{ $isMasterCustomsActive ? 'text-[#0284c7] dark:text-[#0A84FF]' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">Kepabeanan &amp; SLA</span>
                    </div>
                    <i x-show="!sidebarCollapsed"
                       data-lucide="chevron-right"
                       class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isMasterCustomsActive ? 'text-slate-600 dark:text-slate-300' : 'text-slate-400 dark:text-slate-500' }}"
                       :class="{ 'rotate-90': open }"></i>
                </button>
                <div x-show="open && !sidebarCollapsed"
                     x-collapse
                     class="ml-3.5 pl-2.5 border-l border-black/[0.08] dark:border-white/[0.1] space-y-0.5 mt-1 mb-1">
                    @if($isSuper || $u->hasAnyPermission(['setting.view', 'setting.manage', 'document.view']))
                    <a href="{{ route('config.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('config.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('config.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Referensi CEISA &amp; Gateway</span>
                    </a>
                    @endif
                    @if($isSuper || $u->hasAnyPermission(['document.view', 'do.view', 'traffic.view', 'setting.view', 'setting.manage']))
                    <a href="{{ route('core.tracking.index', ['open' => 'sla']) }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('core.tracking.*') && request('open') === 'sla' ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('core.tracking.*') && request('open') === 'sla' ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Prasyarat &amp; SLA 11 Pos</span>
                    </a>
                    @endif
                    @if($isSuper || $u->hasAnyPermission(['setting.manage', 'document.view', 'document.edit']))
                    <a href="{{ route('core.import.sources.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('core.import.sources.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('core.import.sources.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Mapping Batch Import</span>
                    </a>
                    @endif
                </div>
            </div>
            @endif

            <!-- 5.4 MASTER SDM, ASET & KOMUNIKASI -->
            @if($canMasterHrmComms)
            @php $isMasterHrmActive = request()->routeIs('hrm.index', 'hrm.employees.*', 'hrm.ops.*', 'assets.*', 'email-center.accounts*', 'settings.templates.*'); @endphp
            <div x-data="{ open: {{ $isMasterHrmActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ ($isSuper || $u->hasPermission('hrm.view')) ? route('hrm.index') : ($u->hasPermission('setting.view') ? route('settings.templates.index') : route('email-center.accounts')) }}'; } else { open = !open; }"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isMasterHrmActive ? 'lg:bg-[#AF52DE]/15 dark:lg:bg-[#BF5AF2]/20' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isMasterHrmActive ? $navGroupActive : $navGroupIdle }}"
                        title="Master Karyawan, Libur & PTKP, Aset, Akun Email Divisi & Template Dokumen">
                    <div :class="sidebarCollapsed ? 'lg:flex-none lg:mr-0 lg:justify-center' : 'flex-1 mr-1.5'"
                         class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="layers" class="w-4 h-4 flex-shrink-0 {{ $isMasterHrmActive ? 'text-[#AF52DE]' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-900 dark:group-hover:text-white' }}"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">SDM, Aset &amp; Template</span>
                    </div>
                    <i x-show="!sidebarCollapsed"
                       data-lucide="chevron-right"
                       class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isMasterHrmActive ? 'text-slate-600 dark:text-slate-300' : 'text-slate-400 dark:text-slate-500' }}"
                       :class="{ 'rotate-90': open }"></i>
                </button>
                <div x-show="open && !sidebarCollapsed"
                     x-collapse
                     class="ml-3.5 pl-2.5 border-l border-black/[0.08] dark:border-white/[0.1] space-y-0.5 mt-1 mb-1">
                    @if($isSuper || $u->hasPermission('hrm.view'))
                    <a href="{{ route('hrm.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('hrm.index', 'hrm.employees.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('hrm.index', 'hrm.employees.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Master Karyawan &amp; Shift</span>
                    </a>
                    <a href="{{ route('hrm.ops.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('hrm.ops.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('hrm.ops.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Hari Libur, PTKP &amp; Kontrak</span>
                    </a>
                    <a href="{{ route('assets.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('assets.*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('assets.*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Master Aset &amp; Kategori</span>
                    </a>
                    @endif
                    @if($isSuper || $u->hasPermission('setting.manage'))
                    <a href="{{ route('email-center.accounts') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('email-center.accounts*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('email-center.accounts*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Master Akun Email Divisi</span>
                    </a>
                    @endif
                    @if($isSuper || $u->hasPermission('setting.view'))
                    <a href="{{ route('settings.templates.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.templates*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.templates*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Master Template &amp; Dokumen</span>
                    </a>
                    @endif
                </div>
            </div>
            @endif
        </div>
        @endif

        <!-- ============================================================== -->
        <!-- GRUP 6: TATA KELOLA & TEKNOLOGI                                -->
        <!-- ============================================================== -->
        @if($isSuper || $u->hasPermission('setting.view') || $u->hasPermission('setting.manage') || $u->hasPermission('ai.view'))
        <div x-show="sidebarCollapsed" x-cloak class="hidden lg:block w-7 h-px mx-auto my-2 bg-black/[0.08] dark:bg-white/[0.1]"></div>

        <div :class="sidebarCollapsed ? 'lg:space-y-1' : 'space-y-0.5'">
            <div x-show="!sidebarCollapsed" class="px-2.5 mb-1.5 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                Tata Kelola & Sistem
            </div>

            <!-- MENU 1: PUSAT PENGATURAN TERPADU (ALL SETTINGS CENTRALIZED) -->
            @php $isSettingActive = request()->routeIs('settings.roles*', 'settings.recycle-bin*', 'settings.mcp*', 'setting.*', 'ai.*', 'mcp.*'); @endphp
            <div x-data="{ open: {{ $isSettingActive ? 'true' : 'false' }} }" class="space-y-0.5">
                <button type="button"
                        @click="if (sidebarCollapsed) { window.location.href = '{{ route('setting.index') }}'; } else { open = !open; }"
                        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center {{ $isSettingActive ? 'lg:bg-black/[0.08] dark:lg:bg-white/[0.12]' : '' }}' : 'w-full px-2.5 py-2 justify-between'"
                        class="{{ $navGroupBase }} {{ $isSettingActive ? $navGroupActive : $navGroupIdle }}"
                        title="Pusat Pengaturan Seluruh Fitur, RBAC, Recycle Bin, AI & MCP">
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
                    <a href="{{ route('setting.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('setting.*') && request('tab') !== 'feature_modules' && !request()->routeIs('settings.roles*') && !request()->routeIs('settings.templates*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('setting.*') && request('tab') !== 'feature_modules' && !request()->routeIs('settings.roles*') && !request()->routeIs('settings.templates*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Pengguna, WABA &amp; Sistem</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasPermission('setting.manage') || $u->hasPermission('setting.view'))
                    <a href="{{ route('settings.roles.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.roles*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.roles*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Master Peran &amp; Akses (RBAC)</span>
                    </a>
                    @endif

                    @if($isSuper || $u->hasPermission('setting.manage'))
                    <a href="{{ route('settings.recycle-bin.index') }}"
                       class="{{ $subLinkBase }} {{ request()->routeIs('settings.recycle-bin*') ? $subLinkActive : $subLinkIdle }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ request()->routeIs('settings.recycle-bin*') ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        <span class="truncate">Recycle Bin &amp; Pemulihan</span>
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
        <span x-show="!sidebarCollapsed" class="font-mono text-[10px] text-[#34C759] font-semibold">● Ready</span>
        <span x-show="sidebarCollapsed" class="font-mono text-[10px] text-center w-full">v2.4</span>
    </div>
</aside>
