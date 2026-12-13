<!-- ============================================================== -->
<!-- GENIE ERP - MOBILE BOTTOM TAB BAR                              -->
<!-- Active on Mobile Screens (lg:hidden) - Thumb Zone Ergonomics   -->
<!-- ============================================================== -->

<nav class="lg:hidden fixed bottom-0 inset-x-0 bg-white dark:bg-[#1C1C1E] border-t border-black/[0.08] dark:border-white/[0.08] z-30 px-2 py-1 flex items-center justify-around select-none safe-bottom transition-colors"
     style="min-height: 56px;"
     aria-label="Navigasi Bawah Mobile">
    
    <!-- 1. Dashboard -->
    @if(!auth()->check() || auth()->user()->hasPermission('dashboard.view'))
    <a href="{{ route('dashboard') }}" 
       class="flex flex-col items-center justify-center flex-1 min-h-[44px] py-1 text-center transition-colors active:scale-95 group relative {{ request()->routeIs('dashboard') ? 'text-[#0284c7] dark:text-[#0A84FF] font-semibold' : 'text-black/55 dark:text-white/55 hover:text-black dark:hover:text-white font-medium' }}">
        @if(request()->routeIs('dashboard'))
            <span class="absolute -top-1 w-5 h-0.5 rounded-full bg-[#0284c7] dark:bg-[#0A84FF]"></span>
        @endif
        <i data-lucide="layout-grid" class="w-4 h-4 mb-0.5"></i>
        <span class="text-[11px]">Dashboard</span>
    </a>
    @endif

    <!-- 2. Dokumen Pabean (BC 2.0 / 3.0) -->
    @if(!auth()->check() || auth()->user()->hasPermission('document.view'))
    <a href="{{ route('bc20.index') }}" 
       class="flex flex-col items-center justify-center flex-1 min-h-[44px] py-1 text-center transition-colors active:scale-95 group relative {{ request()->routeIs('core.document.*', 'bc20.*', 'bc30.*') ? 'text-[#0284c7] dark:text-[#0A84FF] font-semibold' : 'text-black/55 dark:text-white/55 hover:text-black dark:hover:text-white font-medium' }}">
        @if(request()->routeIs('core.document.*', 'bc20.*', 'bc30.*'))
            <span class="absolute -top-1 w-5 h-0.5 rounded-full bg-[#0284c7] dark:bg-[#0A84FF]"></span>
        @endif
        <i data-lucide="file-text" class="w-4 h-4 mb-0.5"></i>
        <span class="text-[11px]">Pabean</span>
    </a>
    @endif

    <!-- 3. DO & Pelabuhan -->
    @if(!auth()->check() || auth()->user()->hasPermission('do.view') || auth()->user()->hasPermission('traffic.view'))
    <a href="{{ auth()->user()?->hasPermission('do.view') ? route('core.do.index') : route('core.traffic.index') }}" 
       class="flex flex-col items-center justify-center flex-1 min-h-[44px] py-1 text-center transition-colors active:scale-95 group relative {{ request()->routeIs('core.do.*', 'core.traffic.*', 'do.*', 'traffic.*') ? 'text-[#0284c7] dark:text-[#0A84FF] font-semibold' : 'text-black/55 dark:text-white/55 hover:text-black dark:hover:text-white font-medium' }}">
        @if(request()->routeIs('core.do.*', 'core.traffic.*', 'do.*', 'traffic.*'))
            <span class="absolute -top-1 w-5 h-0.5 rounded-full bg-[#0284c7] dark:bg-[#0A84FF]"></span>
        @endif
        <i data-lucide="truck" class="w-4 h-4 mb-0.5"></i>
        <span class="text-[11px]">DO &amp; Traffic</span>
    </a>
    @endif

    <!-- 4. Keuangan & Kas -->
    @if(!auth()->check() || auth()->user()->hasPermission('finance.view'))
    <a href="{{ route('finance.invoices.index') }}" 
       class="flex flex-col items-center justify-center flex-1 min-h-[44px] py-1 text-center transition-colors active:scale-95 group relative {{ request()->routeIs('finance.*', 'accounting.*') ? 'text-[#0284c7] dark:text-[#0A84FF] font-semibold' : 'text-black/55 dark:text-white/55 hover:text-black dark:hover:text-white font-medium' }}">
        @if(request()->routeIs('finance.*', 'accounting.*'))
            <span class="absolute -top-1 w-5 h-0.5 rounded-full bg-[#0284c7] dark:bg-[#0A84FF]"></span>
        @endif
        <i data-lucide="wallet" class="w-4 h-4 mb-0.5"></i>
        <span class="text-[11px]">Keuangan</span>
    </a>
    @endif

    <!-- 5. Menu Lainnya -->
    <button type="button" 
            @click="mobileMenuOpen = true"
            aria-label="Buka menu modul lainnya"
            class="flex flex-col items-center justify-center flex-1 min-h-[44px] py-1 text-center text-black/55 dark:text-white/55 hover:text-black dark:hover:text-white transition-colors active:scale-95 cursor-pointer">
        <i data-lucide="grid" class="w-4 h-4 mb-0.5"></i>
        <span class="text-[11px]">Lainnya</span>
    </button>
</nav>

<!-- Mobile Bottom Sheet Menu Modal -->
<div x-show="mobileMenuOpen"
     x-cloak
     class="fixed inset-0 z-[200] lg:hidden flex flex-col justify-end"
     role="dialog"
     aria-modal="true"
     aria-label="Menu Modul GENIE"
     @keydown.escape.window="mobileMenuOpen = false">
    <!-- Backdrop -->
    <div x-show="mobileMenuOpen"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="mobileMenuOpen = false"
         class="fixed inset-0 bg-black/50"></div>

    <!-- Sheet Card Container -->
    <div x-show="mobileMenuOpen"
         x-transition:enter="transition ease-out duration-300 transform"
         x-transition:enter-start="translate-y-full"
         x-transition:enter-end="translate-y-0"
         x-transition:leave="transition ease-in duration-200 transform"
         x-transition:leave-start="translate-y-0"
         x-transition:leave-end="translate-y-full"
         class="relative bg-white dark:bg-[#1C1C1E] rounded-t-[28px] border-t border-black/10 dark:border-white/10 shadow-2xl p-5 max-h-[80vh] overflow-y-auto space-y-4">
        
        <!-- Grab Handle -->
        <div class="w-10 h-1 bg-black/20 dark:bg-white/20 rounded-full mx-auto mb-2"></div>

        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/10">
            <div class="text-sm font-bold text-black/90 dark:text-white/90">Menu Modul GENIE</div>
            <button type="button" @click="mobileMenuOpen = false" aria-label="Tutup Menu" class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-full text-black/45 dark:text-white/45 hover:text-black/75 dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <!-- Quick Grid Modules -->
        <div class="grid grid-cols-4 gap-3 text-center">
            @if(!auth()->check() || auth()->user()->hasPermission('crm.view'))
            <a href="{{ route('crm.index') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 min-h-[44px] rounded-2xl bg-black/[0.04] dark:bg-white/[0.06] hover:bg-black/[0.08] dark:hover:bg-white/[0.1] transition-colors">
                <i data-lucide="users" class="w-5 h-5 text-black/75 dark:text-white/80"></i>
                <span class="text-[11px] font-medium">Klien</span>
            </a>
            @endif
            @if(!auth()->check() || auth()->user()->hasPermission('hrm.view'))
            <a href="{{ route('hrm.index') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 min-h-[44px] rounded-2xl bg-black/[0.04] dark:bg-white/[0.06] hover:bg-black/[0.08] dark:hover:bg-white/[0.1] transition-colors">
                <i data-lucide="user-check" class="w-5 h-5 text-black/75 dark:text-white/80"></i>
                <span class="text-[11px] font-medium">HRM</span>
            </a>
            @endif
            @if(!auth()->check() || auth()->user()->hasAnyPermission(['crm.view', 'do.view', 'traffic.view', 'setting.view']))
            <a href="{{ route('vendors.index') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 min-h-[44px] rounded-2xl bg-black/[0.04] dark:bg-white/[0.06] hover:bg-black/[0.08] dark:hover:bg-white/[0.1] transition-colors">
                <i data-lucide="anchor" class="w-5 h-5 text-black/75 dark:text-white/80"></i>
                <span class="text-[11px] font-medium">Vendor</span>
            </a>
            @endif
            @if(!auth()->check() || auth()->user()->hasPermission('finance.view'))
            <a href="{{ route('finance.cash-bank.index') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 min-h-[44px] rounded-2xl bg-black/[0.04] dark:bg-white/[0.06] hover:bg-black/[0.08] dark:hover:bg-white/[0.1] transition-colors">
                <i data-lucide="landmark" class="w-5 h-5 text-black/75 dark:text-white/80"></i>
                <span class="text-[11px] font-medium">Kas &amp; Bank</span>
            </a>
            @endif
            @if(!auth()->check() || auth()->user()->hasPermission('crm.view'))
            <a href="{{ route('whatsapp.index') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 min-h-[44px] rounded-2xl bg-black/[0.04] dark:bg-white/[0.06] hover:bg-black/[0.08] dark:hover:bg-white/[0.1] transition-colors">
                <i data-lucide="message-circle" class="w-5 h-5 text-black/75 dark:text-white/80"></i>
                <span class="text-[11px] font-medium">WhatsApp</span>
            </a>
            <a href="{{ route('social-media.index') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 min-h-[44px] rounded-2xl bg-black/[0.04] dark:bg-white/[0.06] hover:bg-black/[0.08] dark:hover:bg-white/[0.1] transition-colors">
                <i data-lucide="share-2" class="w-5 h-5 text-black/75 dark:text-white/80"></i>
                <span class="text-[11px] font-medium">Sosial</span>
            </a>
            @endif
            <a href="{{ route('todos.index') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 min-h-[44px] rounded-2xl bg-black/[0.04] dark:bg-white/[0.06] hover:bg-black/[0.08] dark:hover:bg-white/[0.1] transition-colors">
                <i data-lucide="check-square" class="w-5 h-5 text-black/75 dark:text-white/80"></i>
                <span class="text-[11px] font-medium">Tugas</span>
            </a>
            @if(!auth()->check() || auth()->user()->hasPermission('setting.view') || auth()->user()->hasPermission('setting.manage'))
            <a href="{{ route('settings.roles.index') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 min-h-[44px] rounded-2xl bg-black/[0.04] dark:bg-white/[0.06] hover:bg-black/[0.08] dark:hover:bg-white/[0.1] transition-colors">
                <i data-lucide="shield" class="w-5 h-5 text-black/75 dark:text-white/80"></i>
                <span class="text-[11px] font-medium">Hak Akses</span>
            </a>
            @endif
        </div>

        <!-- Profile, ESS Portal & Logout Link -->
        <div class="pt-3 border-t border-black/5 dark:border-white/10 flex items-center justify-between gap-2">
            <div class="flex items-center gap-3">
                @if(!auth()->check() || auth()->user()->hasAnyPermission(['hrm.portal', 'hrm.view', 'hrm.manage']))
                <a href="{{ route('hrm.portal') }}" class="inline-flex items-center gap-1.5 min-h-[44px] text-xs font-semibold text-sky-600 dark:text-sky-400">
                    <i data-lucide="user-check" class="w-4 h-4"></i>
                    <span>Absensi / ESS</span>
                </a>
                @endif
                <a href="{{ route('profile') }}" class="inline-flex items-center gap-1.5 min-h-[44px] text-xs font-semibold text-black/80 dark:text-white/80">
                    <i data-lucide="user" class="w-4 h-4 text-slate-500"></i>
                    <span>Profil</span>
                </a>
            </div>
            <form action="{{ route('logout') }}" method="POST" class="inline">
                @csrf
                <button type="submit" class="min-h-[44px] px-2 text-xs font-semibold text-rose-600 hover:underline cursor-pointer">
                    Keluar
                </button>
            </form>
        </div>
    </div>
</div>
