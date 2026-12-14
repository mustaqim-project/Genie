@extends('layouts.app')

@php
    $editingInvoice = $editingInvoice ?? null;
    $isEditing = $editingInvoice !== null;
    $isEditingDraft = $isEditing && $editingInvoice->isDraft();
    $invTitle = $isEditingDraft
        ? ('Edit Draft Invoice ' . $editingInvoice->invoice_no)
        : ($isEditing ? ('Edit Invoice ' . $editingInvoice->invoice_no) : 'Buat Invoice Penagihan Klien');

    $defaultSourceMode = $isEditing
        ? ($editingInvoice->shipment_id ? 'project' : 'standalone')
        : (old('shipment_id', $preselectedProjectId ?? '') ? 'project' : 'project');

    $inferBucket = static function (?string $cat, string $desc): string {
        $catUp = strtoupper((string) $cat);
        if ($catUp === 'FREIGHT' || $catUp === 'PELAYARAN_DO') {
            return 'PELAYARAN';
        }
        if ($catUp === 'TRUCKING') {
            return 'TRUCKING';
        }
        $u = strtoupper($desc);
        if (str_contains($u, 'TRUCK') || str_contains($u, 'TRAILER') || str_contains($u, 'DEPO') || str_contains($u, 'INLAND')) {
            return 'TRUCKING';
        }
        if (str_contains($u, 'PELAYARAN') || str_contains($u, 'FREIGHT') || str_contains($u, 'TERMINAL') || str_contains($u, 'THC') || str_contains($u, 'LOLO') || preg_match('/\bDO\b/', $u)) {
            return 'PELAYARAN';
        }
        return 'JASA_PPJK';
    };

    $defaultItems = [];
    if (is_array(old('items')) && count(old('items')) > 0) {
        foreach (old('items') as $k => $row) {
            $kind = (string) ($row['line_kind'] ?? 'JASA');
            $desc = (string) ($row['description'] ?? '');
            $defaultItems[] = [
                'uid' => 'old_' . $k,
                'description' => $desc,
                'line_kind' => $kind,
                'cost_bucket' => (string) ($row['cost_bucket'] ?? ($kind === 'REMBES' ? 'REMBES' : $inferBucket(null, $desc))),
                'qty' => (float) ($row['qty'] ?? 1),
                'unit_price_idr' => (float) ($row['unit_price_idr'] ?? 0),
                'hpp_idr' => (float) ($row['hpp_idr'] ?? 0),
                'cost_item_id' => (string) ($row['cost_item_id'] ?? ''),
            ];
        }
    } elseif ($isEditing && $editingInvoice->lines->isNotEmpty()) {
        foreach ($editingInvoice->lines as $k => $line) {
            $kind = strtoupper((string) ($line->line_kind ?? 'JASA')) === 'REMBES' ? 'REMBES' : 'JASA';
            $qtyVal = (float) ($line->qty ?? 1);
            $unitPriceVal = (float) ($line->unit_price_idr ?? ($qtyVal > 0 ? ((float) $line->amount / $qtyVal) : ($line->amount ?? 0)));
            $defaultItems[] = [
                'uid' => 'line_' . $line->id . '_' . $k,
                'description' => (string) $line->description,
                'line_kind' => $kind,
                'cost_bucket' => $kind === 'REMBES' ? 'REMBES' : $inferBucket($line->costItem?->category, (string) $line->description),
                'qty' => $qtyVal,
                'unit_price_idr' => $unitPriceVal,
                'hpp_idr' => (float) ($line->hpp_idr ?? 0),
                'cost_item_id' => (string) ($line->cost_item_id ?? ''),
            ];
        }
    } elseif ($isEditing) {
        $legacyDefs = [
            ['desc' => 'Talangan / Rembes Biaya Operasional & Pabean (Cost-to-Cost)', 'kind' => 'REMBES', 'bucket' => 'REMBES', 'amt' => (float) ($editingInvoice->talangan_pabean_idr ?? 0)],
            ['desc' => 'Biaya Pelayaran, DO & Terminal Pelabuhan', 'kind' => 'JASA', 'bucket' => 'PELAYARAN', 'amt' => (float) ($editingInvoice->biaya_pelayaran_idr ?? 0)],
            ['desc' => 'Jasa Pengurusan Kepabeanan (PPJK)', 'kind' => 'JASA', 'bucket' => 'JASA_PPJK', 'amt' => (float) ($editingInvoice->jasa_ppjk_idr ?? 0)],
            ['desc' => 'Biaya Trucking & Pengiriman Inland', 'kind' => 'JASA', 'bucket' => 'TRUCKING', 'amt' => (float) ($editingInvoice->biaya_trucking_idr ?? 0)],
        ];
        foreach ($legacyDefs as $idx => $ld) {
            if ($ld['amt'] > 0) {
                $defaultItems[] = [
                    'uid' => 'leg_' . $idx,
                    'description' => $ld['desc'],
                    'line_kind' => $ld['kind'],
                    'cost_bucket' => $ld['bucket'],
                    'qty' => 1,
                    'unit_price_idr' => $ld['amt'],
                    'hpp_idr' => $ld['kind'] === 'JASA' && $idx === 1 ? (float) ($editingInvoice->hpp_idr ?? 0) : 0,
                    'cost_item_id' => '',
                ];
            }
        }
    }

    if (empty($defaultItems)) {
        $defaultItems[] = [
            'uid' => 'init_1',
            'description' => 'Jasa Pengurusan Kepabeanan (PPJK)',
            'line_kind' => 'JASA',
            'cost_bucket' => 'JASA_PPJK',
            'qty' => 1,
            'unit_price_idr' => 1500000,
            'hpp_idr' => 0,
            'cost_item_id' => '',
        ];
    }

    $hasAnyInitialHpp = collect($defaultItems)->contains(fn ($it) => (float) ($it['hpp_idr'] ?? 0) > 0);
    $initialTanggal = old('tanggal', $isEditing && $editingInvoice->tanggal ? $editingInvoice->tanggal->format('Y-m-d') : now()->format('Y-m-d'));
    $initialJatuhTempo = old('jatuh_tempo', $isEditing && $editingInvoice->jatuh_tempo ? $editingInvoice->jatuh_tempo->format('Y-m-d') : now()->addDays(14)->format('Y-m-d'));
    $initialCatatan = old('catatan', $isEditing ? ($editingInvoice->catatan_pembayaran ?? '') : '');
@endphp

@section('title', $invTitle)

@section('content')
<script>
window.invoiceBuilderApp = function invoiceBuilderApp() {
    return {
        isEditing: @json($isEditing),
        isEditingDraft: @json($isEditingDraft),
        editingInvoiceId: @json($isEditing ? $editingInvoice->id : null),
        sourceMode: @json($defaultSourceMode),
        selectedShipmentId: @json(old('shipment_id', $preselectedProjectId ?? '')),
        clientId: @json(old('client_id', $isEditing ? ($editingInvoice->client_id ?? '') : ($preselectedProjectData['shipment']['client_id'] ?? ''))),
        invoiceType: @json(old('invoice_type', $isEditing ? ($editingInvoice->invoice_type ?? 'GABUNGAN') : 'GABUNGAN')),
        pphType: @json(old('pph_type', $isEditing ? ($editingInvoice->pph_type ?: 'NONE') : 'NONE')),
        ppnRatePct: {{ (float) ($isEditing && $editingInvoice->ppn_rate_pct !== null && !$editingInvoice->isRembes() ? $editingInvoice->ppn_rate_pct : ($taxConfig['ppn_jasa_pct'] ?? 1.1)) }},
        pph23RatePct: {{ (float) ($taxConfig['pph23_pct'] ?? 2.0) }},
        pphFinalRatePct: {{ (float) ($taxConfig['pph_final_pct'] ?? 0.5) }},
        showHppCol: @json($hasAnyInitialHpp),
        showProjectExpenses: false,

        shipmentsMap: {{ \Illuminate\Support\Js::from(collect($shipments)->keyBy('id')->map(fn ($s) => [
            'id' => $s->id,
            'project_no' => $s->project_no ?? $s->shipment_number,
            'client_id' => $s->client_id,
            'client_name' => $s->client?->name,
            'existing_invoice' => ($activeProjectInvoices ?? [])[(string) $s->id] ?? null,
        ])) }},
        masterCostItems: {{ \Illuminate\Support\Js::from(collect($masterCostItems)->map(fn ($m) => [
            'id' => $m->id,
            'code' => $m->code,
            'name' => $m->name,
            'category' => $m->category,
            'default_price_idr' => (float) ($m->default_price_idr ?? 0),
            'is_reimbursable' => (bool) ($m->is_reimbursable ?? false),
        ])->values()) }},
        selectedMasterId: '',

        projectLoading: false,
        projectError: '',
        projectMeta: @json($preselectedProjectData['shipment'] ?? null),
        projectExpenses: @json($preselectedProjectData['expenses'] ?? []),
        selectedExpenseUids: [],
        expenseFilterUnbilledOnly: true,

        items: {{ \Illuminate\Support\Js::from($defaultItems) }},

        init() {
            if (this.selectedShipmentId && this.projectExpenses.length > 0) {
                this.selectedExpenseUids = this.projectExpenses
                    .filter(e => !e.already_billed)
                    .map(e => e.uid);
                if (!this.isEditing) {
                    this.showProjectExpenses = true;
                }
            }
        },

        switchSourceMode(mode) {
            this.sourceMode = mode;
            if (mode === 'standalone') {
                this.selectedShipmentId = '';
                this.projectMeta = null;
                this.projectExpenses = [];
                this.selectedExpenseUids = [];
                this.projectError = '';
                this.showProjectExpenses = false;
            }
        },

        async onProjectChange() {
            const sid = (this.selectedShipmentId || '').trim();
            this.projectError = '';
            if (!sid) {
                this.projectMeta = null;
                this.projectExpenses = [];
                this.selectedExpenseUids = [];
                this.showProjectExpenses = false;
                return;
            }

            if (this.shipmentsMap[sid] && this.shipmentsMap[sid].client_id) {
                this.clientId = this.shipmentsMap[sid].client_id;
            }

            this.projectLoading = true;
            this.showProjectExpenses = true;
            try {
                const url = '{{ url('/finance/invoices/project-expenses') }}/' + encodeURIComponent(sid);
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    this.projectError = data.message || 'Gagal memuat pengeluaran proyek.';
                    this.projectExpenses = [];
                } else {
                    this.projectMeta = data.shipment || null;
                    if (this.projectMeta && this.projectMeta.client_id) {
                        this.clientId = this.projectMeta.client_id;
                    }
                    this.projectExpenses = Array.isArray(data.expenses) ? data.expenses : [];
                    this.selectedExpenseUids = this.projectExpenses
                        .filter(e => !e.already_billed)
                        .map(e => e.uid);
                }
            } catch (err) {
                this.projectError = 'Terjadi kesalahan saat mengambil pengeluaran proyek: ' + err.message;
            } finally {
                this.projectLoading = false;
                if (window.lucide) { lucide.createIcons(); }
            }
        },

        get visibleExpenses() {
            if (!this.expenseFilterUnbilledOnly) return this.projectExpenses;
            return this.projectExpenses.filter(e => !e.already_billed);
        },

        get selectedExistingInvoice() {
            const sid = (this.selectedShipmentId || '').trim();
            if (!sid) return null;
            const inv = this.projectMeta?.existing_invoice || this.shipmentsMap[sid]?.existing_invoice || null;
            if (!inv) return null;
            if (this.editingInvoiceId && inv.id === this.editingInvoiceId) return null;
            return inv;
        },

        toggleAllVisibleExpenses() {
            const visibleIds = this.visibleExpenses.map(e => e.uid);
            const allSelected = visibleIds.length > 0 && visibleIds.every(id => this.selectedExpenseUids.includes(id));
            if (allSelected) {
                this.selectedExpenseUids = this.selectedExpenseUids.filter(id => !visibleIds.includes(id));
            } else {
                const merged = new Set([...this.selectedExpenseUids, ...visibleIds]);
                this.selectedExpenseUids = Array.from(merged);
            }
        },

        importSelectedExpenses(replaceExisting = false) {
            const picked = this.projectExpenses.filter(e => this.selectedExpenseUids.includes(e.uid));
            if (picked.length === 0) return;

            if (replaceExisting) {
                this.items = [];
            }

            const existingKeys = new Set(this.items.map(i => (i.source_uid || (i.description + '|' + i.unit_price_idr))));
            for (const exp of picked) {
                if (existingKeys.has(exp.uid)) continue;
                this.items.push({
                    uid: 'exp_' + exp.uid + '_' + Date.now(),
                    source_uid: exp.uid,
                    description: exp.description,
                    line_kind: this.invoiceType === 'REMBES' ? 'REMBES' : exp.line_kind,
                    cost_bucket: exp.cost_bucket || (exp.line_kind === 'REMBES' ? 'REMBES' : 'JASA_PPJK'),
                    qty: Number(exp.qty || 1),
                    unit_price_idr: Number(exp.unit_price_idr || exp.amount || 0),
                    hpp_idr: Number(exp.hpp_idr || 0),
                    cost_item_id: exp.cost_item_id || ''
                });
            }
            if (window.lucide) { setTimeout(() => lucide.createIcons(), 30); }
        },

        addEmptyItem() {
            this.items.push({
                uid: 'man_' + Date.now() + '_' + Math.random().toString(36).slice(2, 6),
                description: '',
                line_kind: this.invoiceType === 'REMBES' ? 'REMBES' : 'JASA',
                cost_bucket: this.invoiceType === 'REMBES' ? 'REMBES' : 'JASA_PPJK',
                qty: 1,
                unit_price_idr: 0,
                hpp_idr: 0,
                cost_item_id: ''
            });
            if (window.lucide) { setTimeout(() => lucide.createIcons(), 30); }
        },

        addMasterItem() {
            if (!this.selectedMasterId) return;
            const found = this.masterCostItems.find(m => m.id === this.selectedMasterId);
            if (!found) return;
            const kind = (this.invoiceType === 'REMBES' || found.is_reimbursable || found.category === 'REIMBURSABLE_CUSTOMS') ? 'REMBES' : 'JASA';
            const bucket = kind === 'REMBES' ? 'REMBES' : (found.category === 'TRUCKING' ? 'TRUCKING' : (found.category === 'PELAYARAN_DO' ? 'PELAYARAN' : 'JASA_PPJK'));
            this.items.push({
                uid: 'mst_' + Date.now(),
                description: found.name,
                line_kind: kind,
                cost_bucket: bucket,
                qty: 1,
                unit_price_idr: Number(found.default_price_idr || 0),
                hpp_idr: 0,
                cost_item_id: ''
            });
            this.selectedMasterId = '';
            if (window.lucide) { setTimeout(() => lucide.createIcons(), 30); }
        },

        removeItemRow(idx) {
            this.items.splice(idx, 1);
            if (this.items.length === 0) {
                this.addEmptyItem();
            }
        },

        lineAmount(item) {
            return Math.round(Number(item.qty || 0) * Number(item.unit_price_idr || 0));
        },

        get rembesSubtotal() {
            return this.items.reduce((sum, it) => {
                const isRembes = this.invoiceType === 'REMBES' || it.line_kind === 'REMBES';
                return sum + (isRembes ? this.lineAmount(it) : 0);
            }, 0);
        },

        get jasaSubtotal() {
            if (this.invoiceType === 'REMBES') return 0;
            return this.items.reduce((sum, it) => {
                return sum + (it.line_kind !== 'REMBES' ? this.lineAmount(it) : 0);
            }, 0);
        },

        get subtotal() {
            return this.rembesSubtotal + this.jasaSubtotal;
        },

        get totalHpp() {
            return this.items.reduce((sum, it) => sum + Number(it.hpp_idr || 0), 0);
        },

        get ppn() {
            if (this.invoiceType === 'REMBES') return 0;
            return Math.round(this.jasaSubtotal * (Number(this.ppnRatePct || 0) / 100));
        },

        onInvoiceTypeChange() {
            if (this.invoiceType === 'REMBES') {
                this.pphType = 'NONE';
                this.items = this.items.map(it => ({
                    ...it,
                    line_kind: 'REMBES',
                    cost_bucket: 'REMBES',
                }));
            }
        },

        get pph() {
            if (this.invoiceType === 'REMBES') return 0;
            const rate = this.pphType === 'PPH_23' ? Number(this.pph23RatePct || 0) : (this.pphType === 'PPH_FINAL' ? Number(this.pphFinalRatePct || 0) : 0);
            return Math.round(this.jasaSubtotal * (rate / 100));
        },

        get total() {
            return this.subtotal + this.ppn;
        }
    };
};
</script>

<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="invoiceBuilderApp()">

    <x-module-header
        :title="$invTitle"
        :subtitle="$isEditingDraft
            ? 'Mode Draft aktif — ubah klien, tanggal, atau rincian item sebelum diterbitkan resmi ke buku besar.'
            : ($isEditing
                ? 'Ubah data klien, tanggal, atau rincian item tagihan; perubahan langsung memperbarui jurnal akuntansi.'
                : 'Susun rincian item dan qty tagihan dari pengeluaran proyek atau item mandiri, lalu simpan sebagai draft atau terbitkan.')"
        :badge="$isEditing ? ($isEditingDraft ? 'DRAFT' : ($editingInvoice->status ?: 'UNPAID')) : null"
        :badge-tone="$isEditingDraft ? 'slate' : ($isEditing ? 'amber' : 'blue')"
        :breadcrumbs="[
            ['label' => 'Finance', 'url' => route('finance.index')],
            ['label' => 'Invoice Klien', 'url' => route('finance.invoices.index')],
            ['label' => $isEditing ? (($isEditingDraft ? 'Edit Draft ' : 'Edit ') . $editingInvoice->invoice_no) : 'Buat Invoice'],
        ]"
    >
        <x-slot name="actions">
            @if($isEditing)
                <a href="{{ route('finance.invoices.show', $editingInvoice->id) }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                    <i data-lucide="eye" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Pratinjau</span>
                </a>
            @endif
            <a href="{{ route('finance.invoices.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Daftar Invoice</span>
            </a>
        </x-slot>
    </x-module-header>

    @if($errors->any())
        <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/60 text-xs text-rose-700 dark:text-rose-300 space-y-1">
            <div class="font-semibold flex items-center gap-1.5">
                <i data-lucide="alert-circle" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                <span>Mohon periksa kembali isian invoice berikut:</span>
            </div>
            <ul class="list-disc pl-5 space-y-0.5 text-[11px]">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ $isEditing ? route('finance.invoices.update', $editingInvoice->id) : route('finance.invoices.store') }}"
          method="POST"
          enctype="multipart/form-data"
          class="grid grid-cols-1 lg:grid-cols-12 gap-6 text-[13px]">
        @csrf
        @if($isEditing)
            @method('PUT')
        @endif

        {{-- Left 8 Cols: Form Builder Tertata --}}
        <div class="lg:col-span-8 space-y-5">

            {{-- Section 1: Sumber & Informasi Invoice --}}
            <section class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
                <div class="px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-[14px] font-semibold text-slate-900 dark:text-white">Informasi &amp; Sumber Invoice</h2>
                        <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-0.5">Tautkan ke proyek pengiriman atau buat tagihan mandiri, lalu lengkapi data klien dan tanggal.</p>
                    </div>
                    <div class="inline-flex items-center p-1 rounded-xl bg-black/[0.04] dark:bg-white/[0.06] text-[12px]">
                        <button type="button"
                                @click="switchSourceMode('project')"
                                :class="sourceMode === 'project' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#38bdf8] font-semibold shadow-xs' : 'text-slate-600 dark:text-slate-400 font-medium'"
                                class="px-3 py-1.5 rounded-lg inline-flex items-center gap-1.5 transition-colors cursor-pointer whitespace-nowrap">
                            <i data-lucide="folder-kanban" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Dari Project</span>
                        </button>
                        <button type="button"
                                @click="switchSourceMode('standalone')"
                                :class="sourceMode === 'standalone' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#38bdf8] font-semibold shadow-xs' : 'text-slate-600 dark:text-slate-400 font-medium'"
                                class="px-3 py-1.5 rounded-lg inline-flex items-center gap-1.5 transition-colors cursor-pointer whitespace-nowrap">
                            <i data-lucide="file-plus-2" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Invoice Mandiri</span>
                        </button>
                    </div>
                </div>

                <div class="p-5 space-y-5">
                    {{-- Pemilih Project & Pengeluaran --}}
                    <div x-show="sourceMode === 'project'" class="space-y-3 pb-4 border-b border-black/[0.06] dark:border-white/[0.08]">
                        <div class="flex flex-col sm:flex-row sm:items-end gap-3">
                            <div class="flex-1 min-w-0">
                                <label for="inv_shipment_id" class="block text-[12px] font-semibold text-slate-700 dark:text-slate-200 mb-1">
                                    Project / Shipment
                                    <span class="font-normal text-slate-500 dark:text-slate-400">(otomatis isi Klien &amp; muat pengeluaran)</span>
                                </label>
                                <select id="inv_shipment_id" name="shipment_id"
                                        x-model="selectedShipmentId"
                                        @change="onProjectChange()"
                                        class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12.5px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                    <option value="">-- Pilih Project / Nomor B/L --</option>
                                    @foreach($shipments as $s)
                                        @php $activeProjInv = ($activeProjectInvoices ?? [])[(string) $s->id] ?? null; @endphp
                                        <option value="{{ $s->id }}">{{ $s->project_no ?? $s->shipment_number }} — {{ $s->client?->name ?? 'Tanpa Klien' }} (B/L: {{ $s->nomor_bl_awb ?? '-' }})@if($activeProjInv) — [Sudah ada: {{ $activeProjInv['invoice_no'] }}]@endif</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="button"
                                    x-show="selectedShipmentId"
                                    @click="showProjectExpenses = !showProjectExpenses"
                                    class="btn-apple-gray !h-10 !px-3.5 !text-[12px] shrink-0 cursor-pointer whitespace-nowrap">
                                <i data-lucide="receipt" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                <span x-text="showProjectExpenses ? 'Sembunyikan Pengeluaran' : 'Pilih Pengeluaran (' + projectExpenses.length + ')'"></span>
                            </button>
                        </div>

                        <template x-if="selectedExistingInvoice">
                            <div class="p-3.5 rounded-xl bg-amber-500/10 border border-amber-500/30 flex flex-wrap items-center justify-between gap-3 text-[12px]">
                                <div class="text-amber-800 dark:text-amber-200 font-medium">
                                    <strong>1 Proyek = 1 Nomor Invoice:</strong> Proyek ini sudah memiliki invoice aktif
                                    <span class="font-mono font-bold" x-text="selectedExistingInvoice.invoice_no"></span>
                                    (<span x-text="selectedExistingInvoice.status"></span>) untuk Invoice Jasa &amp; Debit Note Rembes.
                                </div>
                                <a :href="selectedExistingInvoice.is_editable ? selectedExistingInvoice.edit_url : selectedExistingInvoice.show_url"
                                   class="btn-apple-filled !h-8 !px-3 !text-[11.5px] shrink-0">
                                    <span x-text="selectedExistingInvoice.is_editable ? ('Edit ' + selectedExistingInvoice.invoice_no) : ('Buka ' + selectedExistingInvoice.invoice_no)"></span>
                                </a>
                            </div>
                        </template>

                        <template x-if="projectMeta && projectMeta.doc_review_blocked">
                            <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/25 text-rose-700 dark:text-rose-300 text-[12px] font-medium" x-text="projectMeta.doc_review_message"></div>
                        </template>

                        <template x-if="projectLoading">
                            <div class="text-[12px] text-sky-700 dark:text-sky-300 font-medium py-1">Memuat daftar pengeluaran dari project...</div>
                        </template>

                        <template x-if="projectError">
                            <div class="text-[12px] text-rose-600 dark:text-rose-400 font-medium" x-text="projectError"></div>
                        </template>

                        <div x-show="!projectLoading && selectedShipmentId && showProjectExpenses"
                             x-cloak
                             class="rounded-xl border border-black/[0.08] dark:border-white/[0.1] bg-slate-50/70 dark:bg-white/[0.02] p-3.5 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2 text-[12px]">
                                <div class="font-semibold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                                    <span>Pengeluaran Tercatat di Project</span>
                                    <span class="px-2 py-0.5 rounded-full bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 font-mono text-[11px]" x-text="projectExpenses.length + ' pos'"></span>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 text-[11.5px]">
                                    <label for="inv_filter_unbilled_only" class="inline-flex items-center gap-1.5 cursor-pointer text-slate-600 dark:text-slate-300">
                                        <input id="inv_filter_unbilled_only" type="checkbox" x-model="expenseFilterUnbilledOnly" class="rounded text-[#0284c7]">
                                        <span>Belum ditagih saja</span>
                                    </label>
                                    <button type="button" @click="toggleAllVisibleExpenses()" class="px-2.5 py-1 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 font-medium hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer">
                                        Pilih / Batal Semua
                                    </button>
                                    <button type="button" @click="importSelectedExpenses(true)" class="px-2.5 py-1 rounded-lg bg-[#0284c7] text-white font-semibold hover:bg-sky-700 cursor-pointer">
                                        Ganti Item (<span x-text="selectedExpenseUids.length"></span>)
                                    </button>
                                    <button type="button" @click="importSelectedExpenses(false)" class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700 cursor-pointer">
                                        + Tambahkan
                                    </button>
                                </div>
                            </div>

                            <div x-show="visibleExpenses.length === 0" class="py-4 text-[12px] text-slate-500 dark:text-slate-400 text-center">
                                Tidak ada pengeluaran yang cocok pada filter ini. Anda dapat menambahkan item secara manual di bawah.
                            </div>

                            <div x-show="visibleExpenses.length > 0" class="max-h-52 overflow-y-auto rounded-xl border border-black/[0.06] dark:border-white/10 bg-white dark:bg-[#1C1C1E] divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                                <template x-for="exp in visibleExpenses" :key="exp.uid">
                                    <label :for="'inv_exp_' + exp.uid" class="flex items-center justify-between gap-3 px-3 py-2 hover:bg-slate-50 dark:hover:bg-white/[0.03] cursor-pointer text-[12px]">
                                        <div class="flex items-start gap-2.5 min-w-0 flex-1">
                                            <input :id="'inv_exp_' + exp.uid" type="checkbox" :value="exp.uid" x-model="selectedExpenseUids" class="mt-0.5 rounded text-[#0284c7]">
                                            <div class="min-w-0">
                                                <div class="font-medium text-slate-800 dark:text-slate-100 truncate" x-text="exp.description"></div>
                                                <div class="flex flex-wrap items-center gap-1.5 mt-0.5 text-[11px]">
                                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300" x-text="exp.source_label"></span>
                                                    <span :class="exp.line_kind === 'REMBES' ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-sky-500/15 text-sky-700 dark:text-sky-300'" class="px-1.5 py-0.5 rounded font-semibold" x-text="exp.line_kind"></span>
                                                    <template x-if="exp.already_billed">
                                                        <span class="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-semibold" x-text="'Sudah ditagih: ' + exp.billed_invoice_no"></span>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="font-mono font-semibold text-slate-900 dark:text-white shrink-0 tabular-nums" x-text="'Rp ' + Number(exp.amount || 0).toLocaleString('id-ID')"></div>
                                    </label>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Grid Klien & Tanggal --}}
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                        <div class="sm:col-span-6">
                            <label for="inv_client_id" class="block text-[12px] font-semibold text-slate-700 dark:text-slate-200 mb-1">
                                Klien / Importir <span class="text-rose-500">*</span>
                            </label>
                            <select id="inv_client_id" name="client_id" x-model="clientId" required
                                    class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12.5px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                <option value="">-- Pilih Importir / Klien --</option>
                                @foreach($clients as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->npwp ?? 'Non-NPWP' }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label for="inv_tanggal" class="block text-[12px] font-semibold text-slate-700 dark:text-slate-200 mb-1">
                                Tanggal Terbit <span class="text-rose-500">*</span>
                            </label>
                            <input id="inv_tanggal" type="date" name="tanggal" required value="{{ $initialTanggal }}"
                                   class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12.5px] font-mono focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                        </div>
                        <div class="sm:col-span-3">
                            <label for="inv_jatuh_tempo" class="block text-[12px] font-semibold text-slate-700 dark:text-slate-200 mb-1">
                                Jatuh Tempo <span class="text-rose-500">*</span>
                            </label>
                            <input id="inv_jatuh_tempo" type="date" name="jatuh_tempo" required value="{{ $initialJatuhTempo }}"
                                   class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12.5px] font-mono focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                        </div>
                    </div>

                    {{-- Grid Pengaturan Internal & Lampiran --}}
                    <div class="pt-4 border-t border-black/[0.06] dark:border-white/[0.08] grid grid-cols-1 sm:grid-cols-12 gap-4 items-start">
                        <div class="sm:col-span-4">
                            <label for="inv_invoice_type" class="block text-[12px] font-semibold text-slate-700 dark:text-slate-200 mb-1">
                                Klasifikasi Invoice <span class="font-normal text-slate-400">(Internal)</span>
                            </label>
                            <select id="inv_invoice_type" name="invoice_type" x-model="invoiceType" @change="onInvoiceTypeChange()"
                                    class="w-full h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                <option value="GABUNGAN">Gabungan (Invoice Jasa + Debit Note Rembes)</option>
                                <option value="JASA">Invoice Jasa (PPN {{ $taxConfig['ppn_jasa_pct'] ?? 1.1 }}% + PPh)</option>
                                <option value="REMBES">Debit Note / Rembes (Tanpa PPN)</option>
                            </select>
                        </div>
                        <div class="sm:col-span-4">
                            <label for="inv_pph_type" class="block text-[12px] font-semibold text-slate-700 dark:text-slate-200 mb-1">
                                Potongan PPh <span class="font-normal text-slate-400">(Internal)</span>
                            </label>
                            <select id="inv_pph_type" name="pph_type" x-model="pphType"
                                    :disabled="invoiceType === 'REMBES'"
                                    :class="invoiceType === 'REMBES' ? 'opacity-60 cursor-not-allowed' : ''"
                                    class="w-full h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                <option value="NONE">Tanpa PPh (0%)</option>
                                <option value="PPH_23">PPh Pasal 23 ({{ $taxConfig['pph23_pct'] ?? 2.0 }}%)</option>
                                <option value="PPH_FINAL">PPh Final ({{ $taxConfig['pph_final_pct'] ?? 0.5 }}%)</option>
                            </select>
                        </div>
                        <div class="sm:col-span-4">
                            <label for="inv_proof_file" class="block text-[12px] font-semibold text-slate-700 dark:text-slate-200 mb-1">
                                Bukti Pengeluaran <span class="font-normal text-slate-400">(Opsional)</span>
                            </label>
                            <input id="inv_proof_file" type="file" name="proof_file" accept=".pdf,.jpg,.jpeg,.png"
                                   class="w-full text-[11.5px] py-1.5 text-slate-600 dark:text-slate-300 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-slate-100 dark:file:bg-white/10 file:text-slate-700 dark:file:text-slate-200 cursor-pointer">
                            @if($isEditing && !empty($editingInvoice->proof_file_path))
                                <div class="text-[11px] text-emerald-600 dark:text-emerald-400 mt-1 truncate">
                                    Lampiran tersimpan: {{ basename($editingInvoice->proof_file_path) }}
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </section>

            {{-- Section 2: Tabel Item Tagihan (1 Baris Rapi per Item) --}}
            <section class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
                <div class="px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2 min-w-0">
                        <h2 class="text-[14px] font-semibold text-slate-900 dark:text-white">Daftar Item Tagihan</h2>
                        <span class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-white/[0.06] text-[11px] font-mono text-slate-600 dark:text-slate-300 tabular-nums" x-text="items.length + ' item'"></span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if($masterCostItems->isNotEmpty())
                            <select x-model="selectedMasterId" @change="addMasterItem()" aria-label="Pilih komponen dari Master Biaya"
                                    class="h-8 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-800 dark:text-white text-[12px] font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                                <option value="">+ Dari Master Biaya...</option>
                                @foreach($masterCostItems as $mc)
                                    <option value="{{ $mc->id }}">{{ $mc->name }} (Rp {{ number_format($mc->default_price_idr ?? 0, 0, ',', '.') }})</option>
                                @endforeach
                            </select>
                        @endif
                        <button type="button"
                                @click="showHppCol = !showHppCol"
                                :class="showHppCol ? 'bg-slate-800 text-white dark:bg-white dark:text-slate-900 border-transparent' : 'bg-white dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 border-black/10 dark:border-white/15'"
                                class="h-8 px-2.5 rounded-xl border text-[11.5px] font-medium inline-flex items-center gap-1 cursor-pointer transition-colors">
                            <span>HPP</span>
                        </button>
                        <button type="button" @click="addEmptyItem()" class="btn-apple-tinted !h-8 !px-3 !text-[12px] cursor-pointer inline-flex items-center gap-1">
                            <i data-lucide="plus" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Tambah Baris</span>
                        </button>
                    </div>
                </div>

                <style>
                    .invoice-item-header-grid {
                        display: none;
                    }
                    .invoice-item-row-grid {
                        display: grid;
                        grid-template-columns: minmax(0, 1fr);
                        gap: 0.5rem;
                    }
                    @media (min-width: 768px) {
                        .invoice-item-header-grid {
                            display: grid;
                            grid-template-columns: minmax(0, 1fr) 72px 136px 100px 168px;
                            gap: 0.5rem;
                            align-items: center;
                        }
                        .invoice-item-row-grid {
                            grid-template-columns: minmax(0, 1fr) 72px 136px 100px 168px;
                            align-items: center;
                        }
                    }
                </style>

                {{-- Desktop Column Headers --}}
                <div class="invoice-item-header-grid px-4 py-2.5 bg-slate-50/80 dark:bg-white/[0.03] border-b border-black/[0.06] dark:border-white/[0.08] text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    <div class="min-w-0">Deskripsi Item</div>
                    <div class="text-right">Qty</div>
                    <div class="text-right">Harga</div>
                    <div>Jenis</div>
                    <div class="text-right">Subtotal</div>
                </div>

                <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08]">
                    <template x-for="(item, idx) in items" :key="item.uid">
                        <div class="px-4 py-3 hover:bg-slate-50/60 dark:hover:bg-white/[0.02] transition-colors space-y-2">
                            <input type="hidden" :name="'items[' + idx + '][cost_item_id]'" :value="item.cost_item_id">
                            <input type="hidden" :name="'items[' + idx + '][cost_bucket]'" :value="item.cost_bucket">
                            <template x-if="!showHppCol">
                                <input type="hidden" :name="'items[' + idx + '][hpp_idr]'" :value="item.hpp_idr">
                            </template>

                            <div class="invoice-item-row-grid">
                                {{-- Deskripsi --}}
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-5 text-center font-mono text-[11px] text-slate-400 shrink-0" x-text="idx + 1"></span>
                                    <div class="flex-1 min-w-0">
                                        <label :for="'inv_item_desc_' + item.uid" class="md:hidden block text-[11px] font-semibold text-slate-500 mb-0.5">Deskripsi Item</label>
                                        <input :id="'inv_item_desc_' + item.uid"
                                               type="text"
                                               :name="'items[' + idx + '][description]'"
                                               x-model="item.description"
                                               required
                                               placeholder="Contoh: Jasa Handling / Bea Masuk / Trucking"
                                               class="w-full h-9 px-2.5 rounded-lg border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12.5px] focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                                    </div>
                                </div>

                                {{-- Qty --}}
                                <div>
                                    <label :for="'inv_item_qty_' + item.uid" class="md:hidden block text-[11px] font-semibold text-slate-500 mb-0.5">Qty</label>
                                    <input :id="'inv_item_qty_' + item.uid"
                                           type="number"
                                           step="any"
                                           min="0.01"
                                           :name="'items[' + idx + '][qty]'"
                                           x-model.number="item.qty"
                                           aria-label="Qty"
                                           class="w-full h-9 px-2 rounded-lg border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] font-mono text-right tabular-nums focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                                </div>

                                {{-- Harga --}}
                                <div>
                                    <label :for="'inv_item_price_' + item.uid" class="md:hidden block text-[11px] font-semibold text-slate-500 mb-0.5">Harga (IDR)</label>
                                    <input :id="'inv_item_price_' + item.uid"
                                           type="number"
                                           step="any"
                                           min="0"
                                           :name="'items[' + idx + '][unit_price_idr]'"
                                           x-model.number="item.unit_price_idr"
                                           required
                                           aria-label="Harga (IDR)"
                                           class="w-full h-9 px-2.5 rounded-lg border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] font-mono text-right tabular-nums focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                                </div>

                                {{-- Jenis (Internal) --}}
                                <div>
                                    <label :for="'inv_item_kind_' + item.uid" class="md:hidden block text-[11px] font-semibold text-slate-500 mb-0.5">Jenis (Internal)</label>
                                    <select :id="'inv_item_kind_' + item.uid"
                                            :name="'items[' + idx + '][line_kind]'"
                                            x-model="item.line_kind"
                                            aria-label="Jenis Item Internal"
                                            class="w-full h-9 px-2 rounded-lg border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[11.5px] font-semibold focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                                        <option value="JASA">JASA</option>
                                        <option value="REMBES">REMBES</option>
                                    </select>
                                </div>

                                {{-- Subtotal + Hapus --}}
                                <div class="flex items-center justify-between md:justify-end gap-2 min-w-0">
                                    <span class="md:hidden text-[11px] text-slate-500">Subtotal:</span>
                                    <span class="font-mono text-[12.5px] font-semibold text-slate-900 dark:text-white tabular-nums truncate" x-text="'Rp ' + lineAmount(item).toLocaleString('id-ID')"></span>
                                    <button type="button"
                                            @click="removeItemRow(idx)"
                                            aria-label="Hapus baris item"
                                            title="Hapus Baris"
                                            class="w-8 h-8 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-500/10 flex items-center justify-center shrink-0 cursor-pointer transition-colors">
                                        <i data-lucide="trash-2" aria-hidden="true" class="w-3.5 h-3.5"></i>
                                    </button>
                                </div>
                            </div>

                            {{-- Optional HPP Inline Bar --}}
                            <div x-show="showHppCol" x-cloak class="pl-7 flex items-center gap-2 text-[11.5px]">
                                <label :for="'inv_item_hpp_' + item.uid" class="text-slate-500 dark:text-slate-400 font-medium shrink-0">HPP Item (IDR):</label>
                                <input :id="'inv_item_hpp_' + item.uid"
                                       type="number"
                                       step="any"
                                       min="0"
                                       :name="'items[' + idx + '][hpp_idr]'"
                                       x-model.number="item.hpp_idr"
                                       class="w-44 h-8 px-2.5 rounded-lg border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-[12px] tabular-nums focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                            </div>
                        </div>
                    </template>
                </div>

                <div class="px-5 py-3 bg-slate-50/50 dark:bg-white/[0.02] border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between text-[12px]">
                    <span class="text-slate-500 dark:text-slate-400">1 Proyek = 1 Nomor Invoice yang sama untuk cetak Invoice Jasa (PPN) dan Debit Note / Rembes (Tanpa PPN).</span>
                    <button type="button" @click="addEmptyItem()" class="font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline cursor-pointer shrink-0">
                        + Tambah Baris Baru
                    </button>
                </div>
            </section>

            {{-- Section 3: Catatan / Instruksi Pembayaran --}}
            <section class="bg-white dark:bg-[#1C1C1E] p-5 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-2">
                <label for="invoice-catatan" class="block text-[13px] font-semibold text-slate-900 dark:text-white">Catatan / Instruksi Pembayaran</label>
                <textarea id="invoice-catatan" name="catatan" rows="2"
                          placeholder="Contoh: Harap transfer ke Rekening BCA PT Agung Trans Solusindo..."
                          class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12.5px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none">{{ $initialCatatan }}</textarea>
            </section>
        </div>

        {{-- Right 4 Cols: Sticky Unified Summary & Draft/Issue Actions --}}
        <div class="lg:col-span-4 lg:sticky lg:top-20 lg:self-start">
            <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-4">
                <div class="flex items-center justify-between gap-2 pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <div>
                        <h2 class="text-[14px] font-semibold text-slate-900 dark:text-white">Ringkasan Tagihan</h2>
                        <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-0.5">Nilai tercetak untuk klien</p>
                    </div>
                    @if($isEditingDraft)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200">
                            <span class="w-1.5 h-1.5 rounded-full bg-slate-500"></span>
                            <span>DRAFT</span>
                        </span>
                    @elseif($isEditing)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-500/10 text-amber-700 dark:text-amber-300">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                            <span>{{ $editingInvoice->status ?: 'UNPAID' }}</span>
                        </span>
                    @else
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-medium bg-sky-500/10 text-[#0284c7] dark:text-[#38bdf8]">
                            Baru
                        </span>
                    @endif
                </div>

                {{-- Breakdown Klien --}}
                <div class="space-y-2.5 font-mono text-[12.5px]">
                    <div class="flex items-center justify-between text-slate-600 dark:text-slate-300">
                        <span class="font-sans">Subtotal Item (<span x-text="items.length"></span>):</span>
                        <span class="font-semibold text-slate-900 dark:text-white tabular-nums" x-text="'Rp ' + subtotal.toLocaleString('id-ID')"></span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600 dark:text-slate-300" x-show="invoiceType !== 'REMBES'">
                        <span class="font-sans">PPN (<span x-text="ppnRatePct"></span>%):</span>
                        <span class="font-semibold text-sky-600 dark:text-sky-400 tabular-nums" x-text="'Rp ' + ppn.toLocaleString('id-ID')"></span>
                    </div>
                    <div class="flex items-center justify-between text-amber-700 dark:text-amber-300 text-[12px]" x-show="invoiceType === 'REMBES'" x-cloak>
                        <span class="font-sans font-medium">Pajak (PPN):</span>
                        <span class="font-sans font-semibold">Tanpa PPN (Rembes)</span>
                    </div>
                    <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
                        <span class="font-sans text-[13px] font-semibold text-slate-900 dark:text-white">Total Tagihan (IDR)</span>
                        <span class="text-lg font-bold text-[#0284c7] dark:text-[#38bdf8] tabular-nums" x-text="'Rp ' + total.toLocaleString('id-ID')"></span>
                    </div>
                </div>

                {{-- Inset Pendataan Internal --}}
                <div class="rounded-xl bg-slate-50/80 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] p-3.5 space-y-2 text-[11.5px]">
                    <div class="font-semibold text-slate-700 dark:text-slate-200">Pendataan Internal (Tidak tercetak)</div>
                    <div class="space-y-1.5 font-mono">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-sans text-slate-500 dark:text-slate-400">Rembes / Talangan:</span>
                            <span class="font-semibold text-amber-600 dark:text-amber-400 tabular-nums" x-text="'Rp ' + rembesSubtotal.toLocaleString('id-ID')"></span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-sans text-slate-500 dark:text-slate-400">DPP Jasa:</span>
                            <span class="font-semibold text-slate-900 dark:text-white tabular-nums" x-text="'Rp ' + jasaSubtotal.toLocaleString('id-ID')"></span>
                        </div>
                        <template x-if="pph > 0">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-sans text-slate-500 dark:text-slate-400">Estimasi PPh:</span>
                                <span class="font-semibold text-purple-600 dark:text-purple-400 tabular-nums" x-text="'Rp ' + pph.toLocaleString('id-ID')"></span>
                            </div>
                        </template>
                        <template x-if="totalHpp > 0">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-sans text-slate-500 dark:text-slate-400">Total HPP Item:</span>
                                <span class="font-semibold text-slate-700 dark:text-slate-300 tabular-nums" x-text="'Rp ' + totalHpp.toLocaleString('id-ID')"></span>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Action Buttons --}}
                <div class="pt-2 border-t border-black/[0.06] dark:border-white/[0.08] flex flex-col gap-2">
                    <button type="submit" name="save_mode" value="issue" :disabled="!!selectedExistingInvoice" class="btn-apple-filled w-full justify-center !h-10 !text-[12.5px] cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                        <i data-lucide="check-circle" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                        <span>{{ $isEditingDraft ? 'Terbitkan Invoice' : ($isEditing ? 'Simpan Perubahan Invoice' : 'Terbitkan Invoice Klien') }}</span>
                    </button>
                    @if(!$isEditing || $isEditingDraft)
                        <button type="submit" name="save_mode" value="draft" :disabled="!!selectedExistingInvoice" class="btn-apple-tinted w-full justify-center !h-9 !text-[12px] cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                            <i data-lucide="save" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>{{ $isEditingDraft ? 'Simpan Perubahan Draft' : 'Simpan sebagai Draft' }}</span>
                        </button>
                    @endif
                    <div class="flex items-center gap-2">
                        @if($isEditing)
                            <a href="{{ route('finance.invoices.show', $editingInvoice->id) }}" class="btn-apple-gray flex-1 justify-center !h-9 !text-[12px]">
                                <span>Pratinjau</span>
                            </a>
                        @endif
                        <a href="{{ route('finance.invoices.index') }}" class="btn-apple-gray flex-1 justify-center !h-9 !text-[12px]">
                            <span>Batal</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </form>

</div>
@endsection
