    <!-- 1. TOOLBAR / MODULE HEADER (Gabungan Tim Document + BC 2.0 PIB + BC 3.0 PEB) -->
    <x-module-header
        title="Tim Document &amp; Dokumen Pabean"
        subtitle="Workspace terpadu gabungan Pengajuan Impor (BC 2.0 PIB), Pengajuan Ekspor (BC 3.0 PEB), proyek pengapalan, penjaluran CEISA 4.0, Billing/SPPB/NPE, dan audit Lartas."
        badge="BC 2.0 (PIB) + BC 3.0 (PEB)"
        badge-tone="sky"
        :breadcrumbs="[['label' => 'Tim Document · Gabungan BC 2.0 & BC 3.0']]"
    >
        <x-slot name="actions">
            @can('document.create')
            <button type="button"
                    onclick="openLazyIndexModal('pull-system-source', 'modal-pull-system-source')"
                    class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="database" class="w-3.5 h-3.5 shrink-0 text-[#0284c7]"></i>
                <span>Tarik Data Sistem</span>
            </button>

            <button type="button"
                    onclick="openLazyIndexModal('create-project', 'modal-create-project')"
                    class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Buka Proyek Baru</span>
            </button>
            @endcan

            <div x-data="{ openMore: false }" class="relative">
                <button type="button"
                        @click="openMore = !openMore"
                        aria-label="Menu aksi lainnya"
                        class="btn-apple-gray !h-9 !px-3 !text-xs">
                    <i data-lucide="more-horizontal" class="w-4 h-4 shrink-0"></i>
                    <span class="hidden sm:inline">Lainnya</span>
                </button>

                <div x-show="openMore" x-cloak @click.away="openMore = false"
                     class="absolute right-0 mt-2 w-60 rounded-2xl bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 shadow-xl py-1.5 z-[60] text-xs">
                    @can('document.create')
                    <button type="button" onclick="openLazyIndexModal('create-bc20-core', 'modal-create-bc20-core')" @click="openMore = false"
                            class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2.5 text-slate-700 dark:text-slate-200 cursor-pointer">
                        <i data-lucide="arrow-down-left" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                        <span>Buat Impor BC 2.0 (PIB)</span>
                    </button>
                    <button type="button" onclick="openLazyIndexModal('create-bc30-core', 'modal-create-bc30-core')" @click="openMore = false"
                            class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2.5 text-slate-700 dark:text-slate-200 cursor-pointer">
                        <i data-lucide="arrow-up-right" class="w-4 h-4 text-indigo-500 shrink-0"></i>
                        <span>Buat Ekspor BC 3.0 (PEB)</span>
                    </button>
                    @endcan
                    <button type="button" @click="aiModalOpen = true; openMore = false"
                            class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2.5 text-slate-700 dark:text-slate-200 cursor-pointer">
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
                            class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2.5 text-emerald-600 dark:text-emerald-400 cursor-pointer">
                        <i data-lucide="download-cloud" class="w-4 h-4 shrink-0"></i>
                        <span>Tarik Data CEISA 4.0</span>
                    </button>
                    <form action="{{ route('config.sync-all') }}" method="POST">
                        @csrf
                        <button type="submit" class="w-full px-3.5 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5 flex items-center gap-2.5 text-emerald-600 dark:text-emerald-400 cursor-pointer">
                            <i data-lucide="refresh-cw" class="w-4 h-4 shrink-0"></i>
                            <span>Sync Semua CEISA Global</span>
                        </button>
                    </form>
                    @endcan
                </div>
            </div>
        </x-slot>
    </x-module-header>
