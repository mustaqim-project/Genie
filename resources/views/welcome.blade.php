<!DOCTYPE html>
<html lang="id" class="h-full bg-[#0B0B0D]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>GENIE ERP - Platform Kepabeanan &amp; Logistik Indonesia</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.475.0/dist/umd/lucide.min.js" integrity="sha384-prOTt12iGU6/k2uoXJ3az4BWS2qoxykgxJb6pjfmRK7MYOMnMe7bWWBMPZqxwVks" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
</head>
<body class="h-full text-slate-100 flex flex-col justify-between bg-[#0B0B0D] min-h-screen selection:bg-[#0284c7] selection:text-white">

    <!-- Topbar Portal -->
    <header class="border-b border-white/[0.08] bg-[#121214] sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-3">
            <div class="flex items-center space-x-3">
                <div class="w-9 h-9 rounded-[10px] bg-[#0284c7] flex items-center justify-center text-white font-bold">
                    <i data-lucide="ship" class="w-4 h-4"></i>
                </div>
                <div>
                    <div class="flex items-center space-x-2">
                        <span class="font-semibold text-base tracking-tight text-white">GENIE</span>
                        <span class="text-[11px] font-mono font-semibold text-sky-400">ERP</span>
                        <span class="hidden sm:inline text-[11px] text-emerald-400 font-medium">&middot; CEISA 4.0 DJBC</span>
                    </div>
                    <p class="text-[11px] text-slate-400 font-medium">PT Agung Trans Solusindo</p>
                </div>
            </div>

            <div class="flex items-center space-x-2.5">
                @auth
                    <a href="{{ route('dashboard') }}" class="min-h-[44px] sm:min-h-[36px] inline-flex items-center px-4 py-2 rounded-[10px] bg-[#0284c7] hover:bg-[#0071E3] text-white text-xs font-semibold transition-colors">
                        Masuk ke Dashboard &rarr;
                    </a>
                @else
                    <a href="{{ route('login') }}" class="min-h-[44px] sm:min-h-[36px] inline-flex items-center px-4 py-2 rounded-[10px] bg-[#0284c7] hover:bg-[#0071E3] text-white text-xs font-semibold transition-colors">
                        Login Karyawan
                    </a>
                    @if(app()->environment(['local', 'testing']) && \Illuminate\Support\Facades\Route::has('quick-login'))
                    <a href="{{ route('quick-login', 'R-ADM') }}" class="min-h-[44px] sm:min-h-[36px] hidden sm:inline-flex items-center px-4 py-2 rounded-[10px] bg-white/[0.08] hover:bg-white/[0.12] text-slate-200 border border-white/10 text-xs font-semibold transition-colors">
                        Demo Admin &rarr;
                    </a>
                    @endif
                @endauth
            </div>
        </div>
    </header>

    <!-- Main Hero -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 flex-1 flex flex-col justify-center">
        <div class="text-center max-w-3xl mx-auto mb-14">
            <div class="inline-flex items-center space-x-2 px-3 py-1 rounded-full bg-white/[0.04] border border-white/[0.08] text-sky-400 text-xs font-medium mb-5">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                <span>Terhubung ke CEISA 4.0 DJBC</span>
            </div>
            
            <h1 class="text-3xl sm:text-5xl font-semibold text-white tracking-tight leading-tight">
                ERP Kepabeanan &amp; Logistik <span class="text-sky-400">GENIE</span>
            </h1>
            
            <p class="mt-4 text-sm sm:text-base text-slate-300 leading-relaxed">
                Platform operasional terpadu PT Agung Trans Solusindo untuk pengelolaan dokumen BC 2.0 (PIB), BC 3.0 (PEB), rilis Delivery Order (DO), traffic pelabuhan, penagihan klien, dan akuntansi.
            </p>

            <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                <a href="{{ route('login') }}" class="min-h-[44px] inline-flex items-center px-6 py-3 rounded-[10px] bg-[#0284c7] hover:bg-[#0071E3] text-white font-semibold text-xs transition-colors">
                    Buka Sistem ERP &rarr;
                </a>
                @if(app()->environment(['local', 'testing']) && \Illuminate\Support\Facades\Route::has('quick-login'))
                <a href="{{ route('quick-login', 'R-ADM') }}" class="min-h-[44px] inline-flex items-center px-6 py-3 rounded-[10px] bg-white/[0.06] hover:bg-white/[0.1] text-slate-200 border border-white/10 font-semibold text-xs transition-colors">
                    Simulasi 12 Peran (RBAC)
                </a>
                @endif
            </div>
        </div>

        <!-- 8 Pilar Modul ERP (Unified Surface) -->
        <div class="rounded-2xl bg-[#1C1C1E] border border-white/[0.08] grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 divide-y md:divide-y-0 md:divide-x divide-white/[0.06] overflow-hidden">
            <!-- 1. Dashboard -->
            <div class="p-5">
                <div class="text-[11px] font-mono font-bold text-sky-400 mb-2">01</div>
                <h3 class="font-semibold text-white text-sm">Dashboard &amp; KPI</h3>
                <p class="text-xs text-slate-400 mt-1 leading-relaxed">Pemantauan arus impor/ekspor, bea masuk/keluar, serta status SPPB dan NPE.</p>
            </div>

            <!-- 2. Dokumen -->
            <div class="p-5">
                <div class="text-[11px] font-mono font-bold text-sky-400 mb-2">02</div>
                <h3 class="font-semibold text-white text-sm">Dokumen Kepabeanan</h3>
                <p class="text-xs text-slate-400 mt-1 leading-relaxed">Kelengkapan berkas, deteksi HS Code, pengajuan BC 2.0 &amp; BC 3.0, hingga billing MPN.</p>
            </div>

            <!-- 3. Delivery Order -->
            <div class="p-5">
                <div class="text-[11px] font-mono font-bold text-amber-400 mb-2">03</div>
                <h3 class="font-semibold text-white text-sm">Delivery Order (DO)</h3>
                <p class="text-xs text-slate-400 mt-1 leading-relaxed">Permintaan tagihan pelayaran, pemantauan free time peti kemas, dan rilis DO.</p>
            </div>

            <!-- 4. Traffic & Lapangan -->
            <div class="p-5">
                <div class="text-[11px] font-mono font-bold text-emerald-400 mb-2">04</div>
                <h3 class="font-semibold text-white text-sm">Traffic &amp; Pelabuhan</h3>
                <p class="text-xs text-slate-400 mt-1 leading-relaxed">Penjaluran pabean, koordinasi behandle fisik, Gate Out TPS, trucking, dan POD.</p>
            </div>

            <!-- 5. HRM -->
            <div class="p-5 border-t border-white/[0.06]">
                <div class="text-[11px] font-mono font-bold text-purple-400 mb-2">05</div>
                <h3 class="font-semibold text-white text-sm">HRM &amp; Penggajian</h3>
                <p class="text-xs text-slate-400 mt-1 leading-relaxed">Data karyawan, absensi lapangan dengan geofencing, kontrak, dan proses payroll.</p>
            </div>

            <!-- 6. CRM & Penawaran -->
            <div class="p-5 border-t border-white/[0.06]">
                <div class="text-[11px] font-mono font-bold text-teal-400 mb-2">06</div>
                <h3 class="font-semibold text-white text-sm">CRM &amp; Penawaran</h3>
                <p class="text-xs text-slate-400 mt-1 leading-relaxed">Basis data importir/eksportir, WhatsApp WABA, dan pembuatan quotation resmi.</p>
            </div>

            <!-- 7. Finance & Accounting -->
            <div class="p-5 border-t border-white/[0.06]">
                <div class="text-[11px] font-mono font-bold text-emerald-400 mb-2">07</div>
                <h3 class="font-semibold text-white text-sm">Finance &amp; Accounting</h3>
                <p class="text-xs text-slate-400 mt-1 leading-relaxed">Penagihan klien, talangan pabean, hutang vendor, jurnal umum, dan neraca.</p>
            </div>

            <!-- 8. AI & Integrasi -->
            <div class="p-5 border-t border-white/[0.06]">
                <div class="text-[11px] font-mono font-bold text-indigo-400 mb-2">08</div>
                <h3 class="font-semibold text-white text-sm">Asisten AI &amp; RBAC</h3>
                <p class="text-xs text-slate-400 mt-1 leading-relaxed">Pencarian regulasi BTKI/HS Code, kontrol akses granular, dan jejak audit sistem.</p>
            </div>
        </div>
    </main>

    <!-- Footer Portal -->
    <footer class="border-t border-white/[0.08] bg-[#121214] py-5 text-xs text-slate-400">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-3">
            <div>
                &copy; {{ date('Y') }} PT Agung Trans Solusindo &middot; GENIE ERP Kepabeanan
            </div>
            <div class="flex items-center space-x-4 text-[11px]">
                <span class="text-emerald-400 font-mono">CEISA 4.0 DJBC</span>
                <span class="text-slate-700">/</span>
                <a href="{{ route('login') }}" class="text-sky-400 hover:underline">Portal Login</a>
            </div>
        </div>
    </footer>

    <script>
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }
    </script>
</body>
</html>
