    <!-- 1. TOOLBAR / MODULE HEADER (Gabungan Tim Document + BC 2.0 PIB + BC 3.0 PEB) -->
    <x-module-header
        title="Shipment Orders & Customs Clearance"
        subtitle="Workspace terpadu Import Declaration (BC 2.0 PIB), Export Declaration (BC 3.0 PEB), proyek pengapalan, penjaluran CEISA 4.0, Billing/SPPB/NPE, dan audit Lartas."
        badge="BC 2.0 (PIB) + BC 3.0 (PEB)"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Customs & Clearance'],
            ['label' => 'Shipment Orders'],
        ]"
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

            <x-action-menu label="Lainnya" size="md" :width="255">
                @can('document.create')
                <button type="button" @click="$dispatch('open-quick-client-modal'); open = false" class="action-menu-item font-semibold text-emerald-600 dark:text-emerald-400">
                    <i data-lucide="user-plus" class="w-4 h-4 shrink-0"></i>
                    <span>Input Customer Legal Baru (KYC)</span>
                </button>
                <div class="action-menu-divider"></div>
                <button type="button" onclick="openLazyIndexModal('create-bc20-core', 'modal-create-bc20-core')" @click="open = false" class="action-menu-item">
                    <i data-lucide="arrow-down-left" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                    <span>Buat Impor BC 2.0 (PIB)</span>
                </button>
                <button type="button" onclick="openLazyIndexModal('create-bc30-core', 'modal-create-bc30-core')" @click="open = false" class="action-menu-item">
                    <i data-lucide="arrow-up-right" class="w-4 h-4 text-indigo-500 shrink-0"></i>
                    <span>Buat Ekspor BC 3.0 (PEB)</span>
                </button>
                @endcan
                <button type="button" @click="aiModalOpen = true; open = false" class="action-menu-item">
                    <i data-lucide="sparkles" class="w-4 h-4 text-sky-500 shrink-0"></i>
                    <span>Deteksi HS Code &amp; Lartas AI</span>
                </button>
                <a href="{{ route('core.import.index') }}" @click="open = false" class="action-menu-item">
                    <i data-lucide="archive" class="w-4 h-4 text-amber-500 shrink-0"></i>
                    <span>Unggah Arsip Massal (ZIP)</span>
                </a>
                <a href="{{ route('reports.workflow-kpi.index') }}" @click="open = false" class="action-menu-item">
                    <i data-lucide="bar-chart-3" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                    <span>KPI Workflow Per Step</span>
                </a>
                @can('setting.manage')
                <div class="action-menu-divider"></div>
                <button type="button" onclick="openLazyIndexModal('sync-ceisa', 'modal-sync-ceisa')" @click="open = false" class="action-menu-item text-emerald-600 dark:text-emerald-400">
                    <i data-lucide="download-cloud" class="w-4 h-4 shrink-0"></i>
                    <span>Tarik Data CEISA 4.0</span>
                </button>
                <form action="{{ route('config.sync-all') }}" method="POST">
                    @csrf
                    <button type="submit" class="action-menu-item text-emerald-600 dark:text-emerald-400">
                        <i data-lucide="refresh-cw" class="w-4 h-4 shrink-0"></i>
                        <span>Sync Semua CEISA Global</span>
                    </button>
                </form>
                @endcan
            </x-action-menu>
        </x-slot>
    </x-module-header>
