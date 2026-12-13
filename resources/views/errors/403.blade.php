<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <script>
        (function() {
            try {
                var theme = localStorage.getItem('genie-theme') || 'light';
                var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (theme === 'dark' || (theme === 'system' && prefersDark)) {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 Akses Dibatasi - GENIE ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.475.0/dist/umd/lucide.min.js" integrity="sha384-prOTt12iGU6/k2uoXJ3az4BWS2qoxykgxJb6pjfmRK7MYOMnMe7bWWBMPZqxwVks" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <style>
        :root {
            --font-fallback: -apple-system, BlinkMacSystemFont, "SF Pro Text", "SF Pro Display", "Inter", system-ui, sans-serif;
        }
        body {
            font-family: var(--font-fallback);
            -webkit-font-smoothing: antialiased;
        }
        .btn-apple-filled {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            min-height: 44px;
            padding: 0.5rem 1.25rem;
            border-radius: 10px;
            font-size: 0.8125rem;
            font-weight: 600;
            background-color: #0284c7;
            color: #ffffff;
            transition: background-color 0.15s ease;
        }
        .btn-apple-filled:hover {
            background-color: #0071E3;
        }
        .btn-apple-gray {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            min-height: 44px;
            padding: 0.5rem 1.25rem;
            border-radius: 10px;
            font-size: 0.8125rem;
            font-weight: 600;
            background-color: rgba(142, 142, 147, 0.14);
            color: inherit;
            transition: background-color 0.15s ease;
            cursor: pointer;
        }
        .btn-apple-gray:hover {
            background-color: rgba(142, 142, 147, 0.22);
        }
    </style>
</head>
<body class="h-full flex items-center justify-center p-4 bg-[#F2F2F7] dark:bg-[#121214] text-slate-900 dark:text-white transition-colors duration-200">
    <main class="max-w-xl w-full bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.08] dark:border-white/[0.1] overflow-hidden p-6 sm:p-8 text-center">
        <!-- Shield Icon -->
        <div class="mx-auto w-14 h-14 rounded-2xl bg-rose-500/10 flex items-center justify-center text-rose-600 dark:text-rose-400 mb-4">
            <i data-lucide="shield-alert" class="w-7 h-7"></i>
        </div>

        <div class="inline-flex items-center px-3 py-1 rounded-full bg-rose-500/10 text-rose-700 dark:text-rose-300 text-[11px] font-semibold mb-3">
            HTTP 403 &middot; Akses Terbatas
        </div>

        <h1 class="text-2xl sm:text-3xl font-bold tracking-tight mb-2">
            Akses Fitur Dibatasi
        </h1>

        <p class="text-xs text-slate-500 dark:text-slate-400 mb-6 leading-relaxed">
            {{ $exception->getMessage() ?: 'Anda tidak memiliki hak akses (permission) yang cukup untuk membuka halaman atau mengeksekusi aksi ini.' }}
        </p>

        @if(auth()->check())
            <!-- Current User Details -->
            <div class="rounded-xl bg-black/[0.025] dark:bg-white/[0.04] border border-black/[0.06] dark:border-white/[0.08] text-left mb-6 text-xs divide-y divide-black/[0.06] dark:divide-white/[0.08]">
                <div class="flex items-center justify-between gap-2 px-4 py-2.5">
                    <span class="text-slate-500 dark:text-slate-400 font-medium">Pengguna Aktif</span>
                    <span class="font-semibold text-slate-800 dark:text-white text-right break-all">{{ auth()->user()->name }} ({{ auth()->user()->email }})</span>
                </div>
                <div class="flex items-center justify-between gap-2 px-4 py-2.5">
                    <span class="text-slate-500 dark:text-slate-400 font-medium">Peran</span>
                    <span class="font-mono font-semibold text-slate-800 dark:text-white text-right">
                        {{ auth()->user()->roles->pluck('name')->implode(', ') ?: 'Tanpa Peran' }}
                    </span>
                </div>
                <div class="flex items-start justify-between gap-2 px-4 py-2.5">
                    <span class="text-slate-500 dark:text-slate-400 font-medium shrink-0">Izin Dimiliki</span>
                    <span class="font-mono text-[11px] text-slate-600 dark:text-slate-300 text-right leading-snug">
                        {{ auth()->user()->isSuperAdmin() ? 'Semua Hak Akses (SuperAdmin)' : (auth()->user()->allPermissions()->pluck('code')->take(5)->implode(', ') . (auth()->user()->allPermissions()->count() > 5 ? ' +' . (auth()->user()->allPermissions()->count() - 5) . ' lainnya' : '')) }}
                    </span>
                </div>
            </div>

            @if(app()->environment(['local', 'testing']) && \Illuminate\Support\Facades\Route::has('quick-login'))
            <!-- Quick Switcher Demo (Non-Produksi) -->
            <div class="mb-6 p-4 rounded-xl bg-sky-50 dark:bg-sky-950/30 border border-sky-200/80 dark:border-sky-800/40 text-left">
                <div class="text-[11px] font-semibold text-[#0284c7] dark:text-[#38BDF8] mb-2.5 flex items-center space-x-1.5">
                    <i data-lucide="arrow-left-right" class="w-3.5 h-3.5"></i>
                    <span>Simulasi: Uji Coba Masuk Sebagai Peran Berwenang</span>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-1.5 text-[11px]">
                    <a href="{{ route('quick-login', 'R-ADM') }}" class="p-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/[0.06] dark:border-white/[0.1] text-[#0284c7] dark:text-[#38BDF8] font-semibold text-center hover:bg-[#0284c7] hover:text-white transition-colors">
                        Admin
                    </a>
                    <a href="{{ route('quick-login', 'R-OWN') }}" class="p-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/[0.06] dark:border-white/[0.1] text-[#0284c7] dark:text-[#38BDF8] font-semibold text-center hover:bg-[#0284c7] hover:text-white transition-colors">
                        Pimpinan
                    </a>
                    <a href="{{ route('quick-login', 'R-DOC-SPV') }}" class="p-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/[0.06] dark:border-white/[0.1] text-[#0284c7] dark:text-[#38BDF8] font-semibold text-center hover:bg-[#0284c7] hover:text-white transition-colors">
                        Supervisor Dokumen
                    </a>
                    <a href="{{ route('quick-login', 'R-FIN') }}" class="p-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/[0.06] dark:border-white/[0.1] text-[#0284c7] dark:text-[#38BDF8] font-semibold text-center hover:bg-[#0284c7] hover:text-white transition-colors">
                        Finance
                    </a>
                    <a href="{{ route('quick-login', 'R-HR') }}" class="p-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/[0.06] dark:border-white/[0.1] text-[#0284c7] dark:text-[#38BDF8] font-semibold text-center hover:bg-[#0284c7] hover:text-white transition-colors">
                        HR
                    </a>
                    <a href="{{ route('quick-login', 'R-DO') }}" class="p-2 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/[0.06] dark:border-white/[0.1] text-[#0284c7] dark:text-[#38BDF8] font-semibold text-center hover:bg-[#0284c7] hover:text-white transition-colors">
                        Staff DO
                    </a>
                </div>
            </div>
            @endif
        @endif

        <!-- Action Buttons -->
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-center gap-2.5">
            <a href="{{ route('dashboard') }}" class="btn-apple-filled">
                <i data-lucide="home" class="w-4 h-4"></i>
                <span>Kembali ke Dashboard</span>
            </a>
            <button type="button" onclick="window.history.back()" class="btn-apple-gray">
                <span>Halaman Sebelumnya</span>
            </button>
        </div>
    </main>

    <script>
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }
    </script>
</body>
</html>
