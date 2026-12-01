    <!-- 1. TOOLBAR / PAGE HEADER (Gabungan Tim Document + BC 2.0 PIB + BC 3.0 PEB) -->
    <header class="rounded-[16px] backdrop-blur-md bg-white/75 dark:bg-[#1C1C1E]/75 border border-black/5 dark:border-white/10 px-4 sm:px-6 py-4 flex flex-col lg:flex-row items-start lg:items-center justify-between gap-4 shadow-sm">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400 font-medium mb-1" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="hover:text-[#0284c7] transition-colors flex items-center gap-1">
                    <i data-lucide="home" class="w-3.5 h-3.5"></i>
                    <span>Dashboard</span>
                </a>
                <i data-lucide="chevron-right" class="w-3 h-3 text-slate-300 dark:text-slate-600"></i>
                <span class="text-slate-800 dark:text-white font-semibold">Tim Document &bull; Gabungan BC 2.0 &amp; BC 3.0</span>
            </nav>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-[20px] sm:text-[22px] font-bold text-black dark:text-white tracking-tight">
                    Tim Document &amp; Dokumen Pabean
                </h1>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-[#0284c7]/10 text-[#0284c7]">
                    BC 2.0 (PIB) + BC 3.0 (PEB)
                </span>
            </div>
            <p class="text-[13px] text-black/50 dark:text-white/50 mt-1 leading-snug">
                Workspace terpadu gabungan Pengajuan Impor (BC 2.0 PIB), Pengajuan Ekspor (BC 3.0 PEB), proyek pengapalan, penjaluran CEISA 4.0, Billing/SPPB/NPE, dan audit Lartas.
            </p>
        </div>

        <!-- Action Buttons Toolbar -->
        <div class="flex items-center gap-2 w-full lg:w-auto shrink-0 flex-wrap justify-end">
            @can('document.create')
            <button type="button"
                    onclick="openLazyIndexModal('pull-system-source', 'modal-pull-system-source')"
                    class="min-h-[44px] px-3.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-50 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 text-xs font-semibold inline-flex items-center gap-2 whitespace-nowrap transition cursor-pointer">
                <i data-lucide="database" class="w-4 h-4 shrink-0 text-[#0284c7]"></i>
                <span>Tarik Data Sistem</span>
            </button>

            <button type="button"
                    onclick="openLazyIndexModal('create-project', 'modal-create-project')"
                    class="min-h-[44px] px-4 rounded-xl bg-[#0284c7] hover:bg-[#0369a1] text-white text-xs font-semibold inline-flex items-center gap-2 whitespace-nowrap shadow-xs transition cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                <span>Buka Proyek Baru</span>
            </button>
            @endcan

            <div x-data="{ openMore: false }" class="relative">
                <button type="button"
                        @click="openMore = !openMore"
                        aria-label="Menu aksi lainnya"
                        class="min-h-[44px] min-w-[44px] px-3 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-50 dark:hover:bg-white/10 text-slate-600 dark:text-slate-300 text-xs font-semibold inline-flex items-center justify-center gap-1.5 transition cursor-pointer">
                    <i data-lucide="more-horizontal" class="w-4 h-4 shrink-0"></i>
                    <span class="hidden sm:inline">Lainnya</span>
                </button>

                <div x-show="openMore" x-cloak @click.away="openMore = false"
                     class="absolute right-0 mt-2 w-60 rounded-2xl bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 shadow-xl py-1.5 z-[60] text-xs">
                    @can('document.create')
                    <button type="button" onclick="openLazyIndexModal('create-bc20-core', 'modal-create-bc20-core')" @click="openMore = false"
                            class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2.5 text-slate-700 dark:text-slate-200">
                        <i data-lucide="arrow-down-left" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                        <span>Buat Impor BC 2.0 (PIB)</span>
                    </button>
                    <button type="button" onclick="openLazyIndexModal('create-bc30-core', 'modal-create-bc30-core')" @click="openMore = false"
                            class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2.5 text-slate-700 dark:text-slate-200">
                        <i data-lucide="arrow-up-right" class="w-4 h-4 text-indigo-500 shrink-0"></i>
                        <span>Buat Ekspor BC 3.0 (PEB)</span>
                    </button>
                    @endcan
                    <button type="button" @click="aiModalOpen = true; openMore = false"
                            class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2.5 text-slate-700 dark:text-slate-200">
                        <i data-lucide="sparkles" class="w-4 h-4 text-sky-500 shrink-0"></i>
                        <span>Deteksi HS Code &amp; Lartas AI</span>
                    </button>
                    <a href="{{ route('core.import.index') }}" @click="openMore = false"
                       class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2.5 text-slate-700 dark:text-slate-200">
                        <i data-lucide="archive" class="w-4 h-4 text-amber-500 shrink-0"></i>
                        <span>Unggah Arsip Massal (ZIP)</span>
                    </a>
                    @can('setting.manage')
                    <div class="my-1 border-t border-black/5 dark:border-white/10"></div>
                    <button type="button" onclick="openLazyIndexModal('sync-ceisa', 'modal-sync-ceisa')" @click="openMore = false"
                            class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2.5 text-emerald-600 dark:text-emerald-400">
                        <i data-lucide="download-cloud" class="w-4 h-4 shrink-0"></i>
                        <span>Tarik Data CEISA 4.0</span>
                    </button>
                    <form action="{{ route('config.sync-all') }}" method="POST">
                        @csrf
                        <button type="submit" class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2.5 text-emerald-600 dark:text-emerald-400">
                            <i data-lucide="refresh-cw" class="w-4 h-4 shrink-0"></i>
                            <span>Sync Semua CEISA Global</span>
                        </button>
                    </form>
                    @endcan
                </div>
            </div>
        </div>
    </header>
