@extends('layouts.app')

@section('title', 'Finance — Invoicing Klien & Talangan Pabean')

@section('content')
<script>
window.invoiceBuilderApp = function invoiceBuilderApp() {
    return {
        showCreateModal: @json(!empty($preselectedProjectId)),
        showSendMailModal: false,
        mailTarget: { id: '', no: '', client: '', email: '', total: '', previewUrl: '', sendUrl: '' },

        sourceMode: @json(!empty($preselectedProjectId) ? 'project' : 'project'),
        selectedShipmentId: @json($preselectedProjectId ?? ''),
        clientId: @json($preselectedProjectData['shipment']['client_id'] ?? ''),
        invoiceType: 'GABUNGAN',
        pphType: 'NONE',
        ppnRatePct: {{ (float) ($taxConfig['ppn_jasa_pct'] ?? 1.1) }},
        pph23RatePct: {{ (float) ($taxConfig['pph23_pct'] ?? 2.0) }},
        pphFinalRatePct: {{ (float) ($taxConfig['pph_final_pct'] ?? 0.5) }},

        shipmentsMap: {{ \Illuminate\Support\Js::from(collect($shipments)->keyBy('id')->map(fn ($s) => [
            'id' => $s->id,
            'project_no' => $s->project_no ?? $s->shipment_number,
            'client_id' => $s->client_id,
            'client_name' => $s->client?->name,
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

        items: [
            {
                uid: 'init_1',
                description: 'Jasa Pengurusan Kepabeanan (PPJK)',
                line_kind: 'JASA',
                cost_bucket: 'JASA_PPJK',
                qty: 1,
                unit_price_idr: 1500000,
                hpp_idr: 0,
                cost_item_id: ''
            }
        ],

        init() {
            if (this.selectedShipmentId && this.projectExpenses.length > 0) {
                this.selectedExpenseUids = this.projectExpenses
                    .filter(e => !e.already_billed)
                    .map(e => e.uid);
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
            }
        },

        async onProjectChange() {
            const sid = (this.selectedShipmentId || '').trim();
            this.projectError = '';
            if (!sid) {
                this.projectMeta = null;
                this.projectExpenses = [];
                this.selectedExpenseUids = [];
                return;
            }

            if (this.shipmentsMap[sid] && this.shipmentsMap[sid].client_id) {
                this.clientId = this.shipmentsMap[sid].client_id;
            }

            this.projectLoading = true;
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

        selectUnbilledExpenses() {
            this.selectedExpenseUids = this.projectExpenses
                .filter(e => !e.already_billed)
                .map(e => e.uid);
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

        get ppn() {
            if (this.invoiceType === 'REMBES') return 0;
            return Math.round(this.jasaSubtotal * (Number(this.ppnRatePct || 0) / 100));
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
        title="Invoice Penagihan Klien"
        subtitle="Rekapitulasi talangan pabean (reimbursable), biaya pelayaran, jasa freight forwarder / PPJK, dan PPN 1.1%."
        :breadcrumbs="[
            ['label' => 'Finance', 'url' => route('finance.index')],
            ['label' => 'Invoice Klien'],
        ]"
    >
        <x-slot name="actions">
            <x-contextual-email-trigger account-code="finance" linked-module="finance" linkable-type="App\Models\ClientInvoice" label="Email Center Finance" />
            <a href="{{ route('finance.deposits.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="wallet" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                <span>Deposit Klien</span>
            </a>
            <a href="{{ route('finance.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Pusat Keuangan</span>
            </a>
            @can('create', \App\Models\ClientInvoice::class)
            <button type="button" @click="showCreateModal = true" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                <span>Terbitkan Invoice</span>
            </button>
            @endcan
        </x-slot>
    </x-module-header>

    <!-- Apple HIG Bento Grid KPI Summary (Horizontal Snap Slider Mobile + Grid Desktop) -->
    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0 sm:gap-4">
        <!-- KPI 1: Total Invoice -->
        <div class="p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-[#0284c7]/30 transition-all">
            <div class="w-10 h-10 rounded-xl bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center shrink-0">
                <i data-lucide="file-text" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Invoice</div>
                <div class="text-xl font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $stats['total'] ?? $invoices->total() }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500">Seluruh berkas terbit</div>
            </div>
        </div>

        <!-- KPI 2: Lunas (Paid) -->
        <div class="p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-emerald-500/30 transition-all">
            <div class="w-10 h-10 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                <i data-lucide="check-circle-2" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Lunas (Paid)</div>
                <div class="text-xl font-bold text-emerald-600 dark:text-emerald-400 font-mono tabular-nums">{{ $stats['paid'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500">Pembayaran terverifikasi</div>
            </div>
        </div>

        <!-- KPI 3: Menunggu Pelunasan -->
        <div class="p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-amber-500/30 transition-all">
            <div class="w-10 h-10 rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                <i data-lucide="clock" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Menunggu Bayar</div>
                <div class="text-xl font-bold text-amber-600 dark:text-amber-400 font-mono tabular-nums">{{ $stats['unpaid'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500">Piutang belum tertagih</div>
            </div>
        </div>

        <!-- KPI 4: Total Nilai Tagihan -->
        <div class="p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-purple-500/30 transition-all">
            <div class="w-10 h-10 rounded-xl bg-purple-500/10 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                <i data-lucide="receipt" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Nilai Tagihan</div>
                <div class="text-base font-bold text-purple-600 dark:text-purple-400 font-mono tabular-nums truncate">Rp {{ number_format($stats['total_amount'] ?? 0, 0, ',', '.') }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500">Akumulasi seluruh invoice</div>
            </div>
        </div>
    </div>

    <!-- 2. ZONE 2: FILTER TOOLBAR -->
    <div class="bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] shadow-xs">
        <form action="{{ route('finance.invoices.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center text-xs">
            <div class="sm:col-span-5 relative">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                    <i data-lucide="search" class="w-4 h-4"></i>
                </div>
                <input type="text" 
                       name="search" 
                       value="{{ request('search') }}" 
                       placeholder="Cari Nomor Invoice, Nama Klien / Importir, No Project..." 
                       class="w-full pl-9 pr-3.5 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
            </div>

            <div class="sm:col-span-2">
                <select name="invoice_type" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">-- Semua Jenis --</option>
                    <option value="JASA" {{ request('invoice_type') === 'JASA' ? 'selected' : '' }}>JASA</option>
                    <option value="REMBES" {{ request('invoice_type') === 'REMBES' ? 'selected' : '' }}>REMBES</option>
                    <option value="GABUNGAN" {{ request('invoice_type') === 'GABUNGAN' ? 'selected' : '' }}>GABUNGAN</option>
                </select>
            </div>

            <div class="sm:col-span-2">
                <select name="status" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">-- Semua Status --</option>
                    <option value="UNPAID" {{ request('status') === 'UNPAID' ? 'selected' : '' }}>MENUNGGU BAYAR</option>
                    <option value="PARTIALLY_PAID" {{ request('status') === 'PARTIALLY_PAID' ? 'selected' : '' }}>CICILAN (PARSIAL)</option>
                    <option value="PAID" {{ request('status') === 'PAID' ? 'selected' : '' }}>LUNAS (PAID)</option>
                    <option value="VOID" {{ request('status') === 'VOID' ? 'selected' : '' }}>DIBATALKAN (VOID)</option>
                </select>
            </div>

            <div class="sm:col-span-3 flex items-center gap-2">
                <button type="submit" class="btn-apple-filled flex-1 py-2 text-xs">
                    Filter
                </button>
                <a href="{{ route('finance.invoices.index') }}" class="btn-apple-gray py-2 px-3.5 text-xs">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- 3. ZONE 3: DATA LEDGER TABLE -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] shadow-xs overflow-hidden text-xs">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.06] flex items-center justify-between">
            <span class="font-bold text-slate-900 dark:text-white text-sm">Daftar Tagihan Invoice Klien</span>
            <span class="px-2.5 py-1 rounded-lg bg-black/5 dark:bg-white/10 text-slate-600 dark:text-slate-400 font-mono text-[11px] font-bold tabular-nums">Total: {{ $invoices->total() }} invoice</span>
        </div>

        <div class="overflow-x-auto custom-scrollbar relative">
            <table class="w-full text-left border-separate border-spacing-0 min-w-max whitespace-nowrap">
                <thead class="bg-black/[0.02] dark:bg-white/[0.02] text-slate-500 dark:text-slate-400 font-semibold uppercase text-[10px] tracking-wider border-b border-black/[0.06] dark:border-white/[0.06]">
                    <tr>
                        <th class="py-3 px-4 cursor-pointer hover:text-slate-800 dark:hover:text-white transition-colors" @click="sortBy(0, 'string', $event)">
                            <div class="flex items-center gap-1">
                                <span>No. Invoice & Tanggal</span>
                                <i data-lucide="chevrons-up-down" class="w-3 h-3 opacity-40"></i>
                            </div>
                        </th>
                        <th class="py-3 px-4">Klien (Importir)</th>
                        <th class="py-3 px-4">Job Order & BL</th>
                        <th class="py-3 px-4 text-right cursor-pointer hover:text-slate-800 dark:hover:text-white transition-colors" @click="sortBy(3, 'number', $event)">
                            <div class="flex items-center justify-end gap-1">
                                <span>Talangan Pabean</span>
                                <i data-lucide="chevrons-up-down" class="w-3 h-3 opacity-40"></i>
                            </div>
                        </th>
                        <th class="py-3 px-4 text-right cursor-pointer hover:text-slate-800 dark:hover:text-white transition-colors" @click="sortBy(4, 'number', $event)">
                            <div class="flex items-center justify-end gap-1">
                                <span>Total Tagihan</span>
                                <i data-lucide="chevrons-up-down" class="w-3 h-3 opacity-40"></i>
                            </div>
                        </th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right sticky right-0 z-20 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-l border-black/[0.06] dark:border-white/[0.06] shadow-[-6px_0_12px_rgba(0,0,0,0.06)] table-freeze-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04]">
                    @forelse($invoices as $inv)
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3.5 px-4 font-mono" data-sort-value="{{ $inv->invoice_number ?? $inv->invoice_no }}">
                                <a href="{{ route('finance.invoices.show', $inv->id) }}" class="font-bold text-[#0284c7] hover:underline inline-flex items-center gap-1.5">
                                    <span>{{ $inv->invoice_number ?? $inv->invoice_no }}</span>
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase {{ ($inv->invoice_type ?? 'JASA') === 'REMBES' ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-sky-500/15 text-sky-700 dark:text-sky-300' }}">
                                        {{ $inv->invoice_type ?? 'JASA' }}
                                    </span>
                                </a>
                                <div class="text-[10px] text-slate-400 dark:text-slate-500 font-sans mt-0.5 tabular-nums">{{ $inv->invoice_date ? $inv->invoice_date->format('d/m/Y') : '-' }}</div>
                            </td>
                            <td class="py-3.5 px-4 font-semibold text-slate-800 dark:text-slate-200">
                                {{ $inv->client->name ?? '-' }}
                            </td>
                            <td class="py-3.5 px-4 font-mono text-slate-600 dark:text-slate-400">
                                {{ $inv->shipment->project_no ?? $inv->shipment->shipment_number ?? '-' }}
                            </td>
                            <td class="py-3.5 px-4 text-right font-mono font-semibold text-slate-700 dark:text-slate-300 tabular-nums" data-sort-value="{{ $inv->reimbursable_amount ?? $inv->talangan_pabean_idr ?? 0 }}">
                                Rp {{ number_format($inv->reimbursable_amount ?? $inv->talangan_pabean_idr ?? 0, 0, ',', '.') }}
                            </td>
                            <td class="py-3.5 px-4 text-right font-mono font-bold text-slate-900 dark:text-white tabular-nums" data-sort-value="{{ $inv->total_amount ?? $inv->total_tagihan_idr ?? 0 }}">
                                Rp {{ number_format($inv->sisa_tagihan_idr ?? $inv->total_amount ?? $inv->total_tagihan_idr ?? 0, 0, ',', '.') }}
                                @if(!empty($inv->deposit_deducted_idr) && $inv->deposit_deducted_idr > 0)
                                    <div class="text-[10px] text-emerald-600 dark:text-emerald-400 font-semibold font-sans mt-0.5">
                                        - Potong Deposit: Rp {{ number_format($inv->deposit_deducted_idr, 0, ',', '.') }}
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                @if($inv->status === 'PAID')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> LUNAS
                                    </span>
                                @elseif($inv->status === 'VOID')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 dark:bg-white/10 text-slate-500 dark:text-slate-400 border border-slate-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span> VOID
                                    </span>
                                @elseif($inv->status === 'PARTIALLY_PAID')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-400 border border-sky-200/80">
                                        <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span> PARSIAL
                                    </span>
                                @elseif($inv->jatuh_tempo && $inv->jatuh_tempo->isPast())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 border border-rose-200/80">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> JATUH TEMPO
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200/80">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> MENUNGGU
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right space-x-1.5 whitespace-nowrap sticky right-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-l border-black/[0.06] dark:border-white/[0.06] shadow-[-6px_0_12px_rgba(0,0,0,0.06)] table-freeze-right">
                                <a href="{{ route('finance.invoices.show', $inv->id) }}"
                                   class="btn-apple-gray text-[11px] px-2.5 py-1 inline-flex items-center gap-1">
                                    <span>Detail</span>
                                    <i data-lucide="chevron-right" class="w-3 h-3"></i>
                                </a>
                                <button type="button" 
                                        @click="showSendMailModal = true; mailTarget = { id: '{{ $inv->id }}', no: '{{ $inv->invoice_number ?? $inv->invoice_no }}', client: '{{ addslashes($inv->client?->name ?? '') }}', email: '{{ addslashes($inv->client?->email ?? '') }}', total: 'Rp {{ number_format($inv->total_tagihan ?? $inv->total_amount ?? 0, 0, ',', '.') }}', previewUrl: '{{ route('emails.preview.invoice', $inv->id) }}', sendUrl: '{{ route('finance.invoices.send-email', $inv->id) }}' }"
                                        class="btn-apple-gray text-[11px] px-2.5 py-1 inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-400 font-semibold"
                                        title="Kirim Email Tagihan Resmi (Divisi Finance)">
                                    <i data-lucide="send" class="w-3 h-3"></i>
                                    <span>Kirim Email</span>
                                </button>
                                <a href="{{ route('emails.preview.invoice', $inv->id) }}" target="_blank"
                                   class="btn-apple-gray text-[11px] px-2.5 py-1 inline-flex items-center gap-1 text-purple-600 dark:text-purple-400"
                                   title="Pratinjau Template Email Penagihan Invoice (Finance)">
                                    <i data-lucide="eye" class="w-3 h-3"></i>
                                    <span>Preview</span>
                                </a>
                                <a href="{{ route('pdf.invoice', $inv->id) }}" target="_blank"
                                   class="btn-apple-tinted text-[11px] px-2.5 py-1 inline-flex items-center gap-1">
                                    <i data-lucide="printer" class="w-3 h-3"></i>
                                    <span>PDF</span>
                                </a>
                                @if($inv->status !== 'PAID' && $inv->client && $inv->client->saldo_deposit_aktif > 0)
                                    <a href="{{ route('finance.deposits.index', ['client_id' => $inv->client_id]) }}"
                                       class="btn-apple-tinted text-[11px] px-2 py-1 inline-flex items-center gap-1 text-emerald-700 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200"
                                       title="Potong dari Deposit Klien (Saldo: Rp {{ number_format($inv->client->saldo_deposit_aktif, 0, ',', '.') }})">
                                        <i data-lucide="wallet" class="w-3 h-3 text-emerald-600"></i>
                                        <span>Potong Deposit</span>
                                    </a>
                                @endif
                                @if($inv->status !== 'PAID')
                                    <form action="{{ route('finance.invoices.pay', $inv->id) }}" method="POST" class="inline-block" onsubmit="return confirmSweetAlert(event, 'Tandai invoice {{ $inv->invoice_number ?? $inv->invoice_no }} sebagai lunas?', { isDanger: false, confirmText: 'Ya, Tandai Lunas', icon: 'question' })">
                                        @csrf
                                        <input type="hidden" name="payment_date" value="{{ now()->format('Y-m-d') }}">
                                        <input type="hidden" name="payment_method" value="Bank Transfer BCA">
                                        <button type="submit" class="btn-apple-filled text-[11px] px-2.5 py-1 cursor-pointer">
                                            Tandai Lunas
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400 dark:text-slate-500">
                                <div class="w-10 h-10 rounded-2xl bg-black/5 dark:bg-white/10 text-slate-400 mx-auto flex items-center justify-center text-lg mb-2">
                                    <i data-lucide="file-text" class="w-5 h-5"></i>
                                </div>
                                <div class="font-semibold text-slate-700 dark:text-slate-300 text-xs">Belum ada invoice penagihan klien yang diterbitkan</div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Invoice diterbitkan otomatis setelah dokumen pabean dan biaya operasional shipment tervalidasi.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.06] bg-black/[0.02] dark:bg-white/[0.02]">
            {{ $invoices->links() }}
        </div>
    </div>

    <!-- 3. MODAL: TERBITKAN INVOICE KLIEN (AR) MANUAL -->
    @can('create', \App\Models\ClientInvoice::class)
    <div x-show="showCreateModal" 
         class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         x-cloak>
        <div x-show="showCreateModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/60 dark:bg-black/80 backdrop-blur-md"
             @click="showCreateModal = false"
             aria-hidden="true"></div>

        <div x-show="showCreateModal"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-3xl border border-slate-200/90 dark:border-white/10 shadow-2xl w-full sm:max-w-[96vw] lg:max-w-4xl p-6 pb-24 sm:pb-6 text-xs max-h-[93vh] overflow-y-auto">
            
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto -mt-2 mb-4"></div>

            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-white/10 mb-4">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Terbitkan Invoice Penagihan Klien (AR)</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Ambil rincian dari pengeluaran Project atau buat daftar item invoice sendiri</p>
                </div>
                <button type="button" @click="showCreateModal = false" class="btn-apple-gray !p-2 rounded-full">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <!-- Mode Selector: Ambil dari Project vs Invoice Mandiri -->
            <div class="bg-black/[0.04] dark:bg-white/[0.05] p-1 rounded-2xl grid grid-cols-2 gap-1 mb-4">
                <button type="button"
                        @click="switchSourceMode('project')"
                        :class="sourceMode === 'project' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 font-medium'"
                        class="py-2 px-3 rounded-xl text-xs flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                    <i data-lucide="folder-kanban" class="w-3.5 h-3.5"></i>
                    <span>Ambil dari Project &amp; Pengeluaran</span>
                </button>
                <button type="button"
                        @click="switchSourceMode('standalone')"
                        :class="sourceMode === 'standalone' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 font-medium'"
                        class="py-2 px-3 rounded-xl text-xs flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                    <i data-lucide="file-plus-2" class="w-3.5 h-3.5"></i>
                    <span>Buat Invoice Mandiri (Custom Item)</span>
                </button>
            </div>

            <form action="{{ route('finance.invoices.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf

                <!-- Pemilihan Project jika mode project -->
                <div x-show="sourceMode === 'project'" class="p-3.5 rounded-2xl bg-sky-50/60 dark:bg-sky-950/20 border border-sky-200/80 dark:border-sky-800/40 space-y-3">
                    <div>
                        <label class="block font-bold text-slate-800 dark:text-white mb-1">Pilih Project / Shipment <span class="text-sky-600">(Otomatis memuat Klien &amp; Pengeluaran Project)</span></label>
                        <select name="shipment_id"
                                x-model="selectedShipmentId"
                                @change="onProjectChange()"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                            <option value="">-- Pilih Project / Nomor B/L --</option>
                            @foreach($shipments as $s)
                                <option value="{{ $s->id }}">{{ $s->project_no ?? $s->shipment_number }} — {{ $s->client?->name ?? 'Tanpa Klien' }} (B/L: {{ $s->nomor_bl_awb ?? '-' }})</option>
                            @endforeach
                        </select>
                    </div>

                    <template x-if="projectMeta && projectMeta.doc_review_blocked">
                        <div class="p-2.5 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300 text-[11px] font-medium" x-text="projectMeta.doc_review_message"></div>
                    </template>

                    <template x-if="projectLoading">
                        <div class="text-[11px] text-sky-700 dark:text-sky-300 font-semibold py-2">Memuat daftar pengeluaran dari project...</div>
                    </template>

                    <template x-if="projectError">
                        <div class="text-[11px] text-rose-600 dark:text-rose-400 font-semibold" x-text="projectError"></div>
                    </template>

                    <!-- Daftar Pengeluaran Project untuk Dipilih -->
                    <div x-show="!projectLoading && selectedShipmentId" class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="font-bold text-slate-800 dark:text-white text-[11px] flex items-center gap-2">
                                <span>Pengeluaran Tercatat di Project</span>
                                <span class="px-2 py-0.5 rounded-full bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 font-mono text-[10px]" x-text="projectExpenses.length + ' pos'"></span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-[11px]">
                                <label class="inline-flex items-center gap-1 cursor-pointer text-slate-600 dark:text-slate-300">
                                    <input type="checkbox" x-model="expenseFilterUnbilledOnly" class="rounded text-[#0284c7]">
                                    <span>Belum ditagih saja</span>
                                </label>
                                <button type="button" @click="toggleAllVisibleExpenses()" class="px-2 py-1 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 font-semibold hover:bg-slate-100 cursor-pointer">
                                    Pilih / Batal Semua
                                </button>
                                <button type="button" @click="importSelectedExpenses(true)" class="px-2.5 py-1 rounded-lg bg-[#0284c7] text-white font-semibold hover:bg-sky-700 cursor-pointer">
                                    Isi Daftar Item dari Terpilih (<span x-text="selectedExpenseUids.length"></span>)
                                </button>
                                <button type="button" @click="importSelectedExpenses(false)" class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700 cursor-pointer">
                                    + Gabungkan ke Daftar
                                </button>
                            </div>
                        </div>

                        <div x-show="visibleExpenses.length === 0" class="p-3 rounded-xl bg-white/80 dark:bg-white/5 text-[11px] text-slate-500 dark:text-slate-400 text-center">
                            Tidak ada pengeluaran yang cocok pada filter ini. Anda tetap dapat menambahkan item tagihan secara manual di bawah.
                        </div>

                        <div x-show="visibleExpenses.length > 0" class="max-h-48 overflow-y-auto rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#1C1C1E] divide-y divide-slate-100 dark:divide-white/5">
                            <template x-for="exp in visibleExpenses" :key="exp.uid">
                                <label class="flex items-center justify-between gap-2.5 p-2.5 hover:bg-slate-50 dark:hover:bg-white/[0.03] cursor-pointer">
                                    <div class="flex items-start gap-2 min-w-0 flex-1">
                                        <input type="checkbox" :value="exp.uid" x-model="selectedExpenseUids" class="mt-0.5 rounded text-[#0284c7]">
                                        <div class="min-w-0">
                                            <div class="font-semibold text-slate-800 dark:text-slate-100 truncate" x-text="exp.description"></div>
                                            <div class="flex flex-wrap items-center gap-1.5 mt-0.5 text-[10px]">
                                                <span class="px-1.5 py-0.2 rounded bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300 font-medium" x-text="exp.source_label"></span>
                                                <span :class="exp.line_kind === 'REMBES' ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-sky-500/15 text-sky-700 dark:text-sky-300'" class="px-1.5 py-0.2 rounded font-bold" x-text="exp.line_kind"></span>
                                                <template x-if="exp.already_billed">
                                                    <span class="px-1.5 py-0.2 rounded bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-semibold" x-text="'Sudah ditagih: ' + exp.billed_invoice_no"></span>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="font-mono font-bold text-slate-900 dark:text-white shrink-0 tabular-nums" x-text="'Rp ' + Number(exp.amount || 0).toLocaleString('id-ID')"></div>
                                </label>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Header Field Invoice -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Klien / Importir <span class="text-rose-500">*</span></label>
                        <select name="client_id" x-model="clientId" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                            <option value="">-- Pilih Importir / Klien --</option>
                            @foreach($clients as $c)
                                <option value="{{ $c->id }}">{{ $c->name }} (NPWP: {{ $c->npwp ?? '-' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Invoice <span class="text-rose-500">*</span></label>
                        <select name="invoice_type" x-model="invoiceType" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                            <option value="GABUNGAN">Invoice Gabungan (Jasa + Rembes)</option>
                            <option value="JASA">Invoice Jasa (HPP + PPN {{ $taxConfig['ppn_jasa_pct'] ?? 1.1 }}% + PPh)</option>
                            <option value="REMBES">Invoice Rembes (Cost-to-Cost Bebas PPN)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Potongan PPh (Setting Pajak)</label>
                        <select name="pph_type" x-model="pphType" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                            <option value="NONE">Tanpa PPh (0%)</option>
                            <option value="PPH_23">PPh Pasal 23 ({{ $taxConfig['pph23_pct'] ?? 2.0 }}%)</option>
                            <option value="PPH_FINAL">PPh Final ({{ $taxConfig['pph_final_pct'] ?? 0.5 }}%)</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Terbit <span class="text-rose-500">*</span></label>
                        <input type="date" name="tanggal" required value="{{ now()->format('Y-m-d') }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jatuh Tempo (Due Date) <span class="text-rose-500">*</span></label>
                        <input type="date" name="jatuh_tempo" required value="{{ now()->addDays(14)->format('Y-m-d') }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Bukti Pengeluaran (Opsional)</label>
                        <input type="file" name="proof_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] py-1.5">
                    </div>
                </div>

                <!-- Builder Daftar Item Tagihan Dinamis -->
                <div class="pt-3 border-t border-slate-100 dark:border-white/10 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="block font-bold text-slate-900 dark:text-white">Daftar Item Tagihan Invoice</span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400">Tambahkan item sendiri, pilih dari Master Biaya, atau impor dari Pengeluaran Project di atas.</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            @if($masterCostItems->isNotEmpty())
                                <select x-model="selectedMasterId" @change="addMasterItem()" class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-[11px] font-semibold">
                                    <option value="">+ Dari Master Biaya...</option>
                                    @foreach($masterCostItems as $mc)
                                        <option value="{{ $mc->id }}">{{ $mc->name }} (Rp {{ number_format($mc->default_price_idr ?? 0, 0, ',', '.') }})</option>
                                    @endforeach
                                </select>
                            @endif
                            <button type="button" @click="addEmptyItem()" class="btn-apple-tinted !h-8 !px-3 text-[11px] cursor-pointer inline-flex items-center gap-1">
                                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                                <span>Tambah Item Manual</span>
                            </button>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <template x-for="(item, idx) in items" :key="item.uid">
                            <div class="p-3 rounded-2xl bg-slate-50/80 dark:bg-white/[0.03] border border-slate-200/80 dark:border-white/10 grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                                <input type="hidden" :name="'items[' + idx + '][cost_item_id]'" :value="item.cost_item_id">
                                <input type="hidden" :name="'items[' + idx + '][cost_bucket]'" :value="item.cost_bucket">
                                <div class="sm:col-span-5">
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-0.5">Deskripsi Item *</label>
                                    <input type="text" :name="'items[' + idx + '][description]'" x-model="item.description" required placeholder="Contoh: Jasa PPJK / Talangan Bea Masuk / Trucking" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-0.5">Kategori</label>
                                    <select :name="'items[' + idx + '][line_kind]'" x-model="item.line_kind" class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs font-semibold">
                                        <option value="JASA">JASA (PPN)</option>
                                        <option value="REMBES">REMBES (Non-PPN)</option>
                                    </select>
                                </div>
                                <div class="sm:col-span-1">
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-0.5">Qty</label>
                                    <input type="number" step="0.01" min="0.01" :name="'items[' + idx + '][qty]'" x-model.number="item.qty" class="w-full px-2 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs font-mono">
                                </div>
                                <div class="sm:col-span-3">
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-0.5">Harga Satuan (IDR) *</label>
                                    <input type="number" step="any" min="0" :name="'items[' + idx + '][unit_price_idr]'" x-model.number="item.unit_price_idr" required class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs font-mono">
                                </div>
                                <div class="sm:col-span-1 flex items-center justify-between sm:justify-end gap-1">
                                    <input type="hidden" :name="'items[' + idx + '][hpp_idr]'" :value="item.hpp_idr || 0">
                                    <button type="button" @click="removeItemRow(idx)" class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-500/10 cursor-pointer" title="Hapus Baris">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Bento Realtime Calculation Summary Box -->
                <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-white/[0.04] border border-slate-200/80 dark:border-white/10 space-y-1.5 font-mono">
                    <div class="flex items-center justify-between text-slate-600 dark:text-slate-400 text-[11px]">
                        <span class="font-sans">Subtotal Rembes / Talangan (Bebas PPN):</span>
                        <span class="font-semibold text-amber-600 dark:text-amber-400" x-text="'Rp ' + rembesSubtotal.toLocaleString('id-ID')"></span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600 dark:text-slate-400 text-[11px]">
                        <span class="font-sans">Subtotal Jasa (DPP PPN/PPh):</span>
                        <span class="font-semibold text-slate-900 dark:text-white" x-text="'Rp ' + jasaSubtotal.toLocaleString('id-ID')"></span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600 dark:text-slate-400 text-[11px]">
                        <span class="font-sans">
                            PPN Jasa (<span x-text="invoiceType === 'REMBES' ? '0' : ppnRatePct"></span>% PMK 71/2022):
                        </span>
                        <span class="font-semibold text-sky-600 dark:text-sky-400" x-text="'Rp ' + ppn.toLocaleString('id-ID')"></span>
                    </div>
                    <template x-if="pph > 0">
                        <div class="flex items-center justify-between text-slate-600 dark:text-slate-400 text-[11px]">
                            <span class="font-sans">Estimasi Potongan PPh:</span>
                            <span class="font-semibold text-purple-600 dark:text-purple-400" x-text="'Rp ' + pph.toLocaleString('id-ID')"></span>
                        </div>
                    </template>
                    <div class="pt-1.5 border-t border-slate-200 dark:border-white/10 flex items-center justify-between text-xs font-bold">
                        <span class="font-sans text-slate-900 dark:text-white">Total Tagihan Invoice (AR):</span>
                        <span class="text-base text-[#0284c7]" x-text="'Rp ' + total.toLocaleString('id-ID')"></span>
                    </div>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan / Instruksi Pembayaran</label>
                    <textarea name="catatan" rows="2" placeholder="Contoh: Harap transfer ke Rekening BCA PT Agung Trans..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none"></textarea>
                </div>

                <div class="pt-3 border-t border-slate-100 dark:border-white/10 flex items-center justify-end space-x-2">
                    <button type="button" @click="showCreateModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span>Terbitkan Invoice Klien</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endcan

    <!-- Modal Kirim Email Tagihan Invoice P19 (Divisi Finance) -->
    <div x-show="showSendMailModal" 
         class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         x-cloak>
        <div x-show="showSendMailModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/60 dark:bg-black/80 backdrop-blur-md"
             @click="showSendMailModal = false"
             aria-hidden="true"></div>

        <div x-show="showSendMailModal"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-slate-200/90 dark:border-white/10 shadow-2xl sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto w-full p-5 sm:p-6 pb-24 sm:pb-6 text-xs space-y-4">
            
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto -mt-2 mb-3"></div>

            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-white/10">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-emerald-500/15 text-emerald-700 flex items-center justify-center font-bold">
                        <i data-lucide="receipt" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Kirim Tagihan Invoice Klien Resmi</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Dikirim atas nama resmi Divisi Finance &amp; Billing</p>
                    </div>
                </div>
                <button type="button" @click="showSendMailModal = false" class="btn-apple-gray !p-1.5 rounded-full">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <!-- Identitas Pengirim Resmi Divisi Finance -->
            <div class="p-3 rounded-2xl bg-emerald-50/50 dark:bg-emerald-950/20 border border-emerald-200/80 dark:border-emerald-900/40 text-[11px] space-y-1">
                <div class="flex items-center justify-between">
                    <span class="font-semibold text-emerald-900 dark:text-emerald-300 flex items-center gap-1.5">
                        <i data-lucide="badge-check" class="w-3.5 h-3.5 text-emerald-600"></i>
                        <span>Divisi Pengirim: <strong>Finance &amp; Penagihan</strong></span>
                    </span>
                    <span class="px-2 py-0.5 rounded-md font-mono text-[10px] font-bold bg-emerald-200/80 dark:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200">
                        {{ \App\Models\SystemSetting::get('email_finance_from_address', 'finance@genie-logistics.id') }}
                    </span>
                </div>
                <div class="text-slate-600 dark:text-slate-300">
                    Nama Pengirim: <strong>{{ \App\Models\SystemSetting::get('email_finance_from_name', 'GENIE Finance & Penagihan') }}</strong> &bull; Reply-To: <span class="font-mono">{{ \App\Models\SystemSetting::get('email_finance_reply_to', 'finance@genie-logistics.id') }}</span>
                </div>
            </div>

            <form :action="mailTarget.sendUrl" method="POST" class="space-y-3.5">
                @csrf
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Invoice</label>
                        <input type="text" :value="mailTarget.no" readonly class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10 text-slate-700 dark:text-slate-200 text-xs font-mono font-bold cursor-not-allowed">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Total Nominal</label>
                        <input type="text" :value="mailTarget.total" readonly class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10 text-emerald-700 dark:text-emerald-400 text-xs font-bold font-mono cursor-not-allowed">
                    </div>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Finance Klien Penerima <span class="text-rose-500">*</span></label>
                    <input type="email" name="recipient_email" x-model="mailTarget.email" required placeholder="finance@klien.com" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    <p class="text-[10px] text-slate-400 mt-1">Dapat disesuaikan ke alamat email departemen AP (Accounts Payable) klien.</p>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Tagihan / Batas Jatuh Tempo (Opsional)</label>
                    <textarea name="custom_notes" rows="3" placeholder="Informasi tambahan mengenai termin pembayaran atau instruksi transfer..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none"></textarea>
                </div>

                <!-- Info Rekening Bank Otomatis Disertakan -->
                <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/80 dark:border-white/10 space-y-1 text-[11px] text-slate-600 dark:text-slate-300">
                    <div class="flex items-center justify-between font-semibold">
                        <span class="flex items-center gap-1.5 text-slate-800 dark:text-white">
                            <i data-lucide="landmark" class="w-3.5 h-3.5 text-sky-600"></i>
                            <span>Rekening Tujuan Transfer Resmi Terlampir</span>
                        </span>
                        <a :href="mailTarget.previewUrl" target="_blank" class="text-purple-600 dark:text-purple-400 hover:underline font-semibold flex items-center gap-1">
                            <span>Preview Format Email</span>
                            <i data-lucide="external-link" class="w-3 h-3"></i>
                        </a>
                    </div>
                    <div class="text-[10px] text-slate-500 dark:text-slate-400 font-mono">
                        {{ \Illuminate\Support\Str::limit(\App\Models\SystemSetting::get('email_finance_bank_info', 'Bank Mandiri: 141-00-9876543-2 a/n PT GENIE LOGISTIK INDONESIA'), 90) }}
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 dark:border-white/10 flex items-center justify-end space-x-2">
                    <button type="button" @click="showSendMailModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled !bg-emerald-600 hover:!bg-emerald-700 inline-flex items-center gap-1.5 text-white">
                        <i data-lucide="send" class="w-3.5 h-3.5"></i>
                        <span>Kirim Tagihan Invoice Sekarang</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
