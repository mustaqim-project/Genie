<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <!-- No-Flash Theme Bootstrap (Eliminates FOUC) -->
    <script>
        (function() {
            try {
                var theme = localStorage.getItem('genie-theme') || 'light';
                var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (theme === 'dark' || (theme === 'system' && prefersDark)) {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }
                document.documentElement.setAttribute('data-theme', theme);
                if (localStorage.getItem('genie-sidebar-collapsed') === 'true') {
                    document.documentElement.classList.add('sidebar-is-collapsed');
                } else {
                    document.documentElement.classList.remove('sidebar-is-collapsed');
                }
            } catch (e) {}
        })();
    </script>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="GENIE ERP">
    <meta name="theme-color" content="#ffffff">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <title>@yield('title', 'Admin Panel') - GENIE ERP | Freight Forwarding & PPJK Indonesia</title>

    <!-- Design Token Architecture (Apple HIG & 3-Layer Design System) -->
    <link rel="stylesheet" href="{{ asset('css/design-tokens.css') }}">

    <!-- Google Fonts: Inter fallback & JetBrains Mono (Apple SF Pro Tier) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Compiled Vite Assets (Tailwind CSS v4) -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!-- Lucide Icons CDN (Pinned + SRI) -->
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.475.0/dist/umd/lucide.min.js" integrity="sha384-prOTt12iGU6/k2uoXJ3az4BWS2qoxykgxJb6pjfmRK7MYOMnMe7bWWBMPZqxwVks" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

    <!-- Alpine.js Plugins + Core CDN (Pinned + SRI) -->
    <script defer src="https://cdn.jsdelivr.net/npm/@alpinejs/collapse@3.14.8/dist/cdn.min.js" integrity="sha384-NArNwzWsUSF+kY2lgW4YriEkjLqi+J+za6HrENUn/3nZqkBnWbxV22kCJEK5Uu6n" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js" integrity="sha384-X9kJyAubVxnP0hcA+AMMs21U445qsnqhnUF8EBlEpP3a42Kh/JwWjlv2ZcvGfphb" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

    <!-- SweetAlert2 CDN for Enterprise Alerts & Dialogs (Pinned + SRI) -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.15.10/dist/sweetalert2.all.min.js" integrity="sha384-O1kBn1fdY7JEyTHMP/0shbUTh839VvXxg1t758rE9xIUuofX+tobxkHuDyVrMwJK" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

    <link rel="stylesheet" href="{{ asset('css/genie-layout.css') }}?v={{ @filemtime(public_path('css/genie-layout.css')) }}">

    <!-- Global Helpers (from COOCA Design Architecture) -->
    <script src="{{ asset('js/genie-core.js') }}?v={{ @filemtime(public_path('js/genie-core.js')) }}"></script>
    <script defer src="{{ asset('js/genie-searchable-select.js') }}?v={{ @filemtime(public_path('js/genie-searchable-select.js')) }}"></script>

    @stack('styles')
</head>
<body class="h-full bg-[#F2F2F7] dark:bg-[#121214] text-black dark:text-white antialiased selection:bg-[#0284c7]/20 selection:text-[#0284c7] flex flex-col min-h-[100dvh]"
      x-data="{ 
          sidebarOpen: false, 
          mobileMenuOpen: false,
          sidebarCollapsed: localStorage.getItem('genie-sidebar-collapsed') === 'true',
          quickSearchOpen: false,
          searchQuery: '',
          currentTheme: localStorage.getItem('genie-theme') || 'light',
          toggleSidebarCollapse() {
              this.sidebarCollapsed = !this.sidebarCollapsed;
              localStorage.setItem('genie-sidebar-collapsed', this.sidebarCollapsed);
              document.documentElement.classList.toggle('sidebar-is-collapsed', this.sidebarCollapsed);
              window.dispatchEvent(new CustomEvent('sidebar-collapsed-changed', { detail: { collapsed: this.sidebarCollapsed } }));
              this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
          },
          toggleTheme() {
              this.currentTheme = this.currentTheme === 'dark' ? 'light' : 'dark';
              localStorage.setItem('genie-theme', this.currentTheme);
              if (this.currentTheme === 'dark') {
                  document.documentElement.classList.add('dark');
              } else {
                  document.documentElement.classList.remove('dark');
              }
              document.documentElement.setAttribute('data-theme', this.currentTheme);
              this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
          }
      }"
      @keydown.window.prevent.ctrl.k="quickSearchOpen = true"
      @keydown.window.prevent.cmd.k="quickSearchOpen = true"
      @keydown.escape.window="quickSearchOpen = false">

    <div class="min-h-full flex flex-col w-full">

        <!-- ============================================================== -->
        <!-- 1. SIDEBAR NAVIGATION (DESKTOP + MOBILE DRAWER)               -->
        <!-- ============================================================== -->
        @include('layouts.sidebar')

        <!-- ============================================================== -->
        <!-- 2. MAIN CONTENT WRAPPER (TOPBAR + BODY + FOOTER)              -->
        <!-- ============================================================== -->
        <div class="app-main-shell flex-1 flex flex-col min-w-0 w-full min-h-screen transition-[padding] duration-250 ease-out bg-[#F2F2F7] dark:bg-[#121214]">

            <!-- TOPBAR HEADER -->
            @include('layouts.topbar')

            <!-- DYNAMIC FLASH ALERTS (APPLE HIG NOTIFICATIONS & SWEETALERT2 DISPATCHER) -->
            @if(session('success'))
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        if (window.SwalToast) {
                            window.SwalToast.fire({
                                icon: 'success',
                                title: {{ \Illuminate\Support\Js::from(session('success')) }}
                            });
                        }
                    });
                </script>
            @endif
            @if(session('error'))
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        if (window.Swal) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Terjadi Kesalahan',
                                text: {{ \Illuminate\Support\Js::from(session('error')) }},
                                confirmButtonColor: '#0284c7',
                                confirmButtonText: 'Tutup'
                            });
                        }
                    });
                </script>
            @endif
            @if(session('warning'))
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        if (window.Swal) {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Perhatian',
                                text: {{ \Illuminate\Support\Js::from(session('warning')) }},
                                confirmButtonColor: '#0284c7',
                                confirmButtonText: 'Mengerti'
                            });
                        }
                    });
                </script>
            @endif
            @if(session('info'))
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        if (window.SwalToast) {
                            window.SwalToast.fire({
                                icon: 'info',
                                title: {{ \Illuminate\Support\Js::from(session('info')) }}
                            });
                        }
                    });
                </script>
            @endif
            @if($errors->any())
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        if (window.Swal) {
                            const errList = {{ \Illuminate\Support\Js::from($errors->all()) }};
                            const wrap = document.createElement('div');
                            wrap.className = 'text-left text-xs space-y-1.5 mt-2';
                            const heading = document.createElement('div');
                            heading.className = 'font-bold text-slate-700 dark:text-slate-200';
                            heading.textContent = 'Mohon periksa kembali isian berikut:';
                            const ul = document.createElement('ul');
                            ul.className = 'list-disc list-inside space-y-1 text-slate-600 dark:text-slate-300';
                            errList.forEach((msg) => {
                                const li = document.createElement('li');
                                li.textContent = msg;
                                ul.appendChild(li);
                            });
                            wrap.appendChild(heading);
                            wrap.appendChild(ul);
                            Swal.fire({
                                icon: 'error',
                                title: 'Validasi Input Gagal',
                                html: wrap,
                                confirmButtonColor: '#0284c7',
                                confirmButtonText: 'Perbaiki'
                            });
                        }
                    });
                </script>
            @endif

            <div class="w-full px-4 sm:px-6 lg:px-8 pt-4">
                @if(session('success'))
                    <div class="sr-only" role="status" aria-live="polite">{{ session('success') }}</div>
                @endif

                @if(session('error'))
                    <div class="sr-only" role="alert" aria-live="assertive">{{ session('error') }}</div>
                @endif

                @if($errors->any())
                    <div x-data="{ show: true }" 
                         x-show="show" 
                         class="mb-4 p-4 rounded-[14px] bg-[#FF3B30]/10 border border-[#FF3B30]/20 text-[13px] text-[#C41E17] dark:text-[#FF453A]">
                        <div class="flex items-center justify-between font-bold mb-1.5">
                            <div class="flex items-center space-x-2">
                                <i data-lucide="alert-circle" class="w-4 h-4 shrink-0 text-[#FF3B30]"></i>
                                <span>Terdapat beberapa kesalahan validasi input:</span>
                            </div>
                            <button type="button" @click="show = false" aria-label="Tutup peringatan" class="p-1 text-[#C41E17]/70 hover:text-[#C41E17] cursor-pointer">
                                <i data-lucide="x" class="w-4 h-4"></i>
                            </button>
                        </div>
                        <ul class="list-disc list-inside space-y-0.5 pl-2 opacity-90 text-[12px]">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <!-- MAIN VIEW BODY (EXPANDED CANVAS) -->
            <main class="flex-1 pb-24 lg:pb-12 w-full">
                @yield('content')
            </main>

            <!-- ENTERPRISE FOOTER -->
            @include('layouts.footer')

        </div>

    </div>

    <!-- ============================================================== -->
    <!-- GLOBAL SPOTLIGHT COMMAND PALETTE MODAL (CTRL + K / ⌘K)        -->
    <!-- ============================================================== -->
    <div x-show="quickSearchOpen" 
         x-cloak
         data-modal-compact="spotlight"
         class="fixed inset-0 z-[200] overflow-y-auto p-4 sm:p-6 md:p-20 flex items-start justify-center" 
         role="dialog" 
         aria-modal="true"
         aria-label="Navigasi Cepat GENIE">
        
        <!-- Backdrop -->
        <div x-show="quickSearchOpen"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/55" 
             @click="quickSearchOpen = false"></div>

        <!-- Dialog Card -->
        <div x-show="quickSearchOpen"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="mx-auto max-w-2xl w-full transform overflow-hidden rounded-[20px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl transition-colors relative z-10 text-[13px]">
            
            <!-- Search Bar Input -->
            <div class="relative flex items-center px-4 py-3.5 bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/5 dark:border-white/5">
                <i data-lucide="search" class="w-5 h-5 text-black/40 dark:text-white/40 mr-3 flex-shrink-0"></i>
                <input type="text" 
                       x-model="searchQuery"
                       aria-label="Cari dokumen pabean, nomor B/L, kontainer, invoice, atau menu"
                       class="h-10 w-full bg-transparent text-[14px] font-medium text-black dark:text-white placeholder:text-black/40 dark:placeholder:text-white/40 focus:outline-none" 
                       placeholder="Cari Dokumen Pabean, No B/L, Kontainer, Invoice, atau Menu..."
                       autofocus>
                <button type="button" @click="quickSearchOpen = false" aria-label="Tutup pencarian cepat" class="text-[11px] font-mono px-2 py-1 rounded-[8px] bg-black/[0.06] dark:bg-white/[0.08] text-black/60 dark:text-white/60 font-semibold transition-colors cursor-pointer">
                    ESC
                </button>
            </div>

            <!-- Quick Action Shortcuts -->
            <div class="p-4 text-[13px] max-h-96 overflow-y-auto">
                <div class="font-semibold text-[11px] text-black/50 dark:text-white/50 px-2 py-1">Navigasi Cepat</div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mt-1.5">
                    @if(!auth()->check() || auth()->user()->hasPermission('document.view'))
                    <a href="{{ route('core.document.index') }}"
                       x-show="!searchQuery || 'proyek pengapalan shipment orders operasional pengiriman buat kelola berkas ops customs'.includes(searchQuery.toLowerCase())"
                       class="p-2.5 rounded-[12px] hover:bg-black/[0.04] dark:hover:bg-white/[0.04] border border-transparent hover:border-black/5 dark:hover:border-white/5 flex items-center space-x-3 text-black/80 dark:text-white/80 font-medium transition-colors group">
                        <span class="w-8 h-8 rounded-[10px] bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center font-semibold text-xs flex-shrink-0">OPS</span>
                        <div class="truncate">
                            <div class="text-[13px] font-semibold text-black dark:text-white truncate">Proyek Pengapalan</div>
                            <div class="text-[11px] text-black/45 dark:text-white/45 truncate">Kelola proyek pengapalan &amp; dokumen pabean</div>
                        </div>
                    </a>
                    @endif
                    @if(!auth()->check() || auth()->user()->hasPermission('document.create'))
                    <a href="{{ route('bc20.create') }}"
                       x-show="!searchQuery || 'import declaration draft pib bc 2.0 impor ceisa pemberitahuan'.includes(searchQuery.toLowerCase())"
                       class="p-2.5 rounded-[12px] hover:bg-black/[0.04] dark:hover:bg-white/[0.04] border border-transparent hover:border-black/5 dark:hover:border-white/5 flex items-center space-x-3 text-black/80 dark:text-white/80 font-medium transition-colors group">
                        <span class="w-8 h-8 rounded-[10px] bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center font-semibold text-xs flex-shrink-0">PIB</span>
                        <div class="truncate">
                            <div class="text-[13px] font-semibold text-black dark:text-white truncate">Draft PIB Impor (BC 2.0)</div>
                            <div class="text-[11px] text-black/45 dark:text-white/45 truncate">Integrasi CEISA 4.0 DJBC</div>
                        </div>
                    </a>
                    @endif
                    @if(!auth()->check() || auth()->user()->hasPermission('finance.view'))
                    <a href="{{ route('finance.invoices.index') }}"
                       x-show="!searchQuery || 'accounts receivable ar piutang invoice klien inv penagihan billing'.includes(searchQuery.toLowerCase())"
                       class="p-2.5 rounded-[12px] hover:bg-black/[0.04] dark:hover:bg-white/[0.04] border border-transparent hover:border-black/5 dark:hover:border-white/5 flex items-center space-x-3 text-black/80 dark:text-white/80 font-medium transition-colors group">
                        <span class="w-8 h-8 rounded-[10px] bg-[#34C759]/10 text-[#248A3D] dark:text-[#30D158] flex items-center justify-center font-semibold text-xs flex-shrink-0">AR</span>
                        <div class="truncate">
                            <div class="text-[13px] font-semibold text-black dark:text-white truncate">Piutang &amp; Invoice Klien</div>
                            <div class="text-[11px] text-black/45 dark:text-white/45 truncate">Penagihan klien &amp; reimbursement</div>
                        </div>
                    </a>
                    <a href="{{ route('finance.bills.index') }}"
                       x-show="!searchQuery || 'accounts payable ap hutang vendor pelayaran trucking depo'.includes(searchQuery.toLowerCase())"
                       class="p-2.5 rounded-[12px] hover:bg-black/[0.04] dark:hover:bg-white/[0.04] border border-transparent hover:border-black/5 dark:hover:border-white/5 flex items-center space-x-3 text-black/80 dark:text-white/80 font-medium transition-colors group">
                        <span class="w-8 h-8 rounded-[10px] bg-[#FF3B30]/10 text-[#FF3B30] flex items-center justify-center font-semibold text-xs flex-shrink-0">AP</span>
                        <div class="truncate">
                            <div class="text-[13px] font-semibold text-black dark:text-white truncate">Hutang Vendor (AP)</div>
                            <div class="text-[11px] text-black/45 dark:text-white/45 truncate">Tagihan pelayaran, truk &amp; TPS</div>
                        </div>
                    </a>
                    <a href="{{ route('finance.cash-bank.index') }}"
                       x-show="!searchQuery || 'cash bank treasury buku kas rekening cb mutasi transfer'.includes(searchQuery.toLowerCase())"
                       class="p-2.5 rounded-[12px] hover:bg-black/[0.04] dark:hover:bg-white/[0.04] border border-transparent hover:border-black/5 dark:hover:border-white/5 flex items-center space-x-3 text-black/80 dark:text-white/80 font-medium transition-colors group">
                        <span class="w-8 h-8 rounded-[10px] bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center font-semibold text-xs flex-shrink-0">CB</span>
                        <div class="truncate">
                            <div class="text-[13px] font-semibold text-black dark:text-white truncate">Kas &amp; Rekening Bank</div>
                            <div class="text-[11px] text-black/45 dark:text-white/45 truncate">Buku kas, transfer &amp; rekonsiliasi</div>
                        </div>
                    </a>
                    @endif
                    @if(!auth()->check() || auth()->user()->hasPermission('accounting.view'))
                    <a href="{{ route('accounting.index') }}"
                       x-show="!searchQuery || 'general ledger gl buku besar akuntansi jurnal pnl neraca trial balance laporan keuangan'.includes(searchQuery.toLowerCase())"
                       class="p-2.5 rounded-[12px] hover:bg-black/[0.04] dark:hover:bg-white/[0.04] border border-transparent hover:border-black/5 dark:hover:border-white/5 flex items-center space-x-3 text-black/80 dark:text-white/80 font-medium transition-colors group">
                        <span class="w-8 h-8 rounded-[10px] bg-[#5856D6]/10 text-[#5856D6] flex items-center justify-center font-semibold text-xs flex-shrink-0">GL</span>
                        <div class="truncate">
                            <div class="text-[13px] font-semibold text-black dark:text-white truncate">Akuntansi &amp; Jurnal (GL)</div>
                            <div class="text-[11px] text-black/45 dark:text-white/45 truncate">Laba rugi, neraca &amp; buku besar</div>
                        </div>
                    </a>
                    @endif
                    @if(!auth()->check() || auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['setting.view', 'setting.manage']))
                    <a href="{{ route('settings.error-logs.index') }}"
                       x-show="!searchQuery || 'system logs error log diagnostik stack trace laravel'.includes(searchQuery.toLowerCase())"
                       class="p-2.5 rounded-[12px] hover:bg-black/[0.04] dark:hover:bg-white/[0.04] border border-transparent hover:border-black/5 dark:hover:border-white/5 flex items-center space-x-3 text-black/80 dark:text-white/80 font-medium transition-colors group">
                        <span class="w-8 h-8 rounded-[10px] bg-[#FF3B30]/10 text-[#FF3B30] flex items-center justify-center font-semibold text-xs flex-shrink-0">LOG</span>
                        <div class="truncate">
                            <div class="text-[13px] font-semibold text-black dark:text-white truncate">Error Log &amp; Diagnostik</div>
                            <div class="text-[11px] text-black/45 dark:text-white/45 truncate">Pantau error &amp; riwayat sistem</div>
                        </div>
                    </a>
                    @endif
                </div>
            </div>

            <!-- Footer Keyboard Instructions -->
            <div class="bg-black/[0.02] dark:bg-white/[0.02] px-4 py-2.5 text-[11px] text-black/45 dark:text-white/45 flex items-center justify-between border-t border-black/5 dark:border-white/5">
                <span class="flex items-center gap-1">
                    Gunakan <kbd class="px-1.5 py-0.5 bg-black/[0.05] dark:bg-white/[0.1] rounded text-[11px] font-mono">↑</kbd> <kbd class="px-1.5 py-0.5 bg-black/[0.05] dark:bg-white/[0.1] rounded text-[11px] font-mono">↓</kbd> untuk navigasi
                </span>
                <span>Tekan <kbd class="px-1.5 py-0.5 bg-black/[0.05] dark:bg-white/[0.1] rounded text-[11px] font-mono">ESC</kbd> untuk keluar</span>
            </div>

        </div>
    </div>

    <!-- ============================================================== -->
    <!-- 4. APPLE iOS MOBILE BOTTOM TAB BAR (PWA Mobile)               -->
    <!-- ============================================================== -->
    @include('layouts.bottom-tab-bar')

    @stack('scripts')
</body>
</html>
