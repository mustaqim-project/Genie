@php
    $stages = $shipment->stages_pipeline;
    $currentIdx = $shipment->stage_index;
    $picsMap = $shipment->stage_pics_map;
    $canRollback = auth()->user()->isSuperAdmin() || auth()->user()->hasPermission('workflow.rollback_stage');
    $isBillingLocked = $shipment->isBillingLocked();
    $taxes = $shipment->estimated_taxes ?? [];
    $stepperIsExport = ($shipment->type === 'EXPORT' || $shipment->ceisaDocument?->jenis_dokumen === '30');
    $stepperBcLabel = $stepperIsExport ? 'BC 3.0 (PEB)' : 'BC 2.0 (PIB)';
    $stepperBcEditUrl = $shipment->ceisaDocument
        ? ($stepperIsExport ? route('bc30.edit', $shipment->ceisaDocument->id) : route('bc20.edit', $shipment->ceisaDocument->id))
        : ($stepperIsExport ? route('bc30.create', ['shipment_id' => $shipment->id]) : route('bc20.create', ['shipment_id' => $shipment->id]));
    $stepperBcShowUrl = $shipment->ceisaDocument
        ? ($stepperIsExport ? route('bc30.show', $shipment->ceisaDocument->id) : route('bc20.show', $shipment->ceisaDocument->id))
        : $stepperBcEditUrl;
    $stepperAttachedDocs = $shipment->documents->filter(fn($d) => !empty($d->file_path) || in_array($d->status, ['UPLOADED', 'VERIFIED'], true))->count();
@endphp

<!-- Global Helper Functions for Stepper & Workspace Interaction -->
<script>
window.navigateToWorkflowStage = function(posIndex) {
    if (posIndex === 1) {
        window.location.href = @json($stepperBcEditUrl);
        return;
    }
    if (posIndex === 2 || posIndex === 3) {
        window.location.href = @json($stepperBcShowUrl);
        return;
    }

    const tab = posIndex === 0 ? 'docs' : 'ops';

    // Dispatch global custom event for reactive Alpine listeners
    window.dispatchEvent(new CustomEvent('switch-workspace-tab', { detail: tab }));

    // Direct Alpine instance update on workspace-tabs
    const tabsEl = document.getElementById('workspace-tabs');
    if (tabsEl) {
        if (window.Alpine) {
            try {
                Alpine.$data(tabsEl).activeTab = tab;
            } catch (e) {}
        }
        if (tabsEl._x_dataStack && tabsEl._x_dataStack[0]) {
            tabsEl._x_dataStack[0].activeTab = tab;
        }
        tabsEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } else {
        const altTarget = document.getElementById('pos-assignment');
        if (altTarget) altTarget.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
};

window.openViewPreviousProcessModal = function() {
    document.getElementById('modal-view-previous-process')?.classList.remove('hidden');
};

window.selectTabAndCloseModal = function(tabName) {
    window.dispatchEvent(new CustomEvent('switch-workspace-tab', { detail: tabName }));

    const tabsEl = document.getElementById('workspace-tabs');
    if (tabsEl) {
        if (window.Alpine) {
            try {
                Alpine.$data(tabsEl).activeTab = tabName;
            } catch (e) {}
        }
        if (tabsEl._x_dataStack && tabsEl._x_dataStack[0]) {
            tabsEl._x_dataStack[0].activeTab = tabName;
        }
        tabsEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    document.getElementById('modal-view-previous-process')?.classList.add('hidden');
};

window.openRollbackModalForStage = function(stageCode) {
    const modal = document.getElementById('modal-rollback-stage');
    const select = document.getElementById('rollback_target_stage');
    if (modal && select) {
        select.value = stageCode;
        modal.classList.remove('hidden');
    }
};

if (!window.__workflowPosStepperEscapeBound) {
    window.__workflowPosStepperEscapeBound = true;
    document.addEventListener('keydown', function(event) {
        if (event.key !== 'Escape') return;
        ['modal-view-previous-process', 'modal-rollback-stage', 'modal-send-document-draft'].forEach(function(id) {
            const modalEl = document.getElementById(id);
            if (modalEl && !modalEl.classList.contains('hidden')) {
                modalEl.classList.add('hidden');
            }
        });
    });
}
</script>

<div class="space-y-4 mb-6">
    <!-- Top Action & Navigation Row -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400 font-medium mb-1.5" aria-label="Breadcrumb">
                <a href="{{ route('core.document.index') }}" class="hover:text-[#0284c7] transition-colors flex items-center gap-1">
                    <i data-lucide="folder" class="w-3.5 h-3.5"></i>
                    <span>Semua Proyek</span>
                </a>
                <i data-lucide="chevron-right" class="w-3 h-3 text-slate-300 dark:text-slate-600"></i>
                @if($shipment->type === 'EXPORT')
                    <a href="{{ route('bc30.index') }}" class="hover:text-[#0284c7] text-indigo-600 dark:text-indigo-400 font-bold transition-colors flex items-center gap-1">
                        <i data-lucide="arrow-up-right" class="w-3.5 h-3.5"></i>
                        <span>BC 3.0 (PEB)</span>
                    </a>
                @else
                    <a href="{{ route('bc20.index') }}" class="hover:text-[#0284c7] text-[#0284c7] font-bold transition-colors flex items-center gap-1">
                        <i data-lucide="arrow-down-left" class="w-3.5 h-3.5"></i>
                        <span>BC 2.0 (PIB)</span>
                    </a>
                @endif
                <i data-lucide="chevron-right" class="w-3 h-3 text-slate-300 dark:text-slate-600"></i>
                <span class="text-slate-800 dark:text-white font-mono font-semibold">{{ $shipment->shipment_number ?? $shipment->project_no }}</span>
            </div>
            
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl sm:text-3xl font-semibold font-mono text-slate-900 dark:text-white tracking-tight mb-0">
                    {{ $shipment->shipment_number ?? $shipment->project_no }}
                </h1>

                <!-- Type Badge: BC 2.0 or BC 3.0 -->
                @if($shipment->type === 'EXPORT')
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/60">
                        BC 3.0 (PEB)
                    </span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono bg-sky-50 dark:bg-sky-950/60 text-[#0284c7] dark:text-[#38BDF8] border border-sky-200/80 dark:border-sky-800/60">
                        BC 2.0 (PIB)
                    </span>
                @endif

                <!-- SLA Status Badge -->
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold tracking-normal
                    @if($shipment->sla_status === 'late') bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-500/25
                    @elseif($shipment->sla_status === 'warn') bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/25
                    @else bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/25 @endif">
                    {{ $shipment->sla_label }}
                </span>

                @if($shipment->customs_channel)
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold uppercase
                        @if($shipment->customs_channel === 'HIJAU') bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/25
                        @elseif($shipment->customs_channel === 'KUNING') bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/25
                        @else bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-500/25 @endif">
                        Jalur {{ $shipment->customs_channel }}
                    </span>
                @endif

                @if($isBillingLocked)
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-500/10 text-amber-700 dark:text-amber-300 border border-amber-500/25"
                          title="Billing MPN G3 telah terbit di DJBC. Dokumen pabean terkunci (Read-Only).">
                        <i data-lucide="lock" class="w-3 h-3"></i>
                        <span>Terkunci</span>
                    </span>
                @endif
            </div>

            <!-- Subtitle Client, BL & ETA info -->
            <p class="text-xs text-slate-600 dark:text-slate-400 mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 tabular-nums">
                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $shipment->client?->name ?? 'Klien Forwarder' }}</span>
                <span class="text-slate-300 dark:text-slate-700">&bull;</span>
                <span class="font-mono">BL {{ $shipment->bl_number ?? $shipment->nomor_bl_awb ?? '-' }}</span>
                <span class="text-slate-300 dark:text-slate-700">&bull;</span>
                <span>ETA {{ $shipment->eta_date ? $shipment->eta_date->format('d M') : ($shipment->actual_arrival_date ? $shipment->actual_arrival_date->format('d M') : 'TBA') }}</span>
                @if($shipment->nomor_aju)
                    <span class="text-slate-300 dark:text-slate-700">&bull;</span>
                    <span class="font-mono">Aju: {{ $shipment->nomor_aju }}</span>
                @endif
            </p>
        </div>

        <!-- Primary Actions + Contextual Action Menu (Section 5 Compliance) -->
        <div class="flex items-center gap-2 flex-wrap sm:justify-end">
            <a href="{{ route('core.document.review', $shipment->id) }}"
               class="btn-apple-filled !h-9 !px-3.5 !text-xs"
               title="Preview &amp; Review Draft PIB/PEB bersama Klien">
                <i data-lucide="columns-2" class="w-3.5 h-3.5"></i>
                <span>Review {{ ($shipment->type === 'EXPORT' ? 'PEB' : 'PIB') }}</span>
            </a>

            <button type="button"
                    onclick="openViewPreviousProcessModal()"
                    class="btn-apple-gray !h-9 !px-3 !text-xs"
                    title="Lihat rincian riwayat dan seluruh proses sebelumnya dari Pos 1 hingga Pos berjalan"
                    aria-label="Lihat Proses Sebelumnya">
                <i data-lucide="eye" class="w-3.5 h-3.5 text-[#0284c7] dark:text-[#0A84FF]"></i>
                <span class="hidden sm:inline">Lihat Proses Sebelumnya</span>
            </button>

            <x-contextual-email-trigger
                account-code="document"
                linked-module="document"
                linkable-type="App\Models\Shipment"
                :linkable-id="$shipment->id"
                :to="$shipment->client?->email ?? ''"
                :subject="'Korespondensi Dokumen ' . ($shipment->shipment_number ?? $shipment->project_no)"
                label="Email Dokumen"
                :compact="true"
            />

            @php
                $activeProjectInvoice = \App\Models\ClientInvoice::findActivePrimaryForShipment($shipment->id);
            @endphp
            <x-action-menu label="Lainnya" size="md" :width="256" title="Menu Aksi Proyek Pengapalan">
                @if($activeProjectInvoice)
                    @canany(['finance.view', 'finance.invoice', 'finance.invoice.create', 'finance.invoice.edit', 'finance.manage'])
                        <a href="{{ route('finance.invoices.show', $activeProjectInvoice->id) }}"
                           role="menuitem"
                           class="action-menu-item">
                            <i data-lucide="file-text" class="w-4 h-4 text-[#0284c7] dark:text-[#38bdf8] shrink-0"></i>
                            <span>Buka Invoice ({{ $activeProjectInvoice->invoice_no }})</span>
                        </a>
                    @endcanany
                @else
                    @can('create', \App\Models\ClientInvoice::class)
                        <a href="{{ route('finance.invoices.create', ['create_from_project' => $shipment->id]) }}"
                           role="menuitem"
                           class="action-menu-item">
                            <i data-lucide="file-plus-2" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                            <span>Buat Invoice</span>
                        </a>
                    @endcan
                @endif

                @canany(['document.create', 'document.edit'])
                <button type="button"
                        role="menuitem"
                        onclick="document.getElementById('modal-send-document-draft')?.classList.remove('hidden')"
                        class="action-menu-item">
                    <i data-lucide="send" class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0"></i>
                    <span>Kirim Draft Pabean</span>
                </button>
                @endcanany

                <a href="{{ route('emails.preview.document', $shipment->id) }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   role="menuitem"
                   class="action-menu-item">
                    <i data-lucide="mail-open" class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0"></i>
                    <span>Pratinjau Email Pabean</span>
                </a>

                @if($shipment->isPortalActive() || auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.create', 'document.edit']))
                <button type="button"
                        role="menuitem"
                        onclick="openPortalModalShow()"
                        class="action-menu-item">
                    <i data-lucide="share-2" class="w-4 h-4 text-[#0284c7] dark:text-[#0A84FF] shrink-0"></i>
                    <span>Portal Klien {{ $shipment->isPortalActive() ? '(Aktif)' : '' }}</span>
                </button>
                @endif

                <a href="{{ route('core.tracking.index') }}"
                   role="menuitem"
                   class="action-menu-item">
                    <i data-lucide="milestone" class="w-4 h-4 text-slate-500 dark:text-slate-400 shrink-0"></i>
                    <span>Matriks Tracing 11 Pos</span>
                </a>

                <div class="action-menu-divider"></div>

                @if($shipment->type === 'EXPORT')
                    <a href="{{ route('pdf.peb', $shipment->id) }}"
                       target="_blank"
                       rel="noopener noreferrer"
                       role="menuitem"
                       class="action-menu-item">
                        <i data-lucide="printer" class="w-4 h-4 text-slate-500 dark:text-slate-400 shrink-0"></i>
                        <span>Cetak PEB BC 3.0 (PDF)</span>
                    </a>
                @else
                    <a href="{{ route('pdf.pib', $shipment->id) }}"
                       target="_blank"
                       rel="noopener noreferrer"
                       role="menuitem"
                       class="action-menu-item">
                        <i data-lucide="printer" class="w-4 h-4 text-slate-500 dark:text-slate-400 shrink-0"></i>
                        <span>Cetak PIB BC 2.0 (PDF)</span>
                    </a>
                @endif

                @if($shipment->ceisaDocument?->kode_billing || $shipment->billing_code)
                    <a href="{{ route('pdf.billing', $shipment->id) }}"
                       target="_blank"
                       rel="noopener noreferrer"
                       role="menuitem"
                       class="action-menu-item">
                        <i data-lucide="receipt" class="w-4 h-4 text-purple-600 dark:text-purple-400 shrink-0"></i>
                        <span>Cetak Billing MPN G3 (PDF)</span>
                    </a>
                @endif

                <a href="{{ route('pdf.do-request', $shipment->id) }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   role="menuitem"
                   class="action-menu-item">
                    <i data-lucide="ship" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0"></i>
                    <span>Surat Permohonan DO (PDF)</span>
                </a>

                @canany(['document.create', 'document.edit'])
                <div class="action-menu-divider"></div>

                <button type="button"
                        role="menuitem"
                        onclick="document.getElementById('modal-edit-project')?.classList.remove('hidden')"
                        class="action-menu-item">
                    <i data-lucide="pencil" class="w-4 h-4 text-slate-500 dark:text-slate-400 shrink-0"></i>
                    <span>Ubah Rincian Proyek</span>
                </button>

                <form action="{{ route('core.document.sync-from-docs', $shipment->id) }}" method="POST">
                    @csrf
                    <button type="submit" role="menuitem" class="action-menu-item">
                        <i data-lucide="refresh-cw" class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0"></i>
                        <span>Sinkronisasi dari Berkas</span>
                    </button>
                </form>
                @endcanany

                @if($canRollback && $currentIdx > 0 && !$isBillingLocked)
                    <button type="button"
                            role="menuitem"
                            onclick="document.getElementById('modal-rollback-stage')?.classList.remove('hidden')"
                            class="action-menu-item">
                        <i data-lucide="rotate-ccw" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0"></i>
                        <span>Buka / Rollback Pos</span>
                    </button>
                @endif

                @if($shipment->isDraftDeletable() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.create', 'document.edit', 'document.delete'])))
                    <div class="action-menu-divider"></div>
                    <form action="{{ route('core.document.destroy', $shipment->id) }}" method="POST"
                          onsubmit="return confirmSweetAlert(event, 'Hapus draft proyek {{ $shipment->project_no }} beserta seluruh aset file dokumen yang terunggah? Tindakan ini tidak dapat dibatalkan.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" role="menuitem" class="action-menu-item-danger">
                            <i data-lucide="trash-2" class="w-4 h-4 shrink-0"></i>
                            <span>Hapus Draft Proyek</span>
                        </button>
                    </form>
                @endif
            </x-action-menu>
        </div>
    </div>

    <!-- 11 Pos Workflow Stepper Bar (Interaktif: Klik pos mana saja untuk melihat data pos terkait) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 sm:p-5 overflow-hidden">
        <div class="flex items-start justify-between gap-1 sm:gap-2 overflow-x-auto py-2 no-scrollbar text-center">
            @php
                $stageMapping = [
                    0 => 'DOC_COLLECTING',
                    1 => 'HS_DETECTED',
                    2 => 'DRAFT_REVIEW',
                    3 => 'BILLING_ISSUED',
                    4 => 'DO_PROCESSING',
                    5 => 'ARRIVED',
                    6 => 'TRAFFIC_HOLD',
                    7 => 'SPPB_RELEASED',
                    8 => 'GATE_OUT',
                    9 => 'DELIVERY',
                    10 => 'DELIVERED_POD',
                ];
            @endphp

            @foreach($stages as $i => $stage)
                @php
                    $posNumber = $i + 1;
                    $stKey = $stage['key'];
                    $stageStatus = $shipment->getStageStatus($i);
                    $picObj = $picsMap[$stKey] ?? null;
                    $picName = $picObj?->user?->name;
                    $targetStageCode = $stageMapping[$i] ?? 'DOC_COLLECTING';
                @endphp
                <div class="flex-1 min-w-[85px] sm:min-w-[96px] group transition-colors">
                    <!-- Circle Indicator (Clickable to jump to stage view) -->
                    @if($stageStatus === 'done')
                        <button type="button" 
                                onclick="navigateToWorkflowStage({{ $i }})"
                                class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-emerald-500 text-white flex items-center justify-center font-bold text-xs mx-auto mb-2 transition-colors cursor-pointer hover:ring-2 hover:ring-[#0284c7]"
                                title="{{ $stage['title'] }}: Selesai {{ $picName ? '(' . $picName . ')' : '' }} - Klik untuk melihat rincian proses pos ini">
                            <i data-lucide="check" class="w-4 h-4 stroke-[3]"></i>
                        </button>
                        <div class="text-[11px] sm:text-[12px] font-medium text-slate-700 dark:text-slate-300 leading-snug truncate cursor-pointer"
                             onclick="navigateToWorkflowStage({{ $i }})"
                             title="{{ $stage['title'] }} - Klik untuk melihat">
                            {{ $stage['title'] }}
                        </div>
                        @if($picName)
                            <div class="text-[11px] text-emerald-600 dark:text-emerald-400 font-mono truncate mt-0.5">
                                {{ Str::limit(explode(' ', $picName)[0], 8) }}
                            </div>
                        @endif
                    @elseif($stageStatus === 'cur')
                        <button type="button"
                                onclick="navigateToWorkflowStage({{ $i }})"
                                class="w-7 h-7 sm:w-8 sm:h-8 rounded-full border-2 border-[#0284c7] bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38BDF8] flex items-center justify-center font-semibold text-xs mx-auto mb-2 transition-colors cursor-pointer"
                                title="Pos Berjalan: {{ $stage['title'] }} {{ $picName ? '- PIC: ' . $picName : '- Belum ada PIC' }} - Klik untuk melihat">
                            <span>{{ $posNumber }}</span>
                        </button>
                        <div class="text-[11px] sm:text-[12px] font-bold text-slate-900 dark:text-white leading-snug truncate cursor-pointer"
                             onclick="navigateToWorkflowStage({{ $i }})"
                             title="{{ $stage['title'] }}">
                            {{ $stage['title'] }}
                        </div>
                        <div class="inline-flex items-center gap-1 mt-0.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-[#0284c7]"></span>
                            <span class="text-[11px] font-bold text-[#0284c7] dark:text-[#38BDF8] font-mono truncate">
                                {{ $picName ? Str::limit(explode(' ', $picName)[0], 8) : 'Perlu PIC' }}
                            </span>
                        </div>
                    @elseif($stageStatus === 'skip')
                        <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full border-2 border-dashed border-slate-300 dark:border-white/20 text-slate-400 dark:text-slate-500 flex items-center justify-center font-medium text-xs mx-auto mb-2 opacity-60"
                             title="{{ $stage['title'] }}: Dilewati otomatis (Jalur Hijau)">
                            <span>-</span>
                        </div>
                        <div class="text-[11px] sm:text-[12px] font-normal text-slate-400 dark:text-slate-500 leading-snug truncate opacity-60"
                             title="{{ $stage['title'] }}">
                            {{ $stage['title'] }}
                        </div>
                        <div class="text-[11px] text-slate-400 font-mono mt-0.5 italic opacity-60">
                            Dilewati
                        </div>
                    @else
                        <button type="button"
                                onclick="navigateToWorkflowStage({{ $i }})"
                                class="w-7 h-7 sm:w-8 sm:h-8 rounded-full border-2 border-slate-200 dark:border-white/10 text-slate-400 dark:text-slate-500 flex items-center justify-center font-medium text-xs mx-auto mb-2 transition-colors group-hover:border-slate-300 dark:group-hover:border-white/20 cursor-pointer"
                                title="{{ $stage['title'] }}: Menunggu giliran {{ $picName ? '(PIC: ' . $picName . ')' : '' }} - Klik untuk menuju tab">
                            <span>{{ $posNumber }}</span>
                        </button>
                        <div class="text-[11px] sm:text-[12px] font-normal text-slate-400 dark:text-slate-500 leading-snug truncate cursor-pointer"
                             onclick="navigateToWorkflowStage({{ $i }})"
                             title="{{ $stage['title'] }}">
                            {{ $stage['title'] }}
                        </div>
                        @if($picName)
                            <div class="text-[11px] text-slate-400 dark:text-slate-600 font-mono truncate mt-0.5">
                                {{ Str::limit(explode(' ', $picName)[0], 8) }}
                            </div>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>

<!-- ======================================================== -->
<!-- MODAL: LIHAT RINCIAN & RIWAYAT PROSES SEBELUMNYA        -->
<!-- Selalu dapat diakses walau sudah Billing / Terkunci     -->
<!-- ======================================================== -->
<div id="modal-view-previous-process" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6 hidden" role="dialog" aria-modal="true" aria-label="Rincian dan Riwayat Proses Sebelumnya">
    <div onclick="document.getElementById('modal-view-previous-process')?.classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 shadow-2xl p-6 pb-24 sm:pb-6 text-xs text-slate-800 dark:text-slate-200 flex flex-col">
        <div class="flex items-center justify-between pb-3 border-b border-black/10 dark:border-white/10 mb-4 shrink-0">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center shrink-0">
                    <i data-lucide="eye" class="w-4 h-4"></i>
                </div>
                <div>
                    <h3 class="font-bold text-sm text-slate-900 dark:text-white">Rincian &amp; Riwayat Proses Sebelumnya</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Inspeksi data Pos 1 sampai tahap saat ini secara transparan &amp; read-only</p>
                </div>
            </div>
            <button type="button" onclick="document.getElementById('modal-view-previous-process')?.classList.add('hidden')" aria-label="Tutup rincian riwayat proses" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-1.5 rounded-lg min-h-[44px] min-w-[44px] sm:min-h-[32px] sm:min-w-[32px] inline-flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        @if($isBillingLocked)
            <div class="mb-4 p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-800/40 text-amber-800 dark:text-amber-300 text-xs flex items-start gap-2.5 shrink-0">
                <i data-lucide="lock" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                <div>
                    <strong>Dokumen Terkunci (Billing Terbit):</strong>
                    <span>Kode Billing Kepabeanan MPN G3 (<strong class="font-mono">{{ $shipment->billing_code ?? $shipment->ceisaDocument?->kode_billing }}</strong>) telah diterbitkan oleh CEISA DJBC. Pengeditan dinonaktifkan untuk menjaga integritas data fiskal, namun seluruh proses di bawah ini dapat Anda lihat dan tinjau kapan saja.</span>
                </div>
            </div>
        @endif

        <div class="rounded-xl border border-black/[0.06] dark:border-white/[0.08] bg-black/[0.015] dark:bg-white/[0.02] divide-y divide-black/[0.06] dark:divide-white/[0.08] overflow-y-auto">
            <!-- Pos 1: Pengumpulan & Kelengkapan Berkas -->
            <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full bg-emerald-500 text-white font-bold text-[11px] flex items-center justify-center shrink-0">1</span>
                        <strong class="text-slate-900 dark:text-white text-xs">Pos 1: Pengumpulan &amp; Arsip Berkas</strong>
                    </div>
                    <p class="text-slate-500 dark:text-slate-400 text-[11px]">
                        BL {{ $shipment->bl_number ?? '-' }} <span class="text-black/20 dark:text-white/20 mx-1">/</span> Inv: {{ $shipment->invoice_number ?? '-' }} <span class="text-black/20 dark:text-white/20 mx-1">/</span> Vendor: {{ $shipment->shippingVendor?->name ?? '-' }}
                    </p>
                    <div class="text-[11px] font-mono tabular-nums text-emerald-600 dark:text-emerald-400">
                        {{ $stepperAttachedDocs }} / {{ $shipment->documents->count() }} Berkas Terlampir
                    </div>
                </div>
                <button type="button" onclick="selectTabAndCloseModal('docs')" 
                        class="btn-apple-tinted !h-8 !px-3 !text-xs shrink-0 flex items-center gap-1.5 self-start sm:self-auto cursor-pointer">
                    <i data-lucide="files" class="w-3.5 h-3.5"></i>
                    <span>Lihat Tab Berkas</span>
                </button>
            </div>

            <!-- Pos 2: Deteksi HS Code & Lartas -->
            <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full {{ $currentIdx >= 1 ? 'bg-emerald-500 text-white' : 'bg-slate-300 dark:bg-white/15 text-slate-700 dark:text-slate-200' }} font-bold text-[11px] flex items-center justify-center shrink-0">2</span>
                        <strong class="text-slate-900 dark:text-white text-xs">Pos 2: Deteksi HS Code &amp; Perizinan Lartas</strong>
                    </div>
                    <p class="text-slate-500 dark:text-slate-400 text-[11px] tabular-nums">
                        Total {{ $shipment->items->count() }} item barang <span class="text-black/20 dark:text-white/20 mx-1">/</span> Nilai CIF: {{ $shipment->currency }} {{ number_format($shipment->total_cif, 2) }}
                    </p>
                    <div class="text-[11px] {{ $shipment->lartas_info['has_lartas'] ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-emerald-600 dark:text-emerald-400' }}">
                        {{ $shipment->lartas_info['has_lartas'] ? $shipment->lartas_info['lartas_count'] . ' Produk Wajib Lartas (Izin Terlampir)' : 'Seluruh Barang Bebas Lartas' }}
                    </div>
                </div>
                <a href="{{ $stepperBcEditUrl }}"
                   class="btn-apple-tinted !h-8 !px-3 !text-xs shrink-0 flex items-center gap-1.5 self-start sm:self-auto">
                    <i data-lucide="package" class="w-3.5 h-3.5"></i>
                    <span>Kelola di {{ $stepperBcLabel }}</span>
                </a>
            </div>

            <!-- Pos 3: Draf Dokumen Pabean & CEISA -->
            <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full {{ $currentIdx >= 2 ? 'bg-emerald-500 text-white' : 'bg-slate-300 dark:bg-white/15 text-slate-700 dark:text-slate-200' }} font-bold text-[11px] flex items-center justify-center shrink-0">3</span>
                        <strong class="text-slate-900 dark:text-white text-xs">Pos 3: Draf Pabean, Approval &amp; CEISA 4.0</strong>
                    </div>
                    <p class="text-slate-500 dark:text-slate-400 text-[11px] font-mono">
                        No Aju: {{ $shipment->ceisaDocument?->nomor_aju ?? 'Belum ada draf' }}
                    </p>
                    <div class="text-[11px] text-slate-600 dark:text-slate-400 flex items-center gap-2">
                        <span>Status: <strong class="font-bold text-[#0284c7] dark:text-[#38BDF8]">{{ $shipment->ceisaDocument?->status ?? 'DRAFT' }}</strong></span>
                        @if($shipment->customs_channel)
                            <span class="text-black/20 dark:text-white/20 mx-1">/</span>
                            <span>Jalur: <strong class="font-bold">{{ $shipment->customs_channel }}</strong></span>
                        @endif
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0 self-start sm:self-auto">
                    <a href="{{ $stepperBcShowUrl }}"
                       class="btn-apple-tinted !h-8 !px-3 !text-xs flex items-center gap-1.5"
                       title="Buka Detail, Approval &amp; CEISA {{ $stepperBcLabel }}">
                        <i data-lucide="landmark" class="w-3.5 h-3.5"></i>
                        <span>Buka {{ $stepperBcLabel }}</span>
                    </a>
                </div>
            </div>

            <!-- Pos 4: Billing Kepabeanan MPN G3 -->
            <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full {{ $currentIdx >= 3 || $shipment->billing_code || $shipment->ceisaDocument?->kode_billing ? 'bg-amber-500 text-white' : 'bg-slate-300 dark:bg-white/15 text-slate-700 dark:text-slate-200' }} font-bold text-[11px] flex items-center justify-center shrink-0">4</span>
                        <strong class="text-slate-900 dark:text-white text-xs">Pos 4: Billing Kepabeanan MPN G3</strong>
                    </div>
                    @if($shipment->billing_code || $shipment->ceisaDocument?->kode_billing)
                        <p class="text-[11px] font-mono font-bold text-amber-600 dark:text-amber-400">
                            Kode Billing: {{ $shipment->billing_code ?? $shipment->ceisaDocument?->kode_billing }}
                        </p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                            Total Bayar: <strong class="text-slate-900 dark:text-white">Rp {{ number_format($shipment->ceisaDocument?->total_billing ?? $taxes['total_billing'] ?? 0, 0, ',', '.') }}</strong>
                            <span class="text-black/20 dark:text-white/20 mx-1">/</span> Jatuh Tempo: {{ $shipment->ceisaDocument?->tgl_jatuh_tempo_billing?->format('d/m/Y') ?? 'Sesuai Masa Berlaku SIMPONI' }}
                        </p>
                    @else
                        <p class="text-slate-500 dark:text-slate-400 text-[11px] italic">Kode billing akan diterbitkan otomatis setelah dokumen dikirim ke CEISA 4.0 melalui {{ $stepperBcLabel }}.</p>
                    @endif
                </div>
                @if($shipment->ceisaDocument?->kode_billing || $shipment->billing_code)
                    <a href="{{ route('pdf.billing', $shipment->id) }}" target="_blank"
                       class="btn-apple-tinted !h-8 !px-3 !text-xs shrink-0 flex items-center gap-1.5 self-start sm:self-auto" rel="noopener noreferrer">
                        <i data-lucide="receipt" class="w-3.5 h-3.5"></i>
                        <span>Cetak Billing</span>
                    </a>
                @endif
            </div>

            <!-- Pos 5+: Pelayaran, DO, dan Operasional Lapangan -->
            <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full {{ $currentIdx >= 4 ? 'bg-emerald-500 text-white' : 'bg-slate-300 dark:bg-white/15 text-slate-700 dark:text-slate-200' }} font-bold text-[11px] flex items-center justify-center shrink-0">5+</span>
                        <strong class="text-slate-900 dark:text-white text-xs">Pos 5-11: Rilis DO, Lapangan, &amp; Delivery</strong>
                    </div>
                    <p class="text-slate-500 dark:text-slate-400 text-[11px]">
                        Status: <strong class="text-slate-800 dark:text-slate-200">{{ $shipment->status_tahap }}</strong>
                        <span class="text-black/20 dark:text-white/20 mx-1">/</span> DO: {{ $shipment->do_release_date ? 'Dirilis (' . $shipment->do_release_date->format('d/m/Y') . ')' : 'Dalam Proses' }}
                    </p>
                </div>
                <button type="button" onclick="selectTabAndCloseModal('ops')" 
                        class="btn-apple-tinted !h-8 !px-3 !text-xs shrink-0 flex items-center gap-1.5 self-start sm:self-auto cursor-pointer">
                    <i data-lucide="truck" class="w-3.5 h-3.5"></i>
                    <span>Lihat Tab Lapangan &amp; DO</span>
                </button>
            </div>
        </div>

        <div class="pt-4 border-t border-black/10 dark:border-white/10 mt-4 flex items-center justify-between shrink-0">
            @if($canRollback && !$isBillingLocked && $currentIdx > 0)
                <button type="button" 
                        onclick="document.getElementById('modal-view-previous-process')?.classList.add('hidden'); document.getElementById('modal-rollback-stage')?.classList.remove('hidden');"
                        class="text-xs text-amber-600 dark:text-amber-400 hover:underline flex items-center gap-1 cursor-pointer">
                    <i data-lucide="rotate-ccw" class="w-3 h-3"></i>
                    <span>Perlu mengubah data pos sebelumnya? Buka form rollback</span>
                </button>
            @else
                <span class="text-[11px] text-slate-400">Seluruh data riwayat di atas tersinkronisasi langsung dengan CEISA 4.0.</span>
            @endif

            <button type="button" onclick="document.getElementById('modal-view-previous-process')?.classList.add('hidden')" class="btn-apple-gray text-xs px-4 py-2 cursor-pointer">
                Tutup
            </button>
        </div>
    </div>
</div>

<!-- ======================================================== -->
<!-- MODAL: BUKA / ROLLBACK PROSES SEBELUMNYA                -->
<!-- Hanya aktif jika belum Billing                          -->
<!-- ======================================================== -->
@if($canRollback)
<div id="modal-rollback-stage" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6 hidden" role="dialog" aria-modal="true" aria-label="Buka atau Kembalikan Proses Sebelumnya">
    <div onclick="document.getElementById('modal-rollback-stage')?.classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 shadow-2xl p-6 pb-24 sm:pb-6 text-xs text-slate-800 dark:text-slate-200">
        <div class="flex items-center justify-between pb-3 border-b border-black/10 dark:border-white/10 mb-4">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                    <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
                </div>
                <div>
                    <h3 class="font-bold text-sm text-slate-900 dark:text-white">Buka / Kembalikan Proses Sebelumnya</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Pilih tahapan alur pengapalan yang ingin dibuka kembali</p>
                </div>
            </div>
            <button type="button" onclick="document.getElementById('modal-rollback-stage')?.classList.add('hidden')" aria-label="Tutup modal rollback" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-1.5 rounded-lg min-h-[44px] min-w-[44px] sm:min-h-[32px] sm:min-w-[32px] inline-flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        @if($isBillingLocked)
            <div class="p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200/80 dark:border-rose-900/50 text-rose-800 dark:text-rose-300 text-xs mb-4">
                <strong class="inline-flex items-center gap-1.5"><i data-lucide="lock" class="w-3.5 h-3.5 shrink-0"></i><span>Pengeditan & Rollback Terkunci:</span></strong>
                <p class="mt-1 text-[11px]">Kode Billing Kepabeanan telah terbit. Dokumen tidak dapat dikembalikan ke tahap sebelum billing karena kewajiban pembayaran telah tercatat di CEISA DJBC. Silakan gunakan tombol <strong>"Lihat Proses Sebelumnya"</strong> untuk meninjau data pos sebelumnya secara read-only.</p>
            </div>
        @endif

        <form action="{{ route('core.document.rollback-stage', $shipment->id) }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label for="rollback_target_stage" class="block font-semibold mb-1 text-slate-700 dark:text-slate-300">Pos / Tahapan Target Pembukaan Kembali *</label>
                <select name="target_stage" id="rollback_target_stage" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-semibold focus:ring-2 focus:ring-[#0284c7]">
                    <option value="DOC_COLLECTING" {{ $isBillingLocked ? 'disabled' : '' }} {{ $currentIdx > 0 && !$isBillingLocked ? 'selected' : '' }}>Pos 1: Dokumen (Pengumpulan & Kelengkapan Berkas) {{ $isBillingLocked ? '[Terkunci - Billing Terbit]' : '' }}</option>
                    <option value="HS_DETECTED" {{ $isBillingLocked ? 'disabled' : '' }} {{ $currentIdx > 1 && !$isBillingLocked ? 'selected' : '' }}>Pos 2: HS & Lartas (Pencocokan Pos Tarif BTKI) {{ $isBillingLocked ? '[Terkunci - Billing Terbit]' : '' }}</option>
                    <option value="DRAFT_REVIEW" {{ $isBillingLocked ? 'disabled' : '' }} {{ $currentIdx > 2 && !$isBillingLocked ? 'selected' : '' }}>Pos 3: Dokumen Pabean (Draft Review PIB/PEB) {{ $isBillingLocked ? '[Terkunci - Billing Terbit]' : '' }}</option>
                    @if($currentIdx > 3)
                        <option value="CEISA_SUBMITTED" {{ $isBillingLocked ? 'disabled' : '' }}>Pos 3: CEISA Submitted (Gateway Pengiriman)</option>
                        <option value="BILLING_ISSUED" {{ $isBillingLocked ? 'selected' : '' }}>Pos 4: Billing Pabean Terbit</option>
                    @endif
                    @if($currentIdx > 4)
                        <option value="BILLING_PAID">Pos 5: Pelayaran & DO (Proses Rilis)</option>
                    @endif
                    @if($currentIdx > 5)
                        <option value="ARRIVED">Pos 6: Kedatangan & Jalur</option>
                    @endif
                    @if($currentIdx > 6)
                        <option value="TRAFFIC_HOLD">Pos 7: Hold & Notul Bea Cukai</option>
                    @endif
                    @if($currentIdx > 7)
                        <option value="SPPB_RELEASED">Pos 8: SPPB & Gate Out</option>
                    @endif
                </select>
                <p class="text-[11px] text-slate-400 mt-1">Mengembalikan alur ke tahap ini akan membuka kembali kesempatan mengedit data atau verifikasi pada pos tersebut.</p>
            </div>

            @if($shipment->ceisaDocument)
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10">
                    <label class="flex items-start gap-2.5 {{ $isBillingLocked ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer' }}">
                        <input type="checkbox" name="reopen_ceisa_draft" value="1" {{ $isBillingLocked ? 'disabled' : 'checked' }} class="mt-0.5 rounded text-[#0284c7] focus:ring-[#0284c7]">
                        <div>
                            <span class="font-semibold block text-slate-800 dark:text-white">Buka Kembali Dokumen Pabean (CEISA) ke Status DRAFT</span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 block mt-0.5">
                                @if($isBillingLocked)
                                    <strong class="text-rose-600 dark:text-rose-400">Terkunci:</strong> Kode Billing telah diterbitkan oleh DJBC. Dokumen tidak dapat dikembalikan ke DRAFT.
                                @else
                                    Mengizinkan operator / staf dokumen untuk merevisi rincian barang, nilai CIF/FOB, dan dokumen pelengkap lartas.
                                @endif
                            </span>
                        </div>
                    </label>
                </div>
            @endif

            <div>
                <label for="rollback_alasan" class="block font-semibold mb-1 text-slate-700 dark:text-slate-300">Alasan Pembukaan Kembali (Catatan Audit Trail)</label>
                <textarea id="rollback_alasan" name="alasan" rows="3" placeholder="Contoh: Revisi rincian nilai invoice / perubahan pos tarif HS Code dari supplier..." 
                          class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] text-xs"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-black/10 dark:border-white/10">
                <button type="button" onclick="document.getElementById('modal-rollback-stage')?.classList.add('hidden')" class="btn-apple-gray text-xs px-3.5 py-2">
                    Batal
                </button>
                <button type="submit" 
                        {{ $isBillingLocked ? 'disabled' : '' }}
                        class="btn-apple-filled text-xs px-4 py-2 !bg-amber-600 hover:!bg-amber-700 text-white inline-flex items-center gap-1.5 {{ $isBillingLocked ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer' }}">
                    <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                    <span>Kembalikan & Buka Proses</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endif

<!-- Modal Kirim Email Draft Pabean (Divisi Dokumen) -->
<div id="modal-send-document-draft" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6 hidden" role="dialog" aria-modal="true" aria-label="Kirim Review Draft Dokumen Pabean">
    <div onclick="document.getElementById('modal-send-document-draft')?.classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 shadow-2xl p-6 pb-24 sm:pb-6 text-xs text-slate-800 dark:text-slate-200 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/10 dark:border-white/10">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-indigo-500/15 text-indigo-700 dark:text-indigo-400 flex items-center justify-center font-bold">
                    <i data-lucide="file-check-2" class="w-4 h-4"></i>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Kirim Review Draft Dokumen Pabean</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Dikirim atas nama resmi Divisi Dokumen &amp; Kepabeanan</p>
                </div>
            </div>
            <button type="button" onclick="document.getElementById('modal-send-document-draft')?.classList.add('hidden')" aria-label="Tutup modal kirim draft" class="btn-apple-gray !p-1.5 rounded-full min-h-[44px] min-w-[44px] sm:min-h-[32px] sm:min-w-[32px] inline-flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <!-- Identitas Pengirim Resmi Divisi Dokumen -->
        <div class="p-3 rounded-2xl bg-indigo-50/50 dark:bg-indigo-950/20 border border-indigo-200/80 dark:border-indigo-900/40 text-[11px] space-y-1">
            <div class="flex items-center justify-between">
                <span class="font-semibold text-indigo-900 dark:text-indigo-300 flex items-center gap-1.5">
                    <i data-lucide="badge-check" class="w-3.5 h-3.5 text-indigo-600"></i>
                    <span>Divisi Pengirim: <strong>Dokumen Kepabeanan</strong></span>
                </span>
                <span class="px-2 py-0.5 rounded-md font-mono text-[11px] font-bold bg-indigo-200/80 dark:bg-indigo-900/60 text-indigo-900 dark:text-indigo-200">
                    {{ \App\Models\SystemSetting::get('email_document_from_address', 'dokumen@agungtranssolusindo.com') }}
                </span>
            </div>
            <div class="text-slate-600 dark:text-slate-300">
                Nama Pengirim: <strong>{{ \App\Models\SystemSetting::get('email_document_from_name', 'PT Agung Trans Solusindo - Dokumen') }}</strong> &bull; Reply-To: <span class="font-mono">{{ \App\Models\SystemSetting::get('email_document_reply_to', 'dokumen@agungtranssolusindo.com') }}</span>
            </div>
        </div>

        @canany(['document.create', 'document.edit'])
        <form action="{{ route('core.document.send-draft-email', $shipment->id) }}" method="POST" class="space-y-3.5">
            @csrf
            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label for="draft_nomor_aju" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Pengajuan</label>
                    <input id="draft_nomor_aju" type="text" value="{{ $shipment->nomor_aju ?: $shipment->project_no }}" readonly class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10 text-slate-700 dark:text-slate-200 text-xs font-mono font-bold cursor-not-allowed">
                </div>
                <div>
                    <label for="draft_jenis_dokumen" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Dokumen</label>
                    <input id="draft_jenis_dokumen" type="text" value="{{ $shipment->type === 'EXPORT' ? 'BC 3.0 (PEB Ekspor)' : 'BC 2.0 (PIB Impor)' }}" readonly class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10 text-indigo-700 dark:text-indigo-300 text-xs font-bold cursor-not-allowed">
                </div>
            </div>

            <div>
                <label for="draft_recipient_email" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Klien Penerima <span class="text-rose-500">*</span></label>
                <input id="draft_recipient_email" type="email" name="recipient_email" value="{{ $shipment->client?->email }}" required placeholder="import.dept@klien.com" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono text-xs focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                <p class="text-[11px] text-slate-400 mt-1">Dapat diubah ke email tim kepabeanan/logistik internal pihak klien.</p>
            </div>

            <div>
                <label for="draft_custom_notes" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Tambahan untuk Klien (Opsional)</label>
                <textarea id="draft_custom_notes" name="custom_notes" rows="3" placeholder="Contoh: Mohon review draft PIB terlampir, konfirmasi nilai CIF & pos tarif HS Code sebelum kami kirim final ke sistem CEISA..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white text-xs focus:ring-2 focus:ring-indigo-500 focus:outline-none"></textarea>
            </div>

            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/80 dark:border-white/10 flex items-center justify-between text-[11px] text-slate-600 dark:text-slate-300">
                <span class="flex items-center gap-1.5">
                    <i data-lucide="file-text" class="w-3.5 h-3.5 text-rose-500"></i>
                    <span>Lampiran Otomatis: <strong>Draft {{ $shipment->type === 'EXPORT' ? 'PEB' : 'PIB' }} PDF</strong></span>
                </span>
                <a href="{{ route('emails.preview.document', $shipment->id) }}" target="_blank" class="text-indigo-600 dark:text-indigo-400 hover:underline font-semibold flex items-center gap-1" rel="noopener noreferrer">
                    <span>Preview Format Email</span>
                    <i data-lucide="external-link" class="w-3 h-3"></i>
                </a>
            </div>

            <div class="pt-3 border-t border-slate-100 dark:border-white/10 flex items-center justify-end space-x-2">
                <button type="button" onclick="document.getElementById('modal-send-document-draft')?.classList.add('hidden')" class="btn-apple-gray">Batal</button>
                <button type="submit" class="btn-apple-filled !bg-indigo-600 hover:!bg-indigo-700 inline-flex items-center gap-1.5 text-white">
                    <i data-lucide="send" class="w-3.5 h-3.5"></i>
                    <span>Kirim Draft Pabean Sekarang</span>
                </button>
            </div>
        </form>
        @endcanany
    </div>
</div>
