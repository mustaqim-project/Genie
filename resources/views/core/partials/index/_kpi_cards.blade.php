    <!-- 2. UNIFIED SEAMLESS METRIC STRIP (Gabungan Proyek + BC 2.0 + BC 3.0) -->
    @php
        $statTotal = (int) ($stats['total'] ?? 0);
        $statDraft = (int) ($stats['draft'] ?? 0);
        $statBilling = (int) ($stats['billing'] ?? 0);
        $statReleased = (int) ($stats['released'] ?? 0);
        $statLartas = (int) ($stats['lartas_products'] ?? 0);
    @endphp
    <section aria-label="Ringkasan dokumen kepabeanan"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Total BC 2.0 + BC 3.0</div>
                <div class="text-[24px] font-semibold tabular-nums text-black dark:text-white tracking-tight mt-1">
                    {{ $statTotal }}
                </div>
                <div class="text-[11px] text-black/50 dark:text-white/50 mt-1 truncate tabular-nums">
                    {{ $stats['bc20_total'] ?? 0 }} PIB Impor &bull; {{ $stats['bc30_total'] ?? 0 }} PEB Ekspor
                </div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Draft &amp; Persiapan</div>
                <div class="text-[24px] font-semibold tabular-nums tracking-tight mt-1 {{ $statDraft > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-black dark:text-white' }}">
                    {{ $statDraft }}
                </div>
                <div class="text-[11px] text-black/50 dark:text-white/50 mt-1 truncate">Belum submit CEISA / kumpul berkas</div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Proses &amp; Billing</div>
                <div class="text-[24px] font-semibold tabular-nums tracking-tight mt-1 {{ $statBilling > 0 ? 'text-indigo-600 dark:text-indigo-400' : 'text-black dark:text-white' }}">
                    {{ $statBilling }}
                </div>
                <div class="text-[11px] text-black/50 dark:text-white/50 mt-1 truncate">Validasi CEISA &amp; MPN G3 aktif</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">SPPB &amp; NPE Terbit</div>
                <div class="text-[24px] font-semibold tabular-nums tracking-tight mt-1 {{ $statReleased > 0 ? 'text-[#248A3D] dark:text-[#30D158]' : 'text-black dark:text-white' }}">
                    {{ $statReleased }}
                </div>
                <div class="text-[11px] text-black/50 dark:text-white/50 mt-1 truncate tabular-nums">
                    {{ $stats['sppb'] ?? 0 }} SPPB Impor &bull; {{ $stats['npe'] ?? 0 }} NPE Ekspor
                </div>
            </div>

            <a href="{{ route('core.document.index', ['lartas' => 'yes']) }}"
               class="col-span-2 md:col-span-1 p-4 sm:p-5 hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors block {{ $statLartas > 0 ? 'bg-amber-500/[0.04]' : '' }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12px] font-medium {{ $statLartas > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-black/55 dark:text-white/55' }}">Produk Kena Lartas</span>
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-black/30 dark:text-white/30 shrink-0"></i>
                </div>
                <div class="text-[24px] font-semibold tabular-nums tracking-tight mt-1 {{ $statLartas > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-black dark:text-white' }}">
                    {{ $statLartas }} <span class="text-[12px] font-medium text-black/50 dark:text-white/50">Produk</span>
                </div>
                <div class="text-[11px] mt-1 truncate tabular-nums {{ $statLartas > 0 ? 'text-amber-700/85 dark:text-amber-400/85' : 'text-black/50 dark:text-white/50' }}">
                    {{ $stats['lartas_shipments'] ?? 0 }} dok/proyek wajib izin K/L
                </div>
            </a>
        </div>
    </section>
