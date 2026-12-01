    <!-- 2. 5 APPLE HIG BENTO KPI STATS CARDS (Gabungan Proyek + BC 2.0 + BC 3.0) -->
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3.5 sm:gap-4">
        <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/5 p-4 flex flex-col justify-between shadow-sm">
            <div class="flex items-center justify-between">
                <span class="text-[11px] uppercase tracking-wider font-semibold text-black/45 dark:text-white/45">Total BC 2.0 + BC 3.0</span>
                <div class="w-8 h-8 rounded-[10px] bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center">
                    <i data-lucide="layers" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="mt-2">
                <div class="text-[22px] sm:text-[24px] font-bold tabular-nums text-black dark:text-white tracking-tight">
                    {{ $stats['total'] ?? 0 }}
                </div>
                <div class="text-[11px] text-black/50 dark:text-white/50 mt-0.5 truncate">
                    {{ $stats['bc20_total'] ?? 0 }} PIB Impor &bull; {{ $stats['bc30_total'] ?? 0 }} PEB Ekspor
                </div>
            </div>
        </div>

        <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/5 p-4 flex flex-col justify-between shadow-sm">
            <div class="flex items-center justify-between">
                <span class="text-[11px] uppercase tracking-wider font-semibold text-black/45 dark:text-white/45">Draft &amp; Persiapan</span>
                <div class="w-8 h-8 rounded-[10px] bg-[#FF9500]/10 text-[#FF9500] flex items-center justify-center">
                    <i data-lucide="file-edit" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="mt-2">
                <div class="text-[22px] sm:text-[24px] font-bold tabular-nums text-[#FF9500] dark:text-[#FF9F0A] tracking-tight">
                    {{ $stats['draft'] ?? 0 }}
                </div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-0.5 truncate">Belum submit CEISA / kumpul berkas</div>
            </div>
        </div>

        <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/5 p-4 flex flex-col justify-between shadow-sm">
            <div class="flex items-center justify-between">
                <span class="text-[11px] uppercase tracking-wider font-semibold text-black/45 dark:text-white/45">Proses &amp; Billing</span>
                <div class="w-8 h-8 rounded-[10px] bg-[#5856D6]/10 text-[#5856D6] flex items-center justify-center">
                    <i data-lucide="receipt" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="mt-2">
                <div class="text-[22px] sm:text-[24px] font-bold tabular-nums text-[#5856D6] dark:text-[#5E5CE6] tracking-tight">
                    {{ $stats['billing'] ?? 0 }}
                </div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-0.5 truncate">Validasi CEISA &amp; MPN G3 aktif</div>
            </div>
        </div>

        <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/5 p-4 flex flex-col justify-between shadow-sm">
            <div class="flex items-center justify-between">
                <span class="text-[11px] uppercase tracking-wider font-semibold text-black/45 dark:text-white/45">SPPB &amp; NPE Terbit</span>
                <div class="w-8 h-8 rounded-[10px] bg-[#34C759]/10 text-[#34C759] flex items-center justify-center">
                    <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="mt-2">
                <div class="text-[22px] sm:text-[24px] font-bold tabular-nums text-[#248A3D] dark:text-[#30D158] tracking-tight">
                    {{ $stats['released'] ?? 0 }}
                </div>
                <div class="text-[11px] text-black/50 dark:text-white/50 mt-0.5 truncate">
                    {{ $stats['sppb'] ?? 0 }} SPPB Impor &bull; {{ $stats['npe'] ?? 0 }} NPE Ekspor
                </div>
            </div>
        </div>

        <a href="{{ route('core.document.index', ['lartas' => 'yes']) }}"
           class="rounded-[16px] bg-amber-50/70 dark:bg-amber-950/20 border border-amber-500/25 dark:border-amber-400/25 p-4 flex flex-col justify-between shadow-sm relative overflow-hidden hover:border-amber-500 transition-all col-span-2 md:col-span-1">
            <div class="absolute -right-3 -bottom-3 w-16 h-16 bg-amber-500/10 rounded-full blur-xl pointer-events-none"></div>
            <div class="flex items-center justify-between">
                <span class="text-[11px] uppercase tracking-wider font-semibold text-amber-600 dark:text-amber-400">Produk Kena Lartas</span>
                <div class="w-8 h-8 rounded-[10px] bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                    <i data-lucide="shield-alert" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="mt-2">
                <div class="text-[22px] sm:text-[24px] font-bold tabular-nums text-amber-600 dark:text-amber-400 tracking-tight">
                    {{ $stats['lartas_products'] ?? 0 }} <span class="text-[12px] font-medium text-black/50 dark:text-white/50">Produk</span>
                </div>
                <div class="text-[11px] text-amber-700/80 dark:text-amber-400/80 mt-0.5 truncate">
                    {{ $stats['lartas_shipments'] ?? 0 }} dok/proyek wajib izin K/L &rarr;
                </div>
            </div>
        </a>
    </div>
