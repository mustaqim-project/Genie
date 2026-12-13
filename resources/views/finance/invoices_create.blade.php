@extends('layouts.app')

@section('title', 'Buat Invoice Penagihan Klien')

@section('content')
<script>
window.invoiceBuilderApp = function invoiceBuilderApp() {
    return {
        sourceMode: 'project',
        selectedShipmentId: @json($preselectedProjectId ?? old('shipment_id', '')),
        clientId: @json($preselectedProjectData['shipment']['client_id'] ?? old('client_id', '')),
        invoiceType: @json(old('invoice_type', 'GABUNGAN')),
        pphType: @json(old('pph_type', 'NONE')),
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
            'default_unit' => $m->default_unit ?? '',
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
                unit: 'Shipment',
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
                    unit: exp.unit || 'Shipment',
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
                unit: '',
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
                unit: found.default_unit || '',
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
        title="Buat Invoice Penagihan Klien"
        subtitle="Susun rincian item, qty, dan satuan tagihan dari pengeluaran proyek maupun item mandiri."
        :breadcrumbs="[
            ['label' => 'Finance', 'url' => route('finance.index')],
            ['label' => 'Invoice Klien', 'url' => route('finance.invoices.index')],
            ['label' => 'Buat Invoice'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('finance.invoices.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Kembali ke Daftar Invoice</span>
            </a>
        </x-slot>
    </x-module-header>

    @if($errors->any())
        <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/60 text-xs text-rose-700 dark:text-rose-300 space-y-1">
            <div class="font-semibold flex items-center gap-1.5">
                <i data-lucide="alert-circle" class="w-4 h-4 shrink-0"></i>
                <span>Mohon periksa kembali isian invoice berikut:</span>
            </div>
            <ul class="list-disc pl-5 space-y-0.5 text-[11px]">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('finance.invoices.store') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 lg:grid-cols-12 gap-6 text-xs">
        @csrf

        <!-- Left 8 Cols: Builder & Form -->
        <div class="lg:col-span-8 space-y-6">

            <!-- Section 1: Sumber Invoice -->
            <div class="bg-white dark:bg-[#1C1C1E] p-5 sm:p-6 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-4">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Sumber Tagihan Invoice</h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Tautkan ke proyek pengiriman untuk mengimpor biaya project atau buat invoice mandiri.</p>
                </div>

                <!-- Mode Selector -->
                <div class="bg-black/[0.04] dark:bg-white/[0.05] p-1 rounded-2xl grid grid-cols-1 sm:grid-cols-2 gap-1">
                    <button type="button"
                            @click="switchSourceMode('project')"
                            :class="sourceMode === 'project' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#38bdf8] font-bold' : 'text-slate-600 dark:text-slate-400 font-medium'"
                            class="min-h-[44px] sm:min-h-0 py-2 px-3 rounded-xl text-xs flex items-center justify-center gap-1.5 transition-colors cursor-pointer">
                        <i data-lucide="folder-kanban" class="w-3.5 h-3.5"></i>
                        <span>Ambil dari Project &amp; Pengeluaran</span>
                    </button>
                    <button type="button"
                            @click="switchSourceMode('standalone')"
                            :class="sourceMode === 'standalone' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#38bdf8] font-bold' : 'text-slate-600 dark:text-slate-400 font-medium'"
                            class="min-h-[44px] sm:min-h-0 py-2 px-3 rounded-xl text-xs flex items-center justify-center gap-1.5 transition-colors cursor-pointer">
                        <i data-lucide="file-plus-2" class="w-3.5 h-3.5"></i>
                        <span>Buat Invoice Mandiri (Custom Item)</span>
                    </button>
                </div>

                <!-- Pemilihan Project jika mode project -->
                <div x-show="sourceMode === 'project'" class="pt-4 border-t border-black/[0.06] dark:border-white/[0.08] space-y-3">
                    <div>
                        <label for="inv_shipment_id" class="block font-bold text-slate-800 dark:text-white mb-1">Pilih Project / Shipment <span class="font-medium text-sky-700 dark:text-sky-400">(Otomatis memuat Klien &amp; Pengeluaran Project)</span></label>
                        <select id="inv_shipment_id" name="shipment_id"
                                x-model="selectedShipmentId"
                                @change="onProjectChange()"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                            <option value="">-- Pilih Project / Nomor B/L --</option>
                            @foreach($shipments as $s)
                                <option value="{{ $s->id }}">{{ $s->project_no ?? $s->shipment_number }} - {{ $s->client?->name ?? 'Tanpa Klien' }} (B/L: {{ $s->nomor_bl_awb ?? '-' }})</option>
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
                    <div x-show="!projectLoading && selectedShipmentId" class="space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="font-bold text-slate-800 dark:text-white text-[11px] flex items-center gap-2">
                                <span>Pengeluaran Tercatat di Project</span>
                                <span class="px-2 py-0.5 rounded-full bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 font-mono text-[11px]" x-text="projectExpenses.length + ' pos'"></span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-[11px]">
                                <label for="inv_filter_unbilled_only" class="inline-flex items-center gap-1 cursor-pointer text-slate-600 dark:text-slate-300">
                                    <input id="inv_filter_unbilled_only" type="checkbox" x-model="expenseFilterUnbilledOnly" class="rounded text-[#0284c7]">
                                    <span>Belum ditagih saja</span>
                                </label>
                                <button type="button" @click="toggleAllVisibleExpenses()" class="px-2 py-1 rounded-lg bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/10 font-semibold hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer">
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

                        <div x-show="visibleExpenses.length > 0" class="max-h-56 overflow-y-auto rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#1C1C1E] divide-y divide-slate-100 dark:divide-white/5">
                            <template x-for="exp in visibleExpenses" :key="exp.uid">
                                <label :for="'inv_exp_' + exp.uid" class="flex items-center justify-between gap-2.5 p-2.5 hover:bg-slate-50 dark:hover:bg-white/[0.03] cursor-pointer">
                                    <div class="flex items-start gap-2 min-w-0 flex-1">
                                        <input :id="'inv_exp_' + exp.uid" type="checkbox" :value="exp.uid" x-model="selectedExpenseUids" class="mt-0.5 rounded text-[#0284c7]">
                                        <div class="min-w-0">
                                            <div class="font-semibold text-slate-800 dark:text-slate-100 truncate" x-text="exp.description"></div>
                                            <div class="flex flex-wrap items-center gap-1.5 mt-0.5 text-[11px]">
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
            </div>

            <!-- Section 2: Informasi Invoice & Pengaturan Pendataan Internal -->
            <div class="bg-white dark:bg-[#1C1C1E] p-5 sm:p-6 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-5">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Informasi Invoice &amp; Klien</h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Data penerima tagihan, tanggal penerbitan, serta batas jatuh tempo pembayaran.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label for="inv_client_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Klien / Importir <span class="text-rose-500">*</span></label>
                        <select id="inv_client_id" name="client_id" x-model="clientId" required class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                            <option value="">-- Pilih Importir / Klien --</option>
                            @foreach($clients as $c)
                                <option value="{{ $c->id }}">{{ $c->name }} (NPWP: {{ $c->npwp ?? '-' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="inv_tanggal" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Terbit <span class="text-rose-500">*</span></label>
                        <input id="inv_tanggal" type="date" name="tanggal" required value="{{ old('tanggal', now()->format('Y-m-d')) }}" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                    <div>
                        <label for="inv_jatuh_tempo" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jatuh Tempo (Due Date) <span class="text-rose-500">*</span></label>
                        <input id="inv_jatuh_tempo" type="date" name="jatuh_tempo" required value="{{ old('jatuh_tempo', now()->addDays(14)->format('Y-m-d')) }}" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="inv_proof_file" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Bukti Pengeluaran (Opsional)</label>
                        <input id="inv_proof_file" type="file" name="proof_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] py-1.5 text-slate-600 dark:text-slate-300">
                    </div>
                </div>

                <!-- Sub-section: Pengaturan Pendataan & Pajak (Internal) -->
                <div class="pt-4 border-t border-black/[0.06] dark:border-white/10 space-y-3">
                    <div>
                        <h3 class="text-xs font-bold text-slate-800 dark:text-slate-200">Pengaturan Pendataan &amp; Pajak (Internal)</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Hanya untuk keperluan klasifikasi pembukuan internal &amp; perhitungan pajak, tidak ditampilkan pada invoice klien.</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="inv_invoice_type" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Klasifikasi Invoice (Internal)</label>
                            <select id="inv_invoice_type" name="invoice_type" x-model="invoiceType" class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                <option value="GABUNGAN">Invoice Gabungan (Jasa + Rembes)</option>
                                <option value="JASA">Invoice Jasa (HPP + PPN {{ $taxConfig['ppn_jasa_pct'] ?? 1.1 }}% + PPh)</option>
                                <option value="REMBES">Invoice Rembes (Cost-to-Cost Bebas PPN)</option>
                            </select>
                        </div>
                        <div>
                            <label for="inv_pph_type" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Potongan PPh (Setting Pajak)</label>
                            <select id="inv_pph_type" name="pph_type" x-model="pphType" class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                <option value="NONE">Tanpa PPh (0%)</option>
                                <option value="PPH_23">PPh Pasal 23 ({{ $taxConfig['pph23_pct'] ?? 2.0 }}%)</option>
                                <option value="PPH_FINAL">PPh Final ({{ $taxConfig['pph_final_pct'] ?? 0.5 }}%)</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 3: Builder Daftar Item Tagihan Dinamis -->
            <div class="bg-white dark:bg-[#1C1C1E] p-5 sm:p-6 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Daftar Item Tagihan Invoice</h2>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Tambahkan item, qty, dan satuan (Jasa/Rembes hanya untuk pendataan internal &amp; pajak, tidak tampil di invoice).</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if($masterCostItems->isNotEmpty())
                            <select x-model="selectedMasterId" @change="addMasterItem()" aria-label="Pilih komponen dari Master Biaya" class="px-3 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-[11px] font-semibold">
                                <option value="">+ Dari Master Biaya...</option>
                                @foreach($masterCostItems as $mc)
                                    <option value="{{ $mc->id }}">{{ $mc->name }} (Rp {{ number_format($mc->default_price_idr ?? 0, 0, ',', '.') }})</option>
                                @endforeach
                            </select>
                        @endif
                        <button type="button" @click="addEmptyItem()" class="btn-apple-tinted !h-9 sm:!h-8 !px-3 text-[11px] cursor-pointer inline-flex items-center gap-1">
                            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                            <span>Tambah Item Manual</span>
                        </button>
                    </div>
                </div>

                <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08] border border-black/[0.06] dark:border-white/[0.08] rounded-2xl overflow-hidden">
                    <template x-for="(item, idx) in items" :key="item.uid">
                        <div class="p-3.5 sm:p-4 bg-white dark:bg-[#1C1C1E] space-y-3">
                            <input type="hidden" :name="'items[' + idx + '][cost_item_id]'" :value="item.cost_item_id">
                            <input type="hidden" :name="'items[' + idx + '][cost_bucket]'" :value="item.cost_bucket">

                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                                <div class="sm:col-span-5">
                                    <label :for="'inv_item_desc_' + item.uid" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Deskripsi Item <span class="text-rose-500">*</span></label>
                                    <input :id="'inv_item_desc_' + item.uid" type="text" :name="'items[' + idx + '][description]'" x-model="item.description" required placeholder="Contoh: Jasa Handling / Bea Masuk / Trucking" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] dark:text-white text-xs">
                                </div>
                                <div class="sm:col-span-2">
                                    <label :for="'inv_item_qty_' + item.uid" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Qty</label>
                                    <input :id="'inv_item_qty_' + item.uid" type="number" step="any" min="0.01" :name="'items[' + idx + '][qty]'" x-model.number="item.qty" class="w-full px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] dark:text-white text-xs font-mono tabular-nums">
                                </div>
                                <div class="sm:col-span-2">
                                    <label :for="'inv_item_unit_' + item.uid" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Satuan</label>
                                    <input :id="'inv_item_unit_' + item.uid" type="text" :name="'items[' + idx + '][unit]'" x-model="item.unit" list="invoice-unit-options" maxlength="30" placeholder="Shipment" class="w-full px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] dark:text-white text-xs">
                                </div>
                                <div class="sm:col-span-3">
                                    <label :for="'inv_item_price_' + item.uid" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Harga Satuan (IDR) <span class="text-rose-500">*</span></label>
                                    <input :id="'inv_item_price_' + item.uid" type="number" step="any" min="0" :name="'items[' + idx + '][unit_price_idr]'" x-model.number="item.unit_price_idr" required class="w-full px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] dark:text-white text-xs font-mono tabular-nums">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center pt-2 border-t border-black/[0.05] dark:border-white/[0.06]">
                                <div class="sm:col-span-4">
                                    <label :for="'inv_item_kind_' + item.uid" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-0.5">Pendataan (Internal)</label>
                                    <select :id="'inv_item_kind_' + item.uid" :name="'items[' + idx + '][line_kind]'" x-model="item.line_kind" class="w-full px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] dark:text-white text-xs font-semibold">
                                        <option value="JASA">JASA (Kena PPN)</option>
                                        <option value="REMBES">REMBES (Non-PPN)</option>
                                    </select>
                                </div>
                                <div class="sm:col-span-4">
                                    <label :for="'inv_item_hpp_' + item.uid" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-0.5">HPP Item (IDR Opsional)</label>
                                    <input :id="'inv_item_hpp_' + item.uid" type="number" step="any" min="0" :name="'items[' + idx + '][hpp_idr]'" x-model.number="item.hpp_idr" class="w-full px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] dark:text-white text-xs font-mono tabular-nums">
                                </div>
                                <div class="sm:col-span-3 text-left sm:text-right">
                                    <span class="block text-[11px] text-slate-500 dark:text-slate-400">Subtotal Baris</span>
                                    <span class="font-mono font-bold text-slate-900 dark:text-white tabular-nums" x-text="'Rp ' + lineAmount(item).toLocaleString('id-ID')"></span>
                                </div>
                                <div class="sm:col-span-1 flex justify-end">
                                    <button type="button" @click="removeItemRow(idx)" aria-label="Hapus baris item" class="min-h-[44px] min-w-[44px] sm:min-h-0 sm:min-w-0 p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 flex items-center justify-center cursor-pointer" title="Hapus Baris">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Section 4: Catatan / Instruksi Pembayaran -->
            <div class="bg-white dark:bg-[#1C1C1E] p-5 sm:p-6 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-2">
                <label for="invoice-catatan" class="block text-sm font-bold text-slate-900 dark:text-white">Catatan / Instruksi Pembayaran</label>
                <textarea id="invoice-catatan" name="catatan" rows="3" placeholder="Contoh: Harap transfer ke Rekening BCA PT Agung Trans Solusindo..." class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">{{ old('catatan') }}</textarea>
            </div>

        </div>

        <!-- Right 4 Cols: Sticky Summary & Actions -->
        <div class="lg:col-span-4 space-y-6 lg:sticky lg:top-20 lg:self-start">

            <!-- Ringkasan Tagihan Invoice (Klien) -->
            <div class="bg-white dark:bg-[#1C1C1E] p-5 sm:p-6 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-4">
                <div class="pb-3 border-b border-black/[0.06] dark:border-white/10">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Ringkasan Tagihan Invoice</h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Total nilai tagihan yang tercetak untuk klien</p>
                </div>

                <div class="space-y-2.5 font-mono text-xs">
                    <div class="flex items-center justify-between text-slate-600 dark:text-slate-300">
                        <span class="font-sans">Subtotal Item (<span x-text="items.length"></span>):</span>
                        <span class="font-semibold text-slate-900 dark:text-white tabular-nums" x-text="'Rp ' + subtotal.toLocaleString('id-ID')"></span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600 dark:text-slate-300">
                        <span class="font-sans">PPN (<span x-text="invoiceType === 'REMBES' ? '0' : ppnRatePct"></span>%):</span>
                        <span class="font-semibold text-sky-600 dark:text-sky-400 tabular-nums" x-text="'Rp ' + ppn.toLocaleString('id-ID')"></span>
                    </div>
                    <div class="pt-3 border-t border-black/[0.06] dark:border-white/10 flex items-center justify-between">
                        <span class="font-sans text-xs font-bold text-slate-900 dark:text-white">Total Tagihan (IDR):</span>
                        <span class="text-lg font-bold text-[#0284c7] dark:text-[#38bdf8] tabular-nums" x-text="'Rp ' + total.toLocaleString('id-ID')"></span>
                    </div>
                </div>

                <div class="pt-3 border-t border-black/[0.06] dark:border-white/10 flex flex-col gap-2.5">
                    <button type="submit" class="btn-apple-filled w-full justify-center !h-10 !text-xs">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span>Terbitkan Invoice Klien</span>
                    </button>
                    <a href="{{ route('finance.invoices.index') }}" class="btn-apple-gray w-full justify-center !h-9 !text-xs">
                        <span>Batal</span>
                    </a>
                </div>
            </div>

            <!-- Ringkasan Pendataan Internal (Akuntansi & Pajak) -->
            <div class="bg-slate-50 dark:bg-[#1C1C1E] p-5 rounded-2xl border border-dashed border-black/15 dark:border-white/15 space-y-3">
                <div class="pb-2 border-b border-slate-200 dark:border-white/10">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white">Ringkasan Pendataan Internal</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Tidak tampil pada invoice cetak klien</p>
                </div>
                <div class="space-y-2 font-mono text-[11px]">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-sans text-slate-500 dark:text-slate-400">Subtotal Rembes / Talangan:</span>
                        <span class="font-semibold text-amber-600 dark:text-amber-400 tabular-nums" x-text="'Rp ' + rembesSubtotal.toLocaleString('id-ID')"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-sans text-slate-500 dark:text-slate-400">DPP Jasa (Kena PPN/PPh):</span>
                        <span class="font-semibold text-slate-900 dark:text-white tabular-nums" x-text="'Rp ' + jasaSubtotal.toLocaleString('id-ID')"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-sans text-slate-500 dark:text-slate-400">PPN Jasa (<span x-text="invoiceType === 'REMBES' ? '0' : ppnRatePct"></span>%):</span>
                        <span class="font-semibold text-sky-600 dark:text-sky-400 tabular-nums" x-text="'Rp ' + ppn.toLocaleString('id-ID')"></span>
                    </div>
                    <template x-if="pph > 0">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-sans text-slate-500 dark:text-slate-400">Estimasi Potongan PPh:</span>
                            <span class="font-semibold text-purple-600 dark:text-purple-400 tabular-nums" x-text="'Rp ' + pph.toLocaleString('id-ID')"></span>
                        </div>
                    </template>
                </div>
            </div>

        </div>
    </form>

    <datalist id="invoice-unit-options">
        <option value="Shipment">
        <option value="Kontainer">
        <option value="20ft">
        <option value="40ft">
        <option value="40HC">
        <option value="Dokumen">
        <option value="BL">
        <option value="Trip">
        <option value="Unit">
        <option value="Kg">
        <option value="CBM">
        <option value="Hari">
        <option value="Lot">
        <option value="Paket">
        <option value="Pcs">
    </datalist>

</div>
@endsection
