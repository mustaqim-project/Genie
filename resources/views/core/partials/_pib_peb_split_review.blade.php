@php
    $isPortal = $isPortal ?? false;
    $docKind = $structuredDraft['docKind'] ?? 'PIB';
    $taxes = $structuredDraft['taxes'] ?? ['kurs' => 15850, 'cif_idr' => 0, 'bea_masuk' => 0, 'ppn' => 0, 'pph' => 0, 'total_billing' => 0];
    $commentsBySlot = $structuredDraft['commentsBySlot'] ?? [];
    $checklistGroups = $structuredDraft['checklistGroups'] ?? [];
    $checklistState = $structuredDraft['checklistState'] ?? (is_array($shipment->doc_review_checklist) ? $shipment->doc_review_checklist : []);
    $reviewStatus = $shipment->doc_review_status ?? 'PENDING';
    $openCommentCount = $shipment->reviewComments->where('status', 'OPEN')->count();
    $totalCommentsCount = $shipment->reviewComments->count();

    $checklistEndpoint = $isPortal
        ? route('portal.review.checklist', $shipment->portal_token ?? 'preview')
        : route('core.document.review.checklist', $shipment->id);

    $flatChecklist = [];
    foreach ($checklistGroups as $grp) {
        foreach (($grp['items'] ?? []) as $ci) {
            $flatChecklist[] = $ci;
        }
    }
    $totalChecklistCount = count($flatChecklist);

    // Supporting documents for right-hand live PDF/image viewer
    $docFileExists = static function (?string $relPath): bool {
        $path = trim((string) $relPath);
        if ($path === '') {
            return false;
        }
        foreach (['private', 'local', 'public'] as $disk) {
            try {
                if (\Illuminate\Support\Facades\Storage::disk($disk)->exists($path)) {
                    return true;
                }
            } catch (\Throwable) {
            }
        }
        return is_file($path);
    };

    $supportingDocs = [];
    $shipDocs = $shipment->relationLoaded('documents') ? $shipment->documents : $shipment->documents()->get();
    foreach ($shipDocs as $sd) {
        if (empty($sd->file_path)) {
            continue;
        }
        $fname = (string) ($sd->nama_file ?: basename($sd->file_path));
        $ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
        $supportingDocs[] = [
            'id' => (string) $sd->id,
            'source' => 'shipment',
            'type' => strtoupper((string) ($sd->jenis_dokumen ?: 'DOKUMEN')),
            'name' => $fname,
            'label' => strtoupper((string) ($sd->jenis_dokumen ?: 'DOKUMEN')) . ' - ' . $fname,
            'ext' => $ext,
            'is_pdf' => $ext === 'pdf',
            'is_image' => in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true),
            'file_exists' => $docFileExists($sd->file_path),
            'url' => $isPortal
                ? route('portal.preview-doc', ['token' => $shipment->portal_token ?? 'preview', 'docId' => $sd->id, 'source' => 'shipment'])
                : route('core.document.preview-doc', ['id' => $shipment->id, 'docId' => $sd->id]),
        ];
    }
    $itemCustomDocs = $shipment->relationLoaded('itemCustomsDocuments') ? $shipment->itemCustomsDocuments : $shipment->itemCustomsDocuments()->get();
    foreach ($itemCustomDocs as $icd) {
        if (empty($icd->file_path)) {
            continue;
        }
        $fname = (string) ($icd->file_name ?: basename($icd->file_path));
        $ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
        $supportingDocs[] = [
            'id' => (string) $icd->id,
            'source' => 'item',
            'type' => strtoupper((string) ($icd->kode_dokumen ?: $icd->nama_dokumen ?: 'LAMPIRAN')),
            'name' => $fname,
            'label' => strtoupper((string) ($icd->nama_dokumen ?: $icd->kode_dokumen ?: 'LAMPIRAN')) . ' - ' . $fname,
            'ext' => $ext,
            'is_pdf' => $ext === 'pdf',
            'is_image' => in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true),
            'file_exists' => $docFileExists($icd->file_path),
            'url' => $isPortal
                ? route('portal.preview-doc', ['token' => $shipment->portal_token ?? 'preview', 'docId' => $icd->id, 'source' => 'item'])
                : route('core.document.item-document.preview', ['id' => $shipment->id, 'docId' => $icd->id]),
        ];
    }

    $initialDocIndex = 0;
    foreach ($supportingDocs as $sIdx => $sDoc) {
        if (!empty($sDoc['file_exists'])) {
            $initialDocIndex = (int) $sIdx;
            break;
        }
    }

    $serializedComments = $shipment->reviewComments->map(function ($c) use ($isPortal, $shipment) {
        return [
            'id' => (string) $c->id,
            'section_key' => (string) $c->section_key,
            'side' => (string) $c->side,
            'shipment_item_id' => $c->shipment_item_id ? (string) $c->shipment_item_id : '',
            'field_label' => (string) ($c->field_label ?? ''),
            'author_name' => (string) $c->author_name,
            'author_type' => (string) $c->author_type,
            'revision_no' => (int) $c->revision_no,
            'comment' => (string) $c->comment,
            'status' => (string) $c->status,
            'created_at_fmt' => $c->created_at ? $c->created_at->format('d/m/Y H:i') : '',
            'resolve_url' => (!$isPortal && $c->status === 'OPEN')
                ? route('core.document.review.comment.resolve', [$shipment->id, $c->id])
                : null,
        ];
    })->values();
@endphp

<script>
window.pibPebReviewWorkspace = function () {
    return {
        showChecklist: true,
        showAttachments: true,
        zoom: 100,
        docZoom: 100,
        activeDocIndex: {{ $initialDocIndex }},
        selectedKey: @json($flatChecklist[0]['key'] ?? 'kantor_jenis'),
        checklist: @json((object) $checklistState),
        comments: @json($serializedComments),
        supportingDocs: @json($supportingDocs),
        checklistUrl: @json($checklistEndpoint),
        csrfToken: @json(csrf_token()),
        commentModalOpen: false,
        modalKey: '',
        modalSection: '',
        modalSide: 'left',
        modalItemId: '',
        modalLabel: '',
        savingKey: null,

        get gridColumnsClass() {
            if (this.showChecklist && this.showAttachments) {
                return 'xl:grid-cols-[240px_minmax(0,1fr)_360px] 2xl:grid-cols-[255px_minmax(0,1fr)_420px]';
            }
            if (this.showChecklist && !this.showAttachments) {
                return 'xl:grid-cols-[240px_minmax(0,1fr)_42px]';
            }
            if (!this.showChecklist && this.showAttachments) {
                return 'xl:grid-cols-[42px_minmax(0,1fr)_400px] 2xl:grid-cols-[42px_minmax(0,1fr)_460px]';
            }
            return 'xl:grid-cols-[42px_minmax(0,1fr)_42px]';
        },

        get approvedCount() {
            return Object.values(this.checklist || {}).filter(v => v && v.status === 'approved').length;
        },

        get currentDoc() {
            if (!this.supportingDocs || this.supportingDocs.length === 0) return null;
            return this.supportingDocs[this.activeDocIndex] || this.supportingDocs[0];
        },

        prevDoc() {
            if (this.supportingDocs.length <= 1) return;
            this.activeDocIndex = (this.activeDocIndex - 1 + this.supportingDocs.length) % this.supportingDocs.length;
        },

        nextDoc() {
            if (this.supportingDocs.length <= 1) return;
            this.activeDocIndex = (this.activeDocIndex + 1) % this.supportingDocs.length;
        },

        isApproved(key) {
            return this.checklist && this.checklist[key] && this.checklist[key].status === 'approved';
        },

        isFlagged(key) {
            return this.checklist && this.checklist[key] && this.checklist[key].status === 'rejected';
        },

        sectionHighlight(key) {
            if (this.isApproved(key)) {
                return this.selectedKey === key
                    ? 'bg-emerald-100/75 ring-2 ring-inset ring-emerald-500'
                    : 'bg-emerald-50/80';
            }
            if (this.isFlagged(key)) {
                return this.selectedKey === key
                    ? 'bg-rose-100/70 ring-2 ring-inset ring-rose-500'
                    : 'bg-rose-50/70';
            }
            if (this.selectedKey === key) {
                return 'bg-sky-50/60 ring-2 ring-inset ring-sky-500';
            }
            return '';
        },

        selectChecklist(key, section, side, itemId, label, shouldScroll = false) {
            this.selectedKey = key;
            if (shouldScroll) {
                this.$nextTick(() => {
                    const target = document.getElementById('pdf-sec-' + key);
                    if (target) {
                        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                });
            }
        },

        async toggleApprove(key) {
            const nextStatus = this.isApproved(key) ? 'pending' : 'approved';
            const copy = Object.assign({}, this.checklist || {});
            if (nextStatus === 'pending') {
                delete copy[key];
            } else {
                copy[key] = { status: nextStatus };
            }
            this.checklist = copy;
            this.selectedKey = key;
            this.savingKey = key;

            try {
                const res = await fetch(this.checklistUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ item_key: key, status: nextStatus }),
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data && data.checklist) {
                        this.checklist = data.checklist;
                    }
                }
            } catch (e) {
                console.error(e);
            } finally {
                this.savingKey = null;
            }
        },

        openCommentModal(key, section, side, itemId, label) {
            this.selectedKey = key;
            this.modalKey = key;
            this.modalSection = section;
            this.modalSide = side || 'left';
            this.modalItemId = itemId || '';
            this.modalLabel = label;
            this.commentModalOpen = true;
            this.$nextTick(() => {
                const ta = document.querySelector('#modal-review-comment textarea');
                if (ta) setTimeout(() => ta.focus(), 80);
            });
        },

        matchesComment(c, key, section, side, itemId, label) {
            if (itemId) {
                return c.section_key === 'items' && c.shipment_item_id === itemId;
            }
            if (c.section_key !== section || c.side !== side || c.shipment_item_id) {
                return false;
            }
            if (!c.field_label) {
                return true;
            }
            return c.field_label === label || c.field_label.includes(label) || label.includes(c.field_label);
        },

        commentCountFor(key, section, side, itemId, label) {
            return (this.comments || []).filter(c => c.status === 'OPEN' && this.matchesComment(c, key, section, side, itemId, label)).length;
        },

        get modalComments() {
            return (this.comments || []).filter(c => this.matchesComment(c, this.modalKey, this.modalSection, this.modalSide, this.modalItemId, this.modalLabel));
        }
    };
};
</script>

<div x-data="pibPebReviewWorkspace()"
     class="space-y-3">

    <!-- Compact Top Status & Approval Bar -->
    <div class="px-3.5 py-2.5 rounded-2xl border {{ $reviewStatus === 'APPROVED' ? 'bg-emerald-50 dark:bg-emerald-950/25 border-emerald-200 dark:border-emerald-800/40' : ($reviewStatus === 'CHANGES_REQUESTED' ? 'bg-amber-50 dark:bg-amber-950/25 border-amber-200 dark:border-amber-800/40' : 'bg-white dark:bg-[#1C1C1E] border-black/[0.08] dark:border-white/[0.1]') }} flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold font-mono
                {{ $reviewStatus === 'APPROVED' ? 'bg-emerald-600 text-white' : ($reviewStatus === 'CHANGES_REQUESTED' ? 'bg-amber-500 text-white' : 'bg-[#0284c7] text-white') }}">
                {{ $docKind }} • {{ $reviewStatus }}
            </span>
            <span class="font-mono text-[11px] px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300 tabular-nums">Rev-{{ (int) ($shipment->doc_review_revision ?? 1) }}</span>
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-[11px] font-semibold tabular-nums">
                <span x-text="approvedCount + ' / {{ $totalChecklistCount }}'">0 / {{ $totalChecklistCount }}</span> Terperiksa
            </span>
            @if($totalCommentsCount > 0)
                <a href="#review-comments-history" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md {{ $openCommentCount > 0 ? 'bg-rose-100 dark:bg-rose-900/40 text-rose-700 dark:text-rose-300' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300' }} text-[11px] font-semibold hover:underline">
                    {{ $totalCommentsCount }} Catatan @if($openCommentCount > 0)({{ $openCommentCount }} terbuka)@endif
                </a>
            @endif
            @if($reviewStatus === 'APPROVED')
                <span class="text-[11px] text-emerald-700 dark:text-emerald-300">
                    Disetujui <strong>{{ $shipment->doc_review_approved_by_name }}</strong>
                    ({{ $shipment->doc_review_approved_at?->format('d M Y H:i') }})
                </span>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if($reviewStatus !== 'APPROVED' && !empty($approveAction))
                <form action="{{ $approveAction }}" method="POST" class="inline-flex items-center gap-2">
                    @csrf
                    @if($isPortal)
                        <label for="portal-approve-signer-{{ $shipment->id }}" class="sr-only">Nama PIC Penyetuju</label>
                        <input id="portal-approve-signer-{{ $shipment->id }}" type="text" name="signer_name" placeholder="Nama PIC Penyetuju..." class="h-8 px-2.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs w-40">
                    @endif
                    <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer">
                        <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>
                        <span>{{ $isPortal ? 'Setujui Draft ' . $docKind : 'Approve SPV / Manager' }}</span>
                    </button>
                </form>
            @endif
        </div>
    </div>

    <!-- =================================================================== -->
    <!-- 3-PANE SPLIT WORKSPACE: CHECKLIST | DRAFT PDF | LAMPIRAN VIEWER     -->
    <!-- =================================================================== -->
    <div :class="gridColumnsClass"
         class="grid grid-cols-1 gap-0 border border-slate-200 dark:border-white/10 rounded-2xl overflow-hidden bg-white dark:bg-[#1C1C1E] xl:h-[calc(100vh-145px)] xl:min-h-[640px]">

        <!-- --------------------------------------------------------------- -->
        <!-- PANE 1 (KIRI): CHECKLIST SIDEBAR                                -->
        <!-- --------------------------------------------------------------- -->
        <aside class="border-b xl:border-b-0 xl:border-r border-slate-200 dark:border-white/10 bg-white dark:bg-[#1C1C1E] flex flex-col min-h-0">
            <template x-if="!showChecklist">
                <div class="flex xl:flex-col items-center justify-between xl:justify-start py-2 px-3 xl:px-0 xl:py-3 gap-2">
                    <button type="button"
                            @click="showChecklist = true"
                            class="w-7 h-7 rounded-lg border border-slate-200 dark:border-white/15 flex items-center justify-center text-slate-500 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer"
                            title="Tampilkan Checklist"
                            aria-label="Tampilkan Checklist">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </button>
                    <span class="text-[11px] font-bold text-slate-500 xl:[writing-mode:vertical-rl] xl:rotate-180">Checklist</span>
                </div>
            </template>

            <div x-show="showChecklist" class="flex flex-col h-full min-h-0">
                <div class="px-3.5 py-2.5 border-b border-slate-200/80 dark:border-white/10 flex items-center justify-between shrink-0">
                    <span class="text-xs font-bold text-slate-900 dark:text-white tracking-tight">Checklist</span>
                    <button type="button"
                            @click="showChecklist = false"
                            class="w-6 h-6 rounded-md border border-slate-200 dark:border-white/15 flex items-center justify-center text-slate-400 hover:text-slate-700 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer"
                            title="Sembunyikan Checklist"
                            aria-label="Sembunyikan Checklist">
                        <i data-lucide="chevron-left" class="w-3.5 h-3.5"></i>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-2 py-2.5 space-y-4 text-xs">
                    @foreach($checklistGroups as $group)
                        @if(count($group['items'] ?? []) > 0)
                            <div class="space-y-1">
                                <div class="px-2 text-[11px] font-bold tracking-normal text-slate-400 dark:text-slate-500">
                                    {{ $group['group'] }}
                                </div>
                                @foreach($group['items'] as $ci)
                                    @php
                                        $cKey = $ci['key'];
                                        $cSection = $ci['section'];
                                        $cSide = $ci['side'];
                                        $cItemId = $ci['item_id'] ?? '';
                                        $cLabel = $ci['label'];
                                    @endphp
                                    <div @click="selectChecklist('{{ $cKey }}', '{{ $cSection }}', '{{ $cSide }}', '{{ $cItemId }}', '{{ addslashes($cLabel) }}', true)"
                                         :class="isApproved('{{ $cKey }}')
                                            ? 'bg-emerald-50/90 dark:bg-emerald-950/30 text-emerald-800 dark:text-emerald-200 font-semibold'
                                            : (isFlagged('{{ $cKey }}')
                                                ? 'bg-rose-50/80 dark:bg-rose-950/30 text-rose-800 dark:text-rose-200 font-semibold'
                                                : (selectedKey === '{{ $cKey }}'
                                                    ? 'bg-slate-100 dark:bg-white/10 text-slate-900 dark:text-white font-semibold'
                                                    : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/[0.04]'))"
                                         class="group flex items-center justify-between gap-1.5 px-2 py-1.5 rounded-lg cursor-pointer transition-colors">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <button type="button"
                                                    @click.stop="toggleApprove('{{ $cKey }}')"
                                                    :title="isApproved('{{ $cKey }}') ? 'Batalkan Checklist' : 'Tandai Sesuai'"
                                                    aria-label="Toggle status {{ $cLabel }}"
                                                    class="shrink-0 w-4 h-4 rounded-full flex items-center justify-center transition-colors cursor-pointer"
                                                    :class="isApproved('{{ $cKey }}')
                                                        ? 'bg-emerald-500 text-white'
                                                        : (isFlagged('{{ $cKey }}')
                                                            ? 'bg-rose-500 text-white'
                                                            : 'border border-slate-300 dark:border-slate-600 text-transparent hover:border-emerald-500')">
                                                <template x-if="isApproved('{{ $cKey }}')">
                                                    <svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                </template>
                                                <template x-if="!isApproved('{{ $cKey }}') && isFlagged('{{ $cKey }}')">
                                                    <svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                                </template>
                                            </button>
                                            <span class="truncate text-[11.5px] leading-tight">{{ $cLabel }}</span>
                                        </div>

                                        <div class="flex items-center gap-1 shrink-0">
                                            <template x-if="commentCountFor('{{ $cKey }}', '{{ $cSection }}', '{{ $cSide }}', '{{ $cItemId }}', '{{ addslashes($cLabel) }}') > 0">
                                                <span class="px-1 rounded-full bg-amber-500 text-white text-[11px] font-mono font-bold"
                                                      x-text="commentCountFor('{{ $cKey }}', '{{ $cSection }}', '{{ $cSide }}', '{{ $cItemId }}', '{{ addslashes($cLabel) }}')"></span>
                                            </template>
                                            <button type="button"
                                                    @click.stop="openCommentModal('{{ $cKey }}', '{{ $cSection }}', '{{ $cSide }}', '{{ $cItemId }}', '{{ addslashes($cLabel) }}')"
                                                    class="w-4 h-4 rounded flex items-center justify-center text-slate-300 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 cursor-pointer transition-colors"
                                                    title="Beri catatan pada {{ $cLabel }}"
                                                    aria-label="Catatan {{ $cLabel }}">
                                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                            </button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </aside>

        <!-- --------------------------------------------------------------- -->
        <!-- PANE 2 (TENGAH): DRAFT PIB/PEB + MARGIN KONTROL ✓ / ×           -->
        <!-- --------------------------------------------------------------- -->
        <main class="flex flex-col min-w-0 min-h-0 bg-[#E5E7EB] dark:bg-[#111317]">
            <!-- Center Toolbar -->
            <div class="px-3.5 py-2 bg-white dark:bg-[#1C1C1E] border-b border-slate-200 dark:border-white/10 flex flex-wrap items-center justify-between gap-2 shrink-0">
                <div class="flex items-center gap-2 text-xs">
                    <span class="font-bold text-slate-900 dark:text-white">Preview Draft {{ $docKind }} ({{ $docKind === 'PEB' ? 'BC 3.0' : 'BC 2.0' }})</span>
                    <div class="hidden sm:flex items-center gap-1 ml-2">
                        <a href="#pdf-page-1" class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/15 text-[11px] font-medium text-slate-700 dark:text-slate-200">Header</a>
                        <a href="#pdf-sec-pengangkutan" class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/15 text-[11px] font-medium text-slate-700 dark:text-slate-200">Pengangkut</a>
                        <a href="#pdf-sec-nilai" class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/15 text-[11px] font-medium text-slate-700 dark:text-slate-200">Nilai &amp; Dok</a>
                        <a href="#pdf-page-items-0" class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/15 text-[11px] font-medium text-slate-700 dark:text-slate-200">Barang ({{ count($structuredDraft['previewData']['barang'] ?? $shipment->items) }})</a>
                        <a href="#pdf-sec-pungutan" class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/15 text-[11px] font-medium text-slate-700 dark:text-slate-200">{{ $docKind === 'PEB' ? 'Pernyataan' : 'Pungutan' }}</a>
                    </div>
                </div>

                <!-- Zoom Controls -->
                <div class="flex items-center gap-1 text-xs">
                    <button type="button"
                            @click="zoom = Math.max(70, zoom - 10)"
                            class="w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-white/10 text-slate-600 dark:text-slate-300 flex items-center justify-center cursor-pointer"
                            title="Perkecil"
                            aria-label="Perkecil Draft">
                        <i data-lucide="zoom-out" class="w-3.5 h-3.5"></i>
                    </button>
                    <button type="button"
                            @click="zoom = 100"
                            class="px-2 h-7 rounded-lg border border-slate-200 dark:border-white/15 text-[11px] font-mono font-semibold tabular-nums text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-white/10 cursor-pointer"
                            title="Reset Zoom 100%"
                            x-text="zoom + '%'">100%</button>
                    <button type="button"
                            @click="zoom = Math.min(130, zoom + 10)"
                            class="w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-white/10 text-slate-600 dark:text-slate-300 flex items-center justify-center cursor-pointer"
                            title="Perbesar"
                            aria-label="Perbesar Draft">
                        <i data-lucide="zoom-in" class="w-3.5 h-3.5"></i>
                    </button>
                </div>
            </div>

            <!-- Scrollable PDF Canvas (Kontrol ✓ / × kini inline di tiap section & kolom Cek tabel) -->
            <div class="flex-1 overflow-auto p-3 sm:p-4">
                <div class="mx-auto w-full min-w-[780px] max-w-[960px]"
                     :style="'zoom: ' + (zoom / 100)">
                    @include('core.partials._pib_peb_pdf_sheet', [
                        'shipment' => $shipment,
                        'docKind' => $docKind,
                        'taxes' => $taxes,
                        'commentsBySlot' => $commentsBySlot,
                        'previewData' => $structuredDraft['previewData'] ?? null,
                    ])
                </div>
            </div>
        </main>

        <!-- --------------------------------------------------------------- -->
        <!-- PANE 3 (KANAN): LAMPIRAN PENDUKUNG (PDF / GAMBAR) VIEWER        -->
        <!-- --------------------------------------------------------------- -->
        <aside class="border-t xl:border-t-0 xl:border-l border-slate-200 dark:border-white/10 bg-slate-100 dark:bg-[#16171A] flex flex-col min-h-[420px] xl:min-h-0">
            <template x-if="!showAttachments">
                <div class="flex xl:flex-col items-center justify-between xl:justify-start py-2 px-3 xl:px-0 xl:py-3 gap-2 bg-white dark:bg-[#1C1C1E] h-full">
                    <button type="button"
                            @click="showAttachments = true"
                            class="w-7 h-7 rounded-lg border border-slate-200 dark:border-white/15 flex items-center justify-center text-slate-500 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer"
                            title="Tampilkan Lampiran Pendukung"
                            aria-label="Tampilkan Lampiran Pendukung">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"></polyline></svg>
                    </button>
                    <span class="text-[11px] font-bold text-slate-500 xl:[writing-mode:vertical-rl]">Lampiran Pendukung</span>
                </div>
            </template>

            <div x-show="showAttachments" class="flex flex-col h-full min-h-0">
                <!-- Document Switcher Top Bar -->
                <div class="px-3 py-2 bg-white dark:bg-[#1C1C1E] border-b border-slate-200 dark:border-white/10 space-y-1.5 shrink-0">
                    <div class="flex items-center justify-between gap-1.5">
                        <button type="button"
                                @click="showAttachments = false"
                                class="w-6 h-6 rounded-md border border-slate-200 dark:border-white/15 flex items-center justify-center text-slate-400 hover:text-slate-700 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 shrink-0 cursor-pointer"
                                title="Sembunyikan Panel Lampiran"
                                aria-label="Sembunyikan Panel Lampiran">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </button>

                        <template x-if="supportingDocs.length > 0">
                            <div class="flex items-center gap-1.5 min-w-0 flex-1">
                                <svg class="w-3.5 h-3.5 text-rose-500 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                                <select x-model.number="activeDocIndex"
                                        aria-label="Pilih Dokumen Lampiran"
                                        class="w-full h-7 px-2 rounded-lg border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold text-slate-800 dark:text-slate-100 truncate focus:outline-none focus:ring-1 focus:ring-sky-500">
                                    <template x-for="(doc, idx) in supportingDocs" :key="doc.id + '-' + idx">
                                        <option :value="idx" x-text="doc.label"></option>
                                    </template>
                                </select>
                            </div>
                        </template>
                        <template x-if="supportingDocs.length === 0">
                            <span class="text-xs font-bold text-slate-700 dark:text-slate-200 flex-1 truncate">Lampiran Pendukung</span>
                        </template>
                    </div>

                    <template x-if="supportingDocs.length > 0">
                        <div class="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400 pt-0.5">
                            <div class="flex items-center gap-1">
                                <button type="button"
                                        @click="prevDoc()"
                                        :disabled="supportingDocs.length <= 1"
                                        class="w-6 h-6 rounded-md hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center disabled:opacity-40 cursor-pointer"
                                        aria-label="Dokumen Sebelumnya">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"></polyline></svg>
                                </button>
                                <span class="font-mono text-[11px]">Dokumen <strong x-text="(activeDocIndex + 1) + '/' + supportingDocs.length"></strong></span>
                                <button type="button"
                                        @click="nextDoc()"
                                        :disabled="supportingDocs.length <= 1"
                                        class="w-6 h-6 rounded-md hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center disabled:opacity-40 cursor-pointer"
                                        aria-label="Dokumen Berikutnya">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                </button>
                            </div>

                            <div class="flex items-center gap-1" x-show="currentDoc">
                                <template x-if="currentDoc && currentDoc.is_image">
                                    <div class="flex items-center gap-1 mr-1">
                                        <button type="button" @click="docZoom = Math.max(50, docZoom - 15)" class="w-6 h-6 rounded hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center cursor-pointer" aria-label="Perkecil Gambar"><svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="5" y1="12" x2="19" y2="12"></line></svg></button>
                                        <span class="font-mono text-[11px]" x-text="docZoom + '%'"></span>
                                        <button type="button" @click="docZoom = Math.min(200, docZoom + 15)" class="w-6 h-6 rounded hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center cursor-pointer" aria-label="Perbesar Gambar"><svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg></button>
                                    </div>
                                </template>
                                <a :href="currentDoc ? currentDoc.url : '#'"
                                   target="_blank"
                                   class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/15 text-slate-700 dark:text-slate-200 inline-flex items-center gap-1 text-[11px] font-semibold"
                                   title="Buka di Tab Baru" rel="noopener noreferrer">
                                    <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                                    <span>Tab Baru</span>
                                </a>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Supporting Document Body -->
                <div class="flex-1 overflow-auto p-2 flex flex-col min-h-0">
                    <template x-if="currentDoc && currentDoc.file_exists && currentDoc.is_pdf">
                        <iframe :src="currentDoc.url"
                                class="w-full flex-1 min-h-[560px] rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#1C1C1E]"
                                title="Pratinjau Dokumen Pendukung"></iframe>
                    </template>

                    <template x-if="currentDoc && currentDoc.file_exists && currentDoc.is_image">
                        <div class="flex-1 overflow-auto flex items-start justify-center p-2 bg-white dark:bg-[#1C1C1E] rounded-xl border border-slate-200 dark:border-white/10">
                            <img :src="currentDoc.url"
                                 :alt="currentDoc.name"
                                 :style="'width: ' + docZoom + '%; max-width: none;'"
                                 class="rounded object-contain">
                        </div>
                    </template>

                    <template x-if="currentDoc && currentDoc.file_exists && !currentDoc.is_pdf && !currentDoc.is_image">
                        <div class="flex-1 flex flex-col items-center justify-center p-6 text-center bg-white dark:bg-[#1C1C1E] rounded-xl border border-slate-200 dark:border-white/10 space-y-3">
                            <div class="w-12 h-12 rounded-2xl bg-sky-50 dark:bg-sky-950/40 text-[#0284c7] flex items-center justify-center">
                                <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                            </div>
                            <div>
                                <div class="text-xs font-bold text-slate-900 dark:text-white" x-text="currentDoc.name"></div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Format berkas (<span class="uppercase font-mono" x-text="currentDoc.ext"></span>) tidak dapat ditampilkan inline.</p>
                            </div>
                            <a :href="currentDoc.url" target="_blank" class="px-3.5 py-2 rounded-xl bg-[#0284c7] text-white text-xs font-bold hover:bg-[#0071E3] inline-flex items-center gap-1.5" rel="noopener noreferrer">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                                <span>Unduh Berkas</span>
                            </a>
                        </div>
                    </template>

                    <template x-if="currentDoc && !currentDoc.file_exists">
                        <div class="flex-1 flex flex-col items-center justify-center p-6 text-center bg-white dark:bg-[#1C1C1E] rounded-xl border border-dashed border-amber-300 dark:border-amber-700/60 space-y-2">
                            <div class="w-11 h-11 rounded-2xl bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="9" y1="15" x2="15" y2="15"></line></svg>
                            </div>
                            <div class="text-xs font-bold text-slate-800 dark:text-slate-100" x-text="currentDoc.name"></div>
                            <div class="text-[11px] font-semibold text-amber-700 dark:text-amber-300">Berkas Fisik Belum Tersedia di Server</div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 max-w-xs leading-relaxed">
                                Metadata dokumen tercatat di proyek, namun berkas fisiknya belum diunggah ke penyimpanan server. Silakan unggah ulang pada detail dokumen proyek.
                            </p>
                        </div>
                    </template>

                    <template x-if="!currentDoc">
                        <div class="flex-1 flex flex-col items-center justify-center p-6 text-center bg-white dark:bg-[#1C1C1E] rounded-xl border border-dashed border-slate-300 dark:border-white/15 space-y-2">
                            <div class="w-11 h-11 rounded-2xl bg-slate-100 dark:bg-white/10 text-slate-400 flex items-center justify-center">
                                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                            </div>
                            <div class="text-xs font-bold text-slate-700 dark:text-slate-200">Belum Ada Dokumen Lampiran</div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 max-w-xs leading-relaxed">
                                Unggah berkas B/L, Commercial Invoice, Packing List, atau Certificate of Origin di detail proyek agar tampil berdampingan di panel ini untuk cross-check cepat.
                            </p>
                        </div>
                    </template>
                </div>
            </div>
        </aside>
    </div>

    <!-- =================================================================== -->
    <!-- COMMENT & REVISION MODAL (Triggered by margin × or Checklist ×)     -->
    <!-- =================================================================== -->
    <div id="modal-review-comment"
         x-show="commentModalOpen"
         x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         role="dialog"
         aria-modal="true">
        <div @click="commentModalOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/15 p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 max-h-[92vh] overflow-y-auto">
            <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-200 dark:border-white/10">
                <div>
                    <span class="text-[11px] font-bold tracking-normal text-rose-600 dark:text-rose-400">Catatan &amp; Koreksi Draft {{ $docKind }}</span>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white mt-0.5" x-text="modalLabel"></h3>
                </div>
                <button type="button"
                        @click="commentModalOpen = false"
                        class="w-8 h-8 rounded-xl bg-slate-100 dark:bg-white/10 text-slate-500 hover:text-slate-900 dark:hover:text-white flex items-center justify-center cursor-pointer"
                        aria-label="Tutup Dialog Catatan">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <!-- Existing comments on this section -->
            <template x-if="modalComments.length > 0">
                <div class="space-y-2 max-h-52 overflow-y-auto pr-1">
                    <template x-for="cmt in modalComments" :key="cmt.id">
                        <div class="p-3 rounded-xl text-xs border"
                             :class="cmt.status === 'RESOLVED'
                                ? 'bg-slate-50 dark:bg-white/[0.03] border-slate-200 dark:border-white/10 opacity-75'
                                : 'bg-amber-50/80 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800/40'">
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <span class="font-bold text-slate-900 dark:text-white">
                                    <span x-text="cmt.author_name"></span>
                                    <span class="text-[11px] font-mono px-1.5 py-0.5 rounded bg-black/5 dark:bg-white/10 ml-1" x-text="cmt.author_type"></span>
                                    <span class="text-[11px] font-mono text-slate-400 ml-1" x-text="'Rev-' + cmt.revision_no"></span>
                                </span>
                                <template x-if="cmt.resolve_url">
                                    <form :action="cmt.resolve_url" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="text-[11px] font-bold text-emerald-700 dark:text-emerald-400 hover:underline cursor-pointer">Tandai Selesai</button>
                                    </form>
                                </template>
                                <template x-if="!cmt.resolve_url">
                                    <span class="text-[11px] font-mono" :class="cmt.status === 'RESOLVED' ? 'text-emerald-600' : 'text-amber-600'" x-text="cmt.status"></span>
                                </template>
                            </div>
                            <p class="text-slate-700 dark:text-slate-300 leading-snug" x-text="cmt.comment"></p>
                        </div>
                    </template>
                </div>
            </template>

            @include('core.partials._pib_peb_comment_form', ['commentAction' => $commentAction, 'isPortal' => $isPortal])
        </div>
    </div>

    <!-- Riwayat Seluruh Catatan & Revisi Draft -->
    @if($shipment->reviewComments->count() > 0)
        <div id="review-comments-history" class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-4 space-y-2.5">
            <h4 class="text-xs font-bold text-slate-900 dark:text-white">Riwayat Seluruh Catatan &amp; Revisi Draft ({{ $shipment->reviewComments->count() }})</h4>
            <div class="space-y-1.5 max-h-60 overflow-y-auto">
                @foreach($shipment->reviewComments->sortByDesc('created_at') as $cmt)
                    <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.05] text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <span class="font-mono text-[11px] px-1.5 py-0.5 rounded bg-black/5 dark:bg-white/10">Rev-{{ $cmt->revision_no }}</span>
                            <span class="font-mono text-[11px] px-1.5 py-0.5 rounded bg-sky-100 dark:bg-sky-900/40 text-sky-700 dark:text-sky-300">{{ $cmt->field_label ?: strtoupper($cmt->section_key) }}</span>
                            <strong class="ml-1 text-slate-800 dark:text-white">{{ $cmt->author_name }}</strong>:
                            <span class="text-slate-600 dark:text-slate-300">{{ $cmt->comment }}</span>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="text-[11px] font-mono {{ $cmt->status === 'RESOLVED' ? 'text-emerald-600' : 'text-amber-600' }}">{{ $cmt->status }} • {{ $cmt->created_at->format('d/m H:i') }}</span>
                            @if(!$isPortal && $cmt->status === 'OPEN')
                                <form action="{{ route('core.document.review.comment.resolve', [$shipment->id, $cmt->id]) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="text-[11px] font-bold text-emerald-700 dark:text-emerald-400 hover:underline cursor-pointer">Tandai Selesai</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
