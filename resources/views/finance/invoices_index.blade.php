@extends('layouts.app')

@section('title', 'Accounts Receivable (AR) - Client Invoicing')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{
        ...coocaTableSort(),
        showSendMailModal: false,
        mailTarget: { id: '', no: '', client: '', email: '', total: '', previewUrl: '', sendUrl: '' },
        showBatchPayModal: false,
        payableInvoices: @js($payableInvoices ?? []),
        batchClientId: '{{ $batchPayableClients->first()['id'] ?? '' }}',
        selectedInvoiceIds: [],
        batchAmount: 0,
        get clientPayableInvoices() {
            if (!this.batchClientId) return [];
            return this.payableInvoices.filter(inv => String(inv.client_id) === String(this.batchClientId));
        },
        get selectedTotal() {
            const set = new Set(this.selectedInvoiceIds.map(String));
            return this.clientPayableInvoices
                .filter(inv => set.has(String(inv.id)))
                .reduce((acc, inv) => acc + Number(inv.sisa_tagihan_idr || 0), 0);
        },
        get overpaymentAmount() {
            const amt = Number(this.batchAmount || 0);
            const diff = amt - this.selectedTotal;
            return (this.selectedInvoiceIds.length > 0 && diff > 0.01) ? diff : 0;
        },
        onBatchClientChange() {
            this.selectedInvoiceIds = [];
            this.batchAmount = 0;
        },
        toggleAllClientInvoices(checked) {
            this.selectedInvoiceIds = checked ? this.clientPayableInvoices.map(i => String(i.id)) : [];
            if (checked && this.selectedTotal > 0) {
                this.batchAmount = Math.round(this.selectedTotal);
            }
        },
        syncAmountToSelected() {
            if (this.selectedTotal > 0) {
                this.batchAmount = Math.round(this.selectedTotal);
            }
        },
        formatIdr(val) {
            return 'Rp ' + Math.round(Number(val || 0)).toLocaleString('id-ID');
        }
     }"
     @keydown.escape.window="showSendMailModal = false; showBatchPayModal = false">

    <x-module-header
        title="Accounts Receivable (AR)"
        subtitle="Kelola penagihan klien, talangan pabean, biaya pelayaran, jasa PPJK, dan PPN 1.1%."
        :breadcrumbs="[
            ['label' => 'Finance & Treasury', 'url' => route('finance.index')],
            ['label' => 'Accounts Receivable (AR)'],
        ]"
    >
        <x-slot name="actions">
            @canany(['finance.view', 'finance.manage', 'finance.deposit.manage'])
            <x-action-menu label="Lainnya" size="md" :width="215">
                @canany(['finance.view', 'finance.manage'])
                <a href="{{ route('finance.index') }}" class="action-menu-item">
                    <i data-lucide="arrow-left" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                    <span>Finance Overview</span>
                </a>
                @endcanany
                @canany(['finance.view', 'finance.deposit.manage', 'finance.manage'])
                <a href="{{ route('finance.deposits.index') }}" class="action-menu-item">
                    <i data-lucide="wallet" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                    <span>Customer Deposits</span>
                </a>
                @endcanany
                @canany(['finance.view', 'email.view', 'email.send'])
                <a href="{{ route('email-center.index', ['account' => 'finance', 'compose' => 1, 'linked_module' => 'finance']) }}" class="action-menu-item">
                    <i data-lucide="mail" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0"></i>
                    <span>Email Center Finance</span>
                </a>
                @endcanany
            </x-action-menu>
            @endcanany
            @canany(['finance.manage', 'finance.pay'])
            <button type="button"
                    @click="showBatchPayModal = true"
                    class="btn-apple-gray !h-9 !px-3.5 !text-xs border border-emerald-200 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-500/10">
                <i data-lucide="layers" class="w-4 h-4 shrink-0"></i>
                <span>Bayar Multi-Invoice</span>
            </button>
            @endcanany
            @can('create', \App\Models\ClientInvoice::class)
            <a href="{{ route('finance.invoices.create') }}" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                <span>Buat Invoice</span>
            </a>
            @endcan
        </x-slot>
    </x-module-header>

    {{-- Unified Seamless Metric Strip --}}
    @php
        $arTotal = (int) ($stats['total'] ?? $invoices->total());
        $arPaid = (int) ($stats['paid'] ?? 0);
        $arUnpaid = (int) ($stats['unpaid'] ?? 0);
        $arTotalAmount = (float) ($stats['total_amount'] ?? 0);
    @endphp
    <section aria-label="Ringkasan Accounts Receivable"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Invoice</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold text-slate-900 dark:text-white font-mono tabular-nums">{{ number_format($arTotal) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Seluruh berkas terbit</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Lunas (Paid)</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ $arPaid > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($arPaid) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Pembayaran terverifikasi</div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Menunggu Bayar</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ $arUnpaid > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($arUnpaid) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Piutang belum tertagih</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Nilai Tagihan</div>
                <div class="mt-1 text-lg sm:text-xl font-semibold font-mono tabular-nums truncate {{ $arTotalAmount > 0 ? 'text-[#0284c7] dark:text-[#38bdf8]' : 'text-slate-900 dark:text-white' }}">Rp {{ number_format($arTotalAmount, 0, ',', '.') }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Akumulasi seluruh invoice</div>
            </div>
        </div>
    </section>

    <!-- 2. ZONE 2: FILTER TOOLBAR -->
    <div class="bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08]">
        <form action="{{ route('finance.invoices.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center text-xs">
            <div class="sm:col-span-5 relative">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                    <i data-lucide="search" class="w-4 h-4"></i>
                </div>
                <input type="text" 
                       name="search"
                       aria-label="Cari nomor invoice, klien, atau nomor proyek"
                       value="{{ request('search') }}" 
                       placeholder="Cari Nomor Invoice, Nama Klien / Importir, No Project..." 
                       class="w-full pl-9 pr-3.5 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
            </div>

            <div class="sm:col-span-2">
                <select name="invoice_type" aria-label="Filter jenis invoice" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">-- Semua Jenis --</option>
                    <option value="JASA" {{ request('invoice_type') === 'JASA' ? 'selected' : '' }}>JASA</option>
                    <option value="REMBES" {{ request('invoice_type') === 'REMBES' ? 'selected' : '' }}>REMBES</option>
                    <option value="GABUNGAN" {{ request('invoice_type') === 'GABUNGAN' ? 'selected' : '' }}>GABUNGAN</option>
                </select>
            </div>

            <div class="sm:col-span-2">
                <select name="status" aria-label="Filter status pembayaran invoice" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">-- Semua Status --</option>
                    <option value="DRAFT" {{ request('status') === 'DRAFT' ? 'selected' : '' }}>DRAFT (BELUM TERBIT)</option>
                    <option value="UNPAID" {{ request('status') === 'UNPAID' ? 'selected' : '' }}>MENUNGGU BAYAR</option>
                    <option value="PARTIALLY_PAID" {{ request('status') === 'PARTIALLY_PAID' ? 'selected' : '' }}>CICILAN (PARSIAL)</option>
                    <option value="PAID" {{ request('status') === 'PAID' ? 'selected' : '' }}>LUNAS (PAID)</option>
                    <option value="VOID" {{ request('status') === 'VOID' ? 'selected' : '' }}>DIBATALKAN (VOID)</option>
                </select>
            </div>

            <div class="sm:col-span-3 flex items-center gap-2">
                <button type="submit" class="btn-apple-filled flex-1 !h-9 text-xs">
                    Filter
                </button>
                <a href="{{ route('finance.invoices.index') }}" class="btn-apple-gray !h-9 px-3.5 text-xs">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- 3. ZONE 3: DATA LEDGER TABLE -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden text-xs">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-2">
            <span class="font-bold text-slate-900 dark:text-white text-sm">Daftar Tagihan Invoice Klien</span>
            <span class="text-slate-500 dark:text-slate-400 font-mono text-[11px] font-semibold tabular-nums">{{ number_format($invoices->total()) }} invoice</span>
        </div>

        <div class="table-responsive relative">
            <table class="w-full text-left border-separate border-spacing-0 min-w-max whitespace-nowrap">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-500 dark:text-slate-300 font-semibold text-[11px] tracking-normal border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="py-3 px-4 cursor-pointer hover:text-slate-800 dark:hover:text-white transition-colors" @click="sortBy(0, 'string', $event)">
                            <div class="flex items-center gap-1">
                                <span>No. Invoice &amp; Tanggal</span>
                                <i data-lucide="chevrons-up-down" class="w-3 h-3 opacity-40"></i>
                            </div>
                        </th>
                        <th class="py-3 px-4">Klien (Importir)</th>
                        <th class="py-3 px-4">Job Order &amp; BL</th>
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
                        <th class="py-3 px-4 text-right sticky right-0 z-20 bg-slate-50 dark:bg-[#2C2C2E] border-l border-black/[0.06] dark:border-white/[0.08] table-freeze-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($invoices as $inv)
                        <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3.5 px-4 font-mono" data-sort-value="{{ $inv->invoice_number ?? $inv->invoice_no }}">
                                <a href="{{ route('finance.invoices.show', $inv->id) }}" class="font-bold text-[#0284c7] dark:text-[#38bdf8] hover:underline">
                                    {{ $inv->invoice_number ?? $inv->invoice_no }}
                                </a>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-sans mt-0.5 tabular-nums">
                                    {{ $inv->invoice_date ? $inv->invoice_date->format('d/m/Y') : '-' }} &bull; {{ $inv->invoice_type ?? 'JASA' }}
                                </div>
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
                                    <div class="text-[11px] text-emerald-600 dark:text-emerald-400 font-semibold font-sans mt-0.5">
                                        - Potong Deposit: Rp {{ number_format($inv->deposit_deducted_idr, 0, ',', '.') }}
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                @if($inv->isDraft())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 border border-slate-200/80 dark:border-white/15">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-500"></span> DRAFT
                                    </span>
                                @elseif($inv->status === 'PAID')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> LUNAS
                                    </span>
                                @elseif($inv->status === 'VOID')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 dark:bg-white/10 text-slate-500 dark:text-slate-400 border border-slate-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span> VOID
                                    </span>
                                @elseif($inv->status === 'PARTIALLY_PAID')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-400 border border-sky-200/80">
                                        <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span> PARSIAL
                                    </span>
                                @elseif($inv->jatuh_tempo && $inv->jatuh_tempo->isPast())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 border border-rose-200/80">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> JATUH TEMPO
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200/80">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> MENUNGGU
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap sticky right-0 z-10 bg-white dark:bg-[#1C1C1E] border-l border-black/[0.06] dark:border-white/[0.08] table-freeze-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <a href="{{ route('finance.invoices.show', $inv->id) }}"
                                       class="btn-apple-gray !h-8 !px-2.5 !text-[11px] inline-flex items-center gap-1">
                                        <span>Detail</span>
                                    </a>

                                    @if($inv->isDraft())
                                        @can('update', $inv)
                                        <a href="{{ route('finance.invoices.edit', $inv->id) }}"
                                           class="btn-apple-tinted !h-8 !px-2.5 !text-[11px] inline-flex items-center gap-1">
                                            <i data-lucide="pencil" class="w-3 h-3 shrink-0"></i>
                                            <span>Edit Draft</span>
                                        </a>
                                        @endcan
                                    @else
                                        @if($inv->isEditableBeforePayment())
                                            @can('update', $inv)
                                            <a href="{{ route('finance.invoices.edit', $inv->id) }}"
                                               class="btn-apple-tinted !h-8 !px-2.5 !text-[11px] inline-flex items-center gap-1">
                                                <i data-lucide="pencil" class="w-3 h-3 shrink-0"></i>
                                                <span>Edit</span>
                                            </a>
                                            @endcan
                                        @endif
                                        @if($inv->status !== 'PAID' && $inv->status !== 'VOID')
                                            @canany(['finance.manage', 'finance.pay'])
                                            <form action="{{ route('finance.invoices.pay', $inv->id) }}" method="POST" class="inline-block" onsubmit="return confirmSweetAlert(event, 'Tandai invoice {{ $inv->invoice_number ?? $inv->invoice_no }} sebagai lunas?', { isDanger: false, confirmText: 'Ya, Tandai Lunas', icon: 'question' })">
                                                @csrf
                                                <input type="hidden" name="payment_date" value="{{ now()->format('Y-m-d') }}">
                                                <input type="hidden" name="payment_method" value="Bank Transfer BCA">
                                                <button type="submit" class="btn-apple-filled !h-8 !px-2.5 !text-[11px] cursor-pointer">
                                                    Tandai Lunas
                                                </button>
                                            </form>
                                            @endcanany
                                        @endif
                                    @endif

                                    <x-action-menu :width="235" title="Opsi Invoice">
                                        @if($inv->isEditableBeforePayment())
                                            @can('update', $inv)
                                            <a href="{{ route('finance.invoices.edit', $inv->id) }}" class="action-menu-item text-[#0284c7] dark:text-[#38bdf8]">
                                                <i data-lucide="pencil" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>{{ $inv->isDraft() ? 'Edit Draft' : 'Edit Invoice' }}</span>
                                            </a>
                                            @endcan
                                        @endif
                                        @if($inv->isDraft())
                                            @can('update', $inv)
                                            <form action="{{ route('finance.invoices.publish', $inv->id) }}" method="POST" class="contents" onsubmit="return confirmSweetAlert(event, 'Terbitkan draft invoice {{ $inv->invoice_number ?? $inv->invoice_no }}?', { isDanger: false, confirmText: 'Ya, Terbitkan', icon: 'question' })">
                                                @csrf
                                                <button type="submit" class="action-menu-item text-emerald-700 dark:text-emerald-400">
                                                    <i data-lucide="check-circle" class="w-3.5 h-3.5 shrink-0"></i>
                                                    <span>Terbitkan Invoice</span>
                                                </button>
                                            </form>
                                            @endcan
                                        @else
                                            @canany(['finance.invoice.edit', 'finance.manage', 'finance.invoice'])
                                            <button type="button"
                                                    @click="showSendMailModal = true; mailTarget = { id: '{{ $inv->id }}', no: '{{ $inv->invoice_number ?? $inv->invoice_no }}', client: '{{ addslashes($inv->client?->name ?? '') }}', email: '{{ addslashes($inv->client?->email ?? '') }}', total: 'Rp {{ number_format($inv->total_tagihan ?? $inv->total_amount ?? 0, 0, ',', '.') }}', previewUrl: '{{ route('emails.preview.invoice', $inv->id) }}', sendUrl: '{{ route('finance.invoices.send-email', $inv->id) }}' }; open = false"
                                                    class="action-menu-item text-emerald-700 dark:text-emerald-400">
                                                <i data-lucide="send" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Kirim Email Tagihan</span>
                                            </button>
                                            @endcanany
                                            <a href="{{ route('emails.preview.invoice', $inv->id) }}" target="_blank" rel="noopener noreferrer"
                                               class="action-menu-item text-purple-600 dark:text-purple-400">
                                                <i data-lucide="eye" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Preview Email</span>
                                            </a>
                                        @endif
                                        <a href="{{ route('pdf.invoice', $inv->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="printer" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                            <span>Cetak PDF Invoice</span>
                                        </a>
                                        @if($inv->hasJasaItems())
                                            <a href="{{ route('pdf.invoice', [$inv->id, 'scope' => 'jasa', 'download' => 1]) }}"
                                               class="action-menu-item">
                                                <i data-lucide="file-down" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0"></i>
                                                <span>Download Invoice Jasa (PDF)</span>
                                            </a>
                                        @endif
                                        @if($inv->hasRembesItems())
                                            <a href="{{ route('pdf.invoice', [$inv->id, 'scope' => 'rembes', 'download' => 1]) }}"
                                               class="action-menu-item">
                                                <i data-lucide="file-down" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400 shrink-0"></i>
                                                <span>Download Debit Note / Rembes (PDF)</span>
                                            </a>
                                        @endif
                                        @if(!$inv->isDraft() && $inv->status !== 'PAID' && $inv->status !== 'VOID' && $inv->client && $inv->client->saldo_deposit_aktif > 0)
                                            @canany(['finance.invoice.edit', 'finance.manage', 'finance.invoice'])
                                            <div class="action-menu-divider"></div>
                                            <a href="{{ route('finance.deposits.index', ['client_id' => $inv->client_id]) }}"
                                               class="action-menu-item text-emerald-700 dark:text-emerald-400"
                                               title="Saldo: Rp {{ number_format($inv->client->saldo_deposit_aktif, 0, ',', '.') }}">
                                                <i data-lucide="wallet" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Potong Deposit Klien</span>
                                            </a>
                                            @endcanany
                                        @endif
                                    </x-action-menu>
                                </div>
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

    <!-- Modal Kirim Email Tagihan Invoice (Divisi Finance) -->
    <div x-show="showSendMailModal" 
         class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         aria-labelledby="ar-send-mail-title"
         x-cloak>
        <div x-show="showSendMailModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/60 dark:bg-black/80"
             @click="showSendMailModal = false"
             aria-hidden="true"></div>

        <div x-show="showSendMailModal"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/[0.08] dark:border-white/10 shadow-2xl sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto w-full p-5 sm:p-6 pb-24 sm:pb-6 text-xs space-y-4">
            
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto -mt-2 mb-3"></div>

            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/10">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 flex items-center justify-center font-bold">
                        <i data-lucide="receipt" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <h3 id="ar-send-mail-title" class="text-sm font-bold text-slate-900 dark:text-white">Kirim Tagihan Invoice Klien Resmi</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Dikirim atas nama resmi Divisi Finance &amp; Billing</p>
                    </div>
                </div>
                <button type="button" @click="showSendMailModal = false" aria-label="Tutup modal kirim email" class="btn-apple-gray !p-1.5 rounded-full">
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
                    <span class="px-2 py-0.5 rounded-md font-mono text-[11px] font-bold bg-emerald-200/80 dark:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200">
                        {{ \App\Models\SystemSetting::get('email_finance_from_address', 'finance@agungtranssolusindo.com') }}
                    </span>
                </div>
                <div class="text-slate-600 dark:text-slate-300">
                    Nama Pengirim: <strong>{{ \App\Models\SystemSetting::get('email_finance_from_name', 'PT Agung Trans Solusindo - Finance') }}</strong> &bull; Reply-To: <span class="font-mono">{{ \App\Models\SystemSetting::get('email_finance_reply_to', 'finance@agungtranssolusindo.com') }}</span>
                </div>
            </div>

            <form :action="mailTarget.sendUrl" method="POST" class="space-y-3.5">
                @csrf
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label for="ar_mail_invoice_no" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Invoice</label>
                        <input id="ar_mail_invoice_no" type="text" :value="mailTarget.no" readonly class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10 text-slate-700 dark:text-slate-200 text-xs font-mono font-bold cursor-not-allowed">
                    </div>
                    <div>
                        <label for="ar_mail_total" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Total Nominal</label>
                        <input id="ar_mail_total" type="text" :value="mailTarget.total" readonly class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10 text-emerald-700 dark:text-emerald-400 text-xs font-bold font-mono cursor-not-allowed">
                    </div>
                </div>

                <div>
                    <label for="ar_mail_recipient" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Finance Klien Penerima <span class="text-rose-500">*</span></label>
                    <input id="ar_mail_recipient" type="email" name="recipient_email" x-model="mailTarget.email" required placeholder="finance@klien.com" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    <p class="text-[11px] text-slate-400 mt-1">Dapat disesuaikan ke alamat email departemen AP (Accounts Payable) klien.</p>
                </div>

                <div>
                    <label for="ar_mail_notes" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Tagihan / Batas Jatuh Tempo (Opsional)</label>
                    <textarea id="ar_mail_notes" name="custom_notes" rows="3" placeholder="Informasi tambahan mengenai termin pembayaran atau instruksi transfer..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none"></textarea>
                </div>

                <!-- Info Rekening Bank Otomatis Disertakan -->
                <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/80 dark:border-white/10 space-y-1 text-[11px] text-slate-600 dark:text-slate-300">
                    <div class="flex items-center justify-between font-semibold">
                        <span class="flex items-center gap-1.5 text-slate-800 dark:text-white">
                            <i data-lucide="landmark" class="w-3.5 h-3.5 text-sky-600"></i>
                            <span>Rekening Tujuan Transfer Resmi Terlampir</span>
                        </span>
                        <a :href="mailTarget.previewUrl" target="_blank" class="text-purple-600 dark:text-purple-400 hover:underline font-semibold flex items-center gap-1" rel="noopener noreferrer">
                            <span>Preview Format Email</span>
                            <i data-lucide="external-link" class="w-3 h-3"></i>
                        </a>
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">
                        {{ \Illuminate\Support\Str::limit(\App\Models\SystemSetting::get('email_finance_bank_info', \App\Support\CompanyProfile::DEFAULT_BANK_INFO), 90) }}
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

    {{-- Modal Pembayaran Multi-Invoice (1 Transfer Banyak Invoice + Auto Kelebihan Bayar Jadi Deposit) --}}
    @canany(['finance.manage', 'finance.pay'])
    <div x-show="showBatchPayModal"
         x-transition.opacity
         x-cloak
         role="dialog"
         aria-modal="true"
         aria-labelledby="batch-pay-modal-title"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
        <div @click.away="showBatchPayModal = false"
             class="bg-white dark:bg-[#1C1C1E] rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col border border-slate-200 dark:border-white/10 overflow-hidden text-xs">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-white/10 bg-slate-50/70 dark:bg-white/[0.02]">
                <div>
                    <h3 id="batch-pay-modal-title" class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <i data-lucide="layers" class="w-4 h-4 text-emerald-600"></i>
                        <span>Pembayaran Gabungan Multi-Invoice</span>
                    </h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                        Lunasi beberapa invoice sekaligus dari 1 mutasi transfer bank. Kelebihan bayar otomatis tercatat menjadi Deposit Klien.
                    </p>
                </div>
                <button type="button" @click="showBatchPayModal = false" class="btn-apple-gray !p-2 rounded-full" aria-label="Tutup modal">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('finance.invoices.batch-pay') }}" method="POST" enctype="multipart/form-data" class="flex flex-col flex-1 overflow-hidden">
                @csrf
                <div class="p-6 space-y-4 overflow-y-auto flex-1">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="batch_client_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pilih Klien *</label>
                            <select name="client_id" id="batch_client_id" x-model="batchClientId" @change="onBatchClientChange()" required
                                    class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs font-medium">
                                <option value="">-- Pilih Klien --</option>
                                @foreach($batchPayableClients ?? collect() as $bc)
                                    <option value="{{ $bc['id'] }}">
                                        {{ $bc['name'] }} ({{ $bc['count'] }} inv &bull; Rp {{ number_format($bc['total_sisa'], 0, ',', '.') }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="batch_account_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Rekening Bank Tujuan *</label>
                            <select name="account_id" id="batch_account_id" required
                                    class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs font-medium">
                                @foreach($bankAccounts ?? collect() as $acc)
                                    <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->bank }} - {{ $acc->account_no }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="font-semibold text-slate-700 dark:text-slate-300">
                                Daftar Invoice Belum Lunas (<span x-text="clientPayableInvoices.length"></span>)
                            </span>
                            <div class="flex items-center gap-2" x-show="clientPayableInvoices.length > 0">
                                <button type="button" @click="toggleAllClientInvoices(true)" class="text-[11px] font-semibold text-sky-600 dark:text-sky-400 hover:underline">Pilih Semua</button>
                                <span class="text-slate-300 dark:text-slate-600">|</span>
                                <button type="button" @click="toggleAllClientInvoices(false)" class="text-[11px] font-semibold text-slate-500 hover:underline">Reset</button>
                            </div>
                        </div>

                        <div class="border border-slate-200 dark:border-white/10 rounded-xl divide-y divide-slate-100 dark:divide-white/5 max-h-48 overflow-y-auto bg-slate-50/50 dark:bg-white/[0.02]">
                            <template x-if="clientPayableInvoices.length === 0">
                                <div class="p-4 text-center text-slate-400 text-xs">
                                    Tidak ada invoice belum lunas untuk klien ini.
                                </div>
                            </template>
                            <template x-for="inv in clientPayableInvoices" :key="inv.id">
                                <label class="flex items-center justify-between gap-3 px-3.5 py-2.5 cursor-pointer hover:bg-slate-100/70 dark:hover:bg-white/5 transition-colors">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <input type="checkbox" name="invoice_ids[]" :value="inv.id" x-model="selectedInvoiceIds"
                                               class="rounded border-slate-300 dark:border-white/20 text-emerald-600 focus:ring-emerald-500">
                                        <div class="min-w-0">
                                            <div class="font-mono font-bold text-slate-900 dark:text-white truncate" x-text="inv.invoice_no"></div>
                                            <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                                <span x-text="inv.project_no"></span> &bull; <span x-text="inv.tanggal"></span> &bull; <span x-text="inv.status"></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="text-right shrink-0">
                                        <div class="font-mono font-bold text-slate-900 dark:text-white tabular-nums" x-text="formatIdr(inv.sisa_tagihan_idr)"></div>
                                        <div class="text-[10px] text-slate-400 uppercase" x-text="inv.invoice_type"></div>
                                    </div>
                                </label>
                            </template>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="batch_payment_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Transfer Masuk *</label>
                            <input type="date" name="payment_date" id="batch_payment_date" value="{{ date('Y-m-d') }}" required
                                   class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs">
                        </div>
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label for="batch_amount" class="font-semibold text-slate-700 dark:text-slate-300">Total Transfer Diterima (IDR) *</label>
                                <button type="button" x-show="selectedTotal > 0" @click="syncAmountToSelected()"
                                        class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 hover:underline">
                                    Isi Sesuai Tagihan
                                </button>
                            </div>
                            <input type="number" step="any" min="1" name="amount" id="batch_amount" x-model="batchAmount" required
                                   class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs font-mono font-bold">
                        </div>
                    </div>

                    <div class="p-3 rounded-xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/[0.03] space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-slate-500 dark:text-slate-400">Total Sisa Invoice Terpilih (<span x-text="selectedInvoiceIds.length"></span>)</span>
                            <span class="font-mono font-bold text-slate-900 dark:text-white tabular-nums" x-text="formatIdr(selectedTotal)"></span>
                        </div>
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-slate-500 dark:text-slate-400">Nominal Transfer Masuk</span>
                            <span class="font-mono font-bold text-slate-900 dark:text-white tabular-nums" x-text="formatIdr(batchAmount)"></span>
                        </div>
                        <template x-if="overpaymentAmount > 0">
                            <div class="pt-1.5 border-t border-slate-200/70 dark:border-white/10 flex items-center justify-between text-xs text-emerald-700 dark:text-emerald-400 font-semibold">
                                <span>Kelebihan Bayar &rarr; Deposit Klien (CONFIRMED)</span>
                                <span class="font-mono font-bold tabular-nums" x-text="formatIdr(overpaymentAmount)"></span>
                            </div>
                        </template>
                        <template x-if="selectedInvoiceIds.length > 0 && Number(batchAmount || 0) > 0 && Number(batchAmount || 0) < selectedTotal">
                            <div class="pt-1.5 border-t border-slate-200/70 dark:border-white/10 text-[11px] text-amber-700 dark:text-amber-400">
                                Nominal lebih kecil dari total tagihan; dialokasikan berurutan dari invoice terlama.
                            </div>
                        </template>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="batch_reference_no" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Referensi Bank</label>
                            <input type="text" name="reference_no" id="batch_reference_no" placeholder="Contoh: TRF-BCA-20261214"
                                   class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs font-mono">
                        </div>
                        <div>
                            <label for="batch_payment_proof" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Bukti Transfer (PDF/Gambar)</label>
                            <input type="file" name="payment_proof" id="batch_payment_proof" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] py-1.5">
                        </div>
                    </div>

                    <div>
                        <label for="batch_notes" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan (Opsional)</label>
                        <input type="text" name="notes" id="batch_notes" placeholder="Contoh: Pelunasan 3 invoice + titipan deposit"
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs">
                    </div>
                </div>

                <div class="px-6 py-4 bg-slate-50 dark:bg-[#252528] border-t border-slate-100 dark:border-white/10 flex items-center justify-end gap-3">
                    <button type="button" @click="showBatchPayModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit"
                            :disabled="!batchClientId || selectedInvoiceIds.length === 0 || Number(batchAmount || 0) <= 0"
                            class="btn-apple-filled !bg-emerald-600 hover:!bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span>Catat Pembayaran Multi-Invoice</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endcanany

</div>
@endsection
