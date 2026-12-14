@extends('layouts.app')

@section('title', 'Detail Invoice ' . ($invoice->invoice_number ?? $invoice->invoice_no))

@section('content')
<script>
window.invoiceShowApp = function invoiceShowApp() {
    return {
        showPayModal: false,
        showSendMailModal: false,
        showReviseModal: false,
        showAddItemModal: false,
        showEditItemModal: false,
        showPdfBundleModal: false,
        addTab: 'manual',

        manualDesc: '',
        manualKind: '{{ $invoice->isRembes() ? 'REMBES' : 'JASA' }}',
        manualQty: 1,
        manualPrice: 0,
        manualHpp: 0,
        selectedMasterId: '',

        editLineUrl: '',
        editDesc: '',
        editKind: 'JASA',
        editQty: 1,
        editPrice: 0,
        editHpp: 0,

        masterCostItems: {{ \Illuminate\Support\Js::from(collect($masterCostItems ?? [])->map(fn ($m) => [
            'id' => $m->id,
            'name' => $m->name,
            'category' => $m->category,
            'default_price_idr' => (float) ($m->default_price_idr ?? 0),
            'is_reimbursable' => (bool) ($m->is_reimbursable ?? false),
        ])->values()) }},
        projectExpenses: {{ \Illuminate\Support\Js::from($projectExpensesData['expenses'] ?? []) }},
        selectedExpenseUids: [],
        allAttachmentKeys: {{ \Illuminate\Support\Js::from(collect($bundleAttachmentGroups ?? [])->flatMap(fn ($g) => collect($g['items'] ?? [])->pluck('key'))->values()->all()) }},
        selectedAttachments: {{ \Illuminate\Support\Js::from(collect($bundleAttachmentGroups ?? [])->flatMap(fn ($g) => collect($g['items'] ?? [])->pluck('key'))->values()->all()) }},

        selectAllAttachments() {
            this.selectedAttachments = [...this.allAttachmentKeys];
        },
        clearAttachments() {
            this.selectedAttachments = [];
        },

        openEditItem(url, desc, kind, qty, price, hpp) {
            this.editLineUrl = url;
            this.editDesc = desc;
            this.editKind = kind;
            this.editQty = Number(qty || 1);
            this.editPrice = Number(price || 0);
            this.editHpp = Number(hpp || 0);
            this.showEditItemModal = true;
        },

        fillFromMaster() {
            if (!this.selectedMasterId) return;
            const found = this.masterCostItems.find(m => m.id === this.selectedMasterId);
            if (!found) return;
            this.manualDesc = found.name;
            this.manualPrice = Number(found.default_price_idr || 0);
            @if(!$invoice->isRembes())
                this.manualKind = (found.is_reimbursable || found.category === 'REIMBURSABLE_CUSTOMS') ? 'REMBES' : 'JASA';
            @endif
            this.selectedMasterId = '';
        },

        selectUnbilledExpenses() {
            this.selectedExpenseUids = this.projectExpenses.filter(e => !e.already_billed).map(e => e.uid);
        },

        get pickedExpenses() {
            return this.projectExpenses.filter(e => this.selectedExpenseUids.includes(e.uid));
        }
    };
};
</script>

<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="invoiceShowApp()"
     @keydown.escape.window="showPayModal = false; showSendMailModal = false; showReviseModal = false; showAddItemModal = false; showEditItemModal = false; showPdfBundleModal = false">

    @php
        $invNumber = $invoice->invoice_number ?? $invoice->invoice_no;
        $invStatusText = match ($invoice->status) {
            'DRAFT' => 'DRAFT (BELUM TERBIT)',
            'PAID' => 'LUNAS (PAID)',
            'VOID' => 'DIBATALKAN (VOID)',
            'PARTIALLY_PAID' => 'DIBAYAR SEBAGIAN',
            default => ($invoice->jatuh_tempo && $invoice->jatuh_tempo->isPast()) ? 'OVERDUE' : 'MENUNGGU PEMBAYARAN',
        };
        $invBadge = (($invoice->revision_number ?? 0) > 0 ? 'Revisi #' . $invoice->revision_number . ' · ' : '') . $invStatusText;
        $invTone = match ($invoice->status) {
            'DRAFT' => 'slate',
            'PAID' => 'emerald',
            'VOID' => 'slate',
            'PARTIALLY_PAID' => 'sky',
            default => ($invoice->jatuh_tempo && $invoice->jatuh_tempo->isPast()) ? 'rose' : 'amber',
        };
    @endphp
    <x-module-header
        :title="$invNumber"
        subtitle="Tagihan resmi Freight Forwarding & Jasa PPJK Kepabeanan"
        :badge="$invBadge"
        :badge-tone="$invTone"
        :breadcrumbs="[
            ['label' => 'Finance', 'url' => route('finance.index')],
            ['label' => 'Daftar Invoice', 'url' => route('finance.invoices.index')],
            ['label' => $invNumber],
        ]"
    >
        <x-slot name="actions">
            {{-- Overflow Menu (Lainnya) --}}
            <x-action-menu label="Lainnya" size="md" :width="245">
                <a href="{{ route('pdf.invoice', $invoice->id) }}" target="_blank" rel="noopener noreferrer" class="action-menu-item">
                    <i data-lucide="printer" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0"></i>
                    <span>Cetak Invoice (PDF)</span>
                </a>
                @if($invoice->hasJasaItems())
                    <a href="{{ route('pdf.invoice', [$invoice->id, 'scope' => 'jasa', 'download' => 1]) }}" class="action-menu-item">
                        <i data-lucide="file-down" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0"></i>
                        <span>Download Invoice Jasa (PDF)</span>
                    </a>
                @endif
                @if($invoice->hasRembesItems())
                    <a href="{{ route('pdf.invoice', [$invoice->id, 'scope' => 'rembes', 'download' => 1]) }}" class="action-menu-item">
                        <i data-lucide="file-down" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400 shrink-0"></i>
                        <span>Download Debit Note / Rembes (PDF)</span>
                    </a>
                @endif
                @if($invoice->isEditableBeforePayment())
                    @can('update', $invoice)
                    <a href="{{ route('finance.invoices.edit', $invoice->id) }}" class="action-menu-item text-[#0284c7] dark:text-[#38bdf8]">
                        <i data-lucide="pencil" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>{{ $invoice->isDraft() ? 'Edit Draft Invoice' : 'Edit Invoice' }}</span>
                    </a>
                    @endcan
                @endif
                @if(!$invoice->isDraft() && $invoice->status !== 'PAID' && $invoice->status !== 'VOID')
                    @canany(['finance.invoice.edit', 'finance.manage', 'finance.invoice'])
                    <button type="button" @click="showSendMailModal = true; open = false" class="action-menu-item">
                        <i data-lucide="send" class="w-3.5 h-3.5 text-purple-600 shrink-0"></i>
                        <span>Kirim Email Tagihan</span>
                    </button>
                    @endcanany
                @endif
                <a href="{{ route('emails.preview.invoice', $invoice->id) }}" target="_blank" rel="noopener noreferrer" class="action-menu-item">
                    <i data-lucide="eye" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                    <span>Pratinjau Email Tagihan</span>
                </a>
                @canany(['finance.invoice.edit', 'finance.manage', 'finance.invoice'])
                @if($invoice->isEditableBeforePayment())
                    <button type="button" @click="showAddItemModal = true; open = false" class="action-menu-item">
                        <i data-lucide="plus" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                        <span>Tambah Item Tagihan</span>
                    </button>
                @elseif($invoice->status !== 'VOID')
                    <button type="button" @click="showReviseModal = true; open = false" class="action-menu-item text-amber-700 dark:text-amber-300">
                        <i data-lucide="file-diff" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Revisi Invoice</span>
                    </button>
                @endif
                @endcanany
            </x-action-menu>

            <button type="button" @click="showPdfBundleModal = true"
                    class="btn-apple-tinted !h-9 !px-3.5 !text-xs cursor-pointer whitespace-nowrap">
                <i data-lucide="files" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Download 1 PDF + Lampiran</span>
                @php
                    $totalAvailAtt = collect($bundleAttachmentGroups ?? [])->sum(fn ($g) => count($g['items'] ?? []));
                @endphp
                @if($totalAvailAtt > 0)
                    <span class="font-mono font-bold text-[#0284c7] dark:text-[#38bdf8] tabular-nums">({{ $totalAvailAtt }})</span>
                @endif
            </button>

            {{-- Primary (1 button) --}}
            @if($invoice->isDraft())
                @can('update', $invoice)
                <a href="{{ route('finance.invoices.edit', $invoice->id) }}"
                   class="btn-apple-tinted !h-9 !px-3.5 !text-xs">
                    <i data-lucide="pencil" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Edit Draft</span>
                </a>
                <form action="{{ route('finance.invoices.publish', $invoice->id) }}" method="POST" class="inline" onsubmit="return confirmSweetAlert(event, 'Terbitkan draft invoice {{ $invNumber }}?', { isDanger: false, confirmText: 'Ya, Terbitkan', icon: 'question' })">
                    @csrf
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">
                        <i data-lucide="check-circle" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Terbitkan Invoice</span>
                    </button>
                </form>
                @endcan
            @elseif($invoice->status !== 'PAID' && $invoice->status !== 'VOID')
                @if($invoice->isEditableBeforePayment())
                    @can('update', $invoice)
                    <a href="{{ route('finance.invoices.edit', $invoice->id) }}"
                       class="btn-apple-tinted !h-9 !px-3.5 !text-xs">
                        <i data-lucide="pencil" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Edit Invoice</span>
                    </a>
                    @endcan
                @endif
                @can('pay', $invoice)
                <button type="button" @click="showPayModal = true"
                        class="btn-apple-filled !h-9 !px-4 !text-xs !bg-emerald-600 hover:!bg-emerald-700 dark:!bg-emerald-600 text-white cursor-pointer">
                    <i data-lucide="check-circle" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Catat Pembayaran</span>
                </button>
                @endcan
            @else
                @canany(['finance.invoice.edit', 'finance.manage', 'finance.invoice'])
                <button type="button" @click="showSendMailModal = true"
                        class="btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">
                    <i data-lucide="send" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Kirim Email Tagihan</span>
                </button>
                @endcanany
            @endif
        </x-slot>
    </x-module-header>

    @if($invoice->isDraft())
        <div class="rounded-2xl bg-slate-100/80 dark:bg-white/[0.04] border border-black/[0.08] dark:border-white/[0.1] px-4 py-3 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="flex items-center gap-2.5 text-slate-700 dark:text-slate-200">
                <i data-lucide="file-pen-line" aria-hidden="true" class="w-4 h-4 text-[#0284c7] dark:text-[#38bdf8] shrink-0"></i>
                <span>
                    Invoice ini masih berstatus <strong class="font-semibold">DRAFT</strong> (belum diposting ke buku besar dan belum terlihat di Portal Klien). Anda bebas mengedit seluruh rincian sebelum menerbitkannya.
                </span>
            </div>
            @can('update', $invoice)
                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ route('finance.invoices.edit', $invoice->id) }}" class="btn-apple-gray !h-8 !px-3 !text-[11.5px]">Edit Draft</a>
                    <form action="{{ route('finance.invoices.publish', $invoice->id) }}" method="POST" class="inline">
                        @csrf
                        <button type="submit" class="btn-apple-filled !h-8 !px-3 !text-[11.5px] cursor-pointer">Terbitkan Invoice</button>
                    </form>
                </div>
            @endcan
        </div>
    @endif

    {{-- Unified Seamless Metric Strip --}}
    <section aria-label="Ringkasan Nilai Invoice"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <span class="text-slate-500 dark:text-slate-400 font-semibold block text-[11px] mb-1">Total Nilai Tagihan</span>
                <span class="text-xl sm:text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">Rp {{ number_format($invoice->total_tagihan_idr, 0, ',', '.') }}</span>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                    Jatuh tempo {{ $invoice->jatuh_tempo ? $invoice->jatuh_tempo->format('d/m/Y') : '-' }}
                </div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <span class="text-slate-500 dark:text-slate-400 font-semibold block text-[11px] mb-1">Subtotal Item</span>
                <span class="text-xl sm:text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">Rp {{ number_format($invoice->subtotal_idr, 0, ',', '.') }}</span>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Total sebelum pajak</div>
            </div>

            <div class="p-4 sm:p-5">
                <span class="text-slate-500 dark:text-slate-400 font-semibold block text-[11px] mb-1">PPN</span>
                <span class="text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ ($invoice->ppn_jasa_idr ?? 0) > 0 ? 'text-[#0284c7] dark:text-[#38bdf8]' : 'text-slate-900 dark:text-white' }}">Rp {{ number_format($invoice->isRembes() ? 0 : ($invoice->ppn_jasa_idr ?? 0), 0, ',', '.') }}</span>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                    @if($invoice->isRembes())
                        Tanpa PPN (Rembes)
                    @else
                        Tarif {{ number_format((float) ($invoice->ppn_rate_pct ?? 1.1), 1) }}%
                    @endif
                </div>
            </div>

            @php $sisaTagihan = (float) ($invoice->sisa_tagihan_idr ?? $invoice->total_tagihan_idr); @endphp
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <span class="text-slate-500 dark:text-slate-400 font-semibold block text-[11px] mb-1">Sisa Tagihan</span>
                <span class="text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ $sisaTagihan > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">Rp {{ number_format($sisaTagihan, 0, ',', '.') }}</span>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                    @if((float) ($invoice->deposit_deducted_idr ?? 0) > 0)
                        Potong deposit: Rp {{ number_format($invoice->deposit_deducted_idr, 0, ',', '.') }}
                    @else
                        {{ $sisaTagihan > 0 ? 'Saldo piutang belum terbayar' : 'Lunas terbayar' }}
                    @endif
                </div>
            </div>
        </div>
    </section>

    <!-- Main Content Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Left 2 Cols: Detailed Breakdown Table -->
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
                <div class="p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-bold text-sm text-slate-900 dark:text-white">Rincian Item Tagihan</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Daftar item Jasa &amp; Rembes dengan 1 nomor {{ $invNumber }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if($invoice->hasJasaItems())
                            <a href="{{ route('pdf.invoice', [$invoice->id, 'scope' => 'jasa', 'download' => 1]) }}"
                               class="btn-apple-tinted !h-8 !px-3 !text-[11.5px]">
                                <i data-lucide="file-down" class="w-3.5 h-3.5 shrink-0"></i>
                                <span>PDF Invoice Jasa</span>
                            </a>
                        @endif
                        @if($invoice->hasRembesItems())
                            <a href="{{ route('pdf.invoice', [$invoice->id, 'scope' => 'rembes', 'download' => 1]) }}"
                               class="btn-apple-gray !h-8 !px-3 !text-[11.5px]">
                                <i data-lucide="file-down" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400 shrink-0"></i>
                                <span>PDF Debit Note (Rembes)</span>
                            </a>
                        @endif
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-semibold border-b border-slate-100 dark:border-white/10">
                            <tr>
                                <th class="py-3 px-4 w-12 text-center">No</th>
                                <th class="py-3 px-4">Deskripsi</th>
                                <th class="py-3 px-4 text-right">Qty</th>
                                <th class="py-3 px-4 text-right">Harga</th>
                                <th class="py-3 px-4 text-right">Jumlah (IDR)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                            @if($invoice->lines && $invoice->lines->isNotEmpty())
                                @foreach($invoice->lines as $idx => $line)
                                    @php
                                        $isRembesLine = strtoupper((string) ($line->line_kind ?? 'JASA')) === 'REMBES';
                                        $qtyVal = (float) ($line->qty ?? 1);
                                        $unitVal = (float) ($line->unit_price_idr ?? ($qtyVal > 0 ? ((float) $line->amount / $qtyVal) : ($line->amount ?? 0)));
                                        $qtyDisplay = number_format($qtyVal, $qtyVal == floor($qtyVal) ? 0 : 2, ',', '.');
                                        $editUrl = route('finance.invoices.items.update', [$invoice->id, $line->id]);
                                    @endphp
                                    <tr>
                                        <td class="py-2.5 px-4 text-center text-slate-400">{{ $idx + 1 }}</td>
                                        <td class="py-2.5 px-4">
                                            <div class="font-medium text-slate-900 dark:text-white">{{ $line->description }}</div>
                                            @if(!empty($line->cost_item_id))
                                                <div class="text-[11px] text-emerald-600 dark:text-emerald-400 mt-0.5">&bull; Dari Pengeluaran Project</div>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-4 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">{{ $qtyDisplay }}</td>
                                        <td class="py-2.5 px-4 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">Rp {{ number_format($unitVal, 0, ',', '.') }}</td>
                                        <td class="py-2.5 px-4 text-right font-mono font-semibold text-slate-800 dark:text-slate-200 tabular-nums">
                                            <div class="inline-flex items-center gap-2">
                                                <span>Rp {{ number_format($line->amount, 0, ',', '.') }}</span>
                                                @if($invoice->isEditableBeforePayment() && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['finance.manage', 'finance.invoice'])))
                                                    <button type="button"
                                                            @click="openEditItem(@js($editUrl), @js($line->description), @js($isRembesLine ? 'REMBES' : 'JASA'), {{ $qtyVal }}, {{ $unitVal }}, {{ (float) ($line->hpp_idr ?? 0) }})"
                                                            class="text-sky-600 hover:text-sky-800 cursor-pointer"
                                                            aria-label="Edit item {{ $line->description }}"
                                                            title="Edit Item">
                                                        <i data-lucide="pencil" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                                    </button>
                                                    <form action="{{ route('finance.invoices.items.destroy', [$invoice->id, $line->id]) }}" method="POST" class="inline" onsubmit="return confirmSweetAlert(event, 'Hapus item ini?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="text-rose-500 hover:text-rose-700 cursor-pointer" aria-label="Hapus item {{ $line->description }}" title="Hapus Item"><i data-lucide="trash-2" class="w-3.5 h-3.5" aria-hidden="true"></i></button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            @else
                                @php
                                    $legacyRows = array_values(array_filter([
                                        [
                                            'description' => 'Bea Masuk & Pajak Impor (Billing MPN G3: ' . ($invoice->shipment?->ceisaDocument?->kode_billing ?? '-') . ')',
                                            'amount' => (float) ($invoice->talangan_pabean_idr ?? 0),
                                        ],
                                        [
                                            'description' => 'Penebusan Delivery Order (DO), THC, & Terminal Pelabuhan (' . ($invoice->shipment?->shippingVendor?->name ?? ($invoice->shipment?->nama_kapal ?? 'Pelayaran Resmi')) . ')',
                                            'amount' => (float) ($invoice->biaya_pelayaran_idr ?? 0),
                                        ],
                                        [
                                            'description' => 'Biaya Pengurusan Dokumen & Penanganan Kargo',
                                            'amount' => (float) ($invoice->jasa_ppjk_idr ?? 0),
                                        ],
                                        [
                                            'description' => 'Trucking Inland Transport Trailer',
                                            'amount' => (float) ($invoice->biaya_trucking_idr ?? 0),
                                        ],
                                    ], static fn ($r) => $r['amount'] > 0));
                                @endphp
                                @forelse($legacyRows as $idx => $row)
                                    <tr>
                                        <td class="py-2.5 px-4 text-center text-slate-400">{{ $idx + 1 }}</td>
                                        <td class="py-2.5 px-4 font-medium text-slate-900 dark:text-white">{{ $row['description'] }}</td>
                                        <td class="py-2.5 px-4 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">1</td>
                                        <td class="py-2.5 px-4 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">Rp {{ number_format($row['amount'], 0, ',', '.') }}</td>
                                        <td class="py-2.5 px-4 text-right font-mono font-semibold text-slate-800 dark:text-slate-200 tabular-nums">Rp {{ number_format($row['amount'], 0, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-6 px-4 text-center text-slate-400">Belum ada item pada invoice ini.</td>
                                    </tr>
                                @endforelse
                            @endif
                        </tbody>
                        <tfoot class="bg-slate-50 dark:bg-[#252528] divide-y divide-slate-100 dark:divide-white/5 font-semibold border-t border-slate-200 dark:border-white/10">
                            <tr>
                                <td colspan="4" class="py-2 px-4 text-right text-slate-600 dark:text-slate-300">Subtotal:</td>
                                <td class="py-2 px-4 text-right font-mono font-bold text-slate-900 dark:text-white tabular-nums">
                                    Rp {{ number_format($invoice->subtotal_idr, 0, ',', '.') }}
                                </td>
                            </tr>
                            @if((float) ($invoice->ppn_jasa_idr ?? 0) > 0)
                            <tr>
                                <td colspan="4" class="py-2 px-4 text-right text-sky-700 dark:text-sky-400">
                                    PPN ({{ number_format((float) ($invoice->ppn_rate_pct ?? 1.1), 1) }}%):
                                </td>
                                <td class="py-2 px-4 text-right font-mono font-bold text-sky-700 dark:text-sky-400 tabular-nums">
                                    Rp {{ number_format($invoice->ppn_jasa_idr, 0, ',', '.') }}
                                </td>
                            </tr>
                            @endif
                            <tr class="bg-slate-900 text-white font-bold text-sm">
                                <td colspan="4" class="py-3 px-4 text-right">TOTAL TAGIHAN INVOICE (IDR):</td>
                                <td class="py-3 px-4 text-right font-mono text-emerald-400 tabular-nums">
                                    Rp {{ number_format($invoice->total_tagihan_idr, 0, ',', '.') }}
                                </td>
                            </tr>
                            @if((float) ($invoice->deposit_deducted_idr ?? 0) > 0)
                            <tr>
                                <td colspan="4" class="py-2 px-4 text-right text-slate-600 dark:text-slate-300">Potongan Deposit Klien (Escrow):</td>
                                <td class="py-2 px-4 text-right font-mono font-bold text-amber-600 dark:text-amber-400 tabular-nums">
                                    Rp {{ number_format($invoice->deposit_deducted_idr ?? 0, 0, ',', '.') }}
                                </td>
                            </tr>
                            @endif
                            <tr>
                                <td colspan="4" class="py-2 px-4 text-right text-slate-900 dark:text-white">SISA TAGIHAN BELUM LUNAS (IDR):</td>
                                <td class="py-2 px-4 text-right font-mono font-semibold text-rose-600 dark:text-rose-400 tabular-nums">
                                    Rp {{ number_format($invoice->sisa_tagihan_idr ?? $invoice->total_tagihan_idr, 0, ',', '.') }}
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Petunjuk Rekening Pembayaran Resmi -->
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden text-xs">
                <div class="px-5 py-3.5 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center gap-2 font-bold text-slate-900 dark:text-white">
                    <i data-lucide="credit-card" class="w-4 h-4 text-slate-500 dark:text-slate-400"></i>
                    <span>Instruksi Pembayaran Resmi (Bank Transfer)</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-slate-600 dark:text-slate-300">
                    <div class="p-4">
                        <div class="font-bold text-slate-900 dark:text-white">BANK CENTRAL ASIA (BCA)</div>
                        <div class="text-base font-mono font-bold text-slate-800 dark:text-white my-1 tabular-nums">288-8805-333</div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400">Atas Nama: <strong>PT AGUNG TRANS SOLUSINDO</strong></div>
                    </div>
                    <div class="p-4">
                        <div class="font-bold text-slate-900 dark:text-white">BANK MANDIRI</div>
                        <div class="text-base font-mono font-bold text-slate-800 dark:text-white my-1 tabular-nums">118-00156-94481</div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400">Atas Nama: <strong>PT AGUNG TRANS SOLUSINDO</strong></div>
                    </div>
                </div>
                <p class="px-5 py-3 border-t border-black/[0.06] dark:border-white/[0.08] text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed">
                    *Harap sertakan nomor invoice <code class="text-sky-600 dark:text-sky-400 font-mono">{{ $invoice->invoice_number ?? $invoice->invoice_no }}</code> pada berita transfer dan konfirmasikan bukti pembayaran ke tim Finance.
                </p>
            </div>
        </div>

        <!-- Right 1 Col: Metadata & Action Cards -->
        <div class="space-y-6">

            <!-- Status Pembayaran -->
            <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] text-xs">
                <h3 class="font-bold text-slate-900 dark:text-white mb-3 pb-2 border-b border-black/[0.06] dark:border-white/10">Status Pembayaran Tagihan</h3>
                @if($invoice->status === 'PAID')
                    <div class="pl-3 border-l-2 border-emerald-500 text-emerald-800 dark:text-emerald-300 mb-3">
                        <div class="font-bold text-sm mb-1 flex items-center gap-1.5">
                            <i data-lucide="check-check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400"></i>
                            <span>Lunas Terverifikasi</span>
                        </div>
                        <div class="text-[11px] text-slate-600 dark:text-slate-300 space-y-1 mt-1.5">
                            <div>Tanggal Pelunasan: <strong class="tabular-nums">{{ $invoice->paid_at ? $invoice->paid_at->format('d/m/Y H:i') : '-' }}</strong></div>
                            <div>Keterangan: <em>{{ $invoice->catatan_pembayaran ?? 'Pelunasan transfer bank' }}</em></div>
                        </div>
                    </div>
                @else
                    <div class="pl-3 border-l-2 border-amber-500 text-amber-800 dark:text-amber-300 mb-3">
                        <div class="font-bold mb-0.5">Tagihan Belum Lunas</div>
                        <p class="text-[11px] text-amber-700 dark:text-amber-400 leading-relaxed">
                            Invoice jatuh tempo pada <strong class="tabular-nums">{{ $invoice->jatuh_tempo ? $invoice->jatuh_tempo->format('d/m/Y') : '-' }}</strong>.
                        </p>
                    </div>

                    @can('pay', $invoice)
                    <button type="button" @click="showPayModal = true"
                            class="w-full btn-apple-filled !bg-emerald-600 hover:!bg-emerald-700 justify-center">
                        <span>Catat Pelunasan Sekarang</span>
                        <i data-lucide="arrow-right" class="w-4 h-4"></i>
                    </button>
                    @endcan
                @endif
            </div>

            <!-- Rujukan Klien -->
            <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] text-xs">
                <h3 class="font-bold text-slate-900 dark:text-white mb-3 pb-2 border-b border-black/[0.06] dark:border-white/10">Informasi Klien (Importir)</h3>
                <div class="space-y-2.5">
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">Nama Perusahaan</span>
                        <span class="font-bold text-slate-800 dark:text-white text-sm">{{ $invoice->client->name ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">NPWP Importir</span>
                        <span class="font-mono text-slate-700 dark:text-slate-300 tabular-nums">{{ $invoice->client->npwp ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">Kontak PIC</span>
                        <span class="text-slate-700 dark:text-slate-300">{{ $invoice->client->pic_name ?? '-' }} ({{ $invoice->client->phone ?? '-' }})</span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">Alamat</span>
                        <span class="text-slate-600 dark:text-slate-400 leading-relaxed">{{ $invoice->client->address ?? '-' }}</span>
                    </div>
                </div>
            </div>

            <!-- Rujukan Shipment -->
            <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] text-xs">
                <h3 class="font-bold text-slate-900 dark:text-white mb-3 pb-2 border-b border-black/[0.06] dark:border-white/10">Rujukan Operasional Pengiriman</h3>
                <div class="space-y-2.5">
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">Nomor Proyek (Job Order)</span>
                        <a href="{{ $invoice->shipment ? route('core.document.show', $invoice->shipment->id) : '#' }}" 
                           class="font-mono font-bold text-[#0284c7] dark:text-[#38bdf8] hover:underline">
                            {{ $invoice->shipment->project_no ?? $invoice->shipment->shipment_number ?? '-' }}
                        </a>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">Nomor Bill of Lading (B/L)</span>
                        <span class="font-mono text-slate-800 dark:text-slate-200">{{ $invoice->shipment->nomor_bl_awb ?? $invoice->shipment->bl_number ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">Kapal &amp; Voyage</span>
                        <span class="text-slate-700 dark:text-slate-300">{{ $invoice->shipment->nama_kapal ?? '-' }} / {{ $invoice->shipment->voyage_no ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">Rute Pelabuhan</span>
                        <span class="text-slate-600 dark:text-slate-400">{{ $invoice->shipment->pelabuhan_muat ?? '-' }} &rarr; {{ $invoice->shipment->pelabuhan_bongkar ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">Muatan Petikemas</span>
                        <span class="text-slate-700 dark:text-slate-300">{{ $invoice->shipment->nomor_kontainer ?? '1x40HC' }}</span>
                    </div>
                </div>
            </div>

            <!-- Pendataan Internal (Akuntansi & Pajak - Tidak Tampil pada Invoice Cetak) -->
            <div class="bg-slate-50 dark:bg-[#1C1C1E] p-5 rounded-2xl border border-dashed border-black/15 dark:border-white/15 text-xs">
                <div class="pb-2 mb-3 border-b border-black/[0.06] dark:border-white/10">
                    <h3 class="font-bold text-slate-900 dark:text-white">Pendataan Internal</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Hanya untuk pembukuan &amp; pajak (tidak tampil di invoice)</p>
                </div>
                <div class="space-y-2 font-mono text-[11px]">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-sans text-slate-500 dark:text-slate-400">Klasifikasi Invoice</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $invoice->invoice_type ?? 'JASA' }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-sans text-slate-500 dark:text-slate-400">Total Rembes/Talangan</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200 tabular-nums">Rp {{ number_format((float) ($invoice->talangan_pabean_idr ?? 0), 0, ',', '.') }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-sans text-slate-500 dark:text-slate-400">DPP Jasa</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200 tabular-nums">Rp {{ number_format((float) ($invoice->biaya_pelayaran_idr ?? 0) + (float) ($invoice->jasa_ppjk_idr ?? 0) + (float) ($invoice->biaya_trucking_idr ?? 0), 0, ',', '.') }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        @if($invoice->isRembes())
                            <span class="font-sans text-slate-500 dark:text-slate-400">PPN (Tanpa PPN - Rembes)</span>
                            <span class="font-semibold text-slate-600 dark:text-slate-300 tabular-nums">Rp 0</span>
                        @else
                            <span class="font-sans text-slate-500 dark:text-slate-400">PPN ({{ number_format((float) ($invoice->ppn_rate_pct ?? 1.1), 1) }}%)</span>
                            <span class="font-semibold text-sky-700 dark:text-sky-400 tabular-nums">Rp {{ number_format((float) ($invoice->ppn_jasa_idr ?? 0), 0, ',', '.') }}</span>
                        @endif
                    </div>
                    @if((float) ($invoice->pph_amount_idr ?? 0) > 0)
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-sans text-slate-500 dark:text-slate-400">Estimasi {{ $invoice->pph_type ?? 'PPh' }} ({{ number_format((float) ($invoice->pph_rate_pct ?? 0), 1) }}%)</span>
                        <span class="font-semibold text-purple-700 dark:text-purple-400 tabular-nums">Rp {{ number_format((float) $invoice->pph_amount_idr, 0, ',', '.') }}</span>
                    </div>
                    @endif
                    <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-black/[0.06] dark:border-white/10">
                        <span class="font-sans text-slate-500 dark:text-slate-400">Total HPP Tercatat</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200 tabular-nums">Rp {{ number_format((float) ($invoice->hpp_idr ?? 0), 0, ',', '.') }}</span>
                    </div>
                </div>
            </div>

            <!-- Pelaporan Faktur Pajak & Upload e-Faktur Coretax -->
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-3 text-xs">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                        <i data-lucide="file-check-2" class="w-4 h-4 text-[#0284c7]"></i>
                        <span>Faktur Pajak &amp; Coretax</span>
                    </h3>
                    <div class="flex items-center gap-2">
                        @if(auth()->user()?->hasAnyPermission(['tax.view', 'tax.export', 'finance.view', 'accounting.view']) && !in_array($invoice->status, [\App\Models\ClientInvoice::STATUS_DRAFT, \App\Models\ClientInvoice::STATUS_VOID], true) && (float) $invoice->ppn_jasa_idr > 0)
                            <a href="{{ route('finance.tax.export-coretax-xml', ['invoice_id' => $invoice->id]) }}"
                               class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-sky-50 hover:bg-sky-100 dark:bg-sky-950/40 text-[#0284c7] dark:text-[#38bdf8] border border-sky-200 dark:border-sky-800/50 text-[11px] font-semibold">
                                <i data-lucide="file-code-2" class="w-3 h-3 shrink-0"></i>
                                <span>XML Coretax</span>
                            </a>
                        @endif
                        @canany(['tax.view', 'tax.manage', 'tax.export', 'finance.view', 'accounting.view'])
                        <a href="{{ route('finance.tax.index', ['tab' => 'pelaporan_project']) }}" class="text-[11px] font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline">Buka Pajak</a>
                        @endcanany
                    </div>
                </div>
                <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse(($invoice->taxInvoices ?? collect()) as $invTax)
                        <div class="py-2.5 first:pt-0 last:pb-0 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono font-bold text-slate-900 dark:text-white">{{ $invTax->nomor_faktur_pajak ?: 'Draft Faktur' }}</span>
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-sky-100 text-sky-800 dark:bg-sky-950/50 dark:text-sky-300">{{ $invTax->status_label }}</span>
                            </div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">Masa: {{ $invTax->masa_pajak ?? '-' }} &bull; PPN: Rp {{ number_format((float) $invTax->ppn_idr, 0, ',', '.') }}</div>
                            @if($invTax->efaktur_file_path)
                                <a href="{{ route('finance.tax.project-faktur.download', $invTax->id) }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300 hover:underline">
                                    <i data-lucide="download" class="w-3 h-3"></i>
                                    <span>{{ $invTax->efaktur_file_name ?: 'Unduh e-Faktur Coretax' }}</span>
                                </a>
                            @endif
                        </div>
                    @empty
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 py-1">Belum ada faktur pajak Coretax tertaut untuk invoice ini.</p>
                    @endforelse
                </div>

                @if(auth()->user()?->hasAnyPermission(['tax.manage', 'finance.manage', 'accounting.manage']))
                    <form action="{{ route('finance.tax.project-faktur.store') }}" method="POST" enctype="multipart/form-data" class="pt-3 border-t border-black/[0.06] dark:border-white/10 space-y-2.5">
                        @csrf
                        <input type="hidden" name="shipment_id" value="{{ $invoice->shipment_id }}">
                        <input type="hidden" name="client_invoice_id" value="{{ $invoice->id }}">
                        <input type="hidden" name="tax_direction" value="KELUARAN">
                        <input type="text" name="nomor_faktur_pajak" aria-label="Nomor Faktur Pajak atau NSFP Coretax" placeholder="No. Faktur Pajak / NSFP Coretax"
                               class="w-full px-3 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-[11px]">
                        <input type="file" name="efaktur_file" aria-label="Upload file e-Faktur Coretax" accept=".pdf,.xml,.csv,.xlsx,.xls,.jpg,.jpeg,.png"
                               class="w-full text-[11px] text-slate-600 dark:text-slate-300 file:mr-2 file:py-1 file:px-2.5 file:rounded-md file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] dark:file:text-[#38bdf8] cursor-pointer">
                        <button type="submit" class="btn-apple-filled w-full !h-9 sm:!h-8 !text-[11px] cursor-pointer">
                            Catat &amp; Upload e-Faktur Coretax
                        </button>
                    </form>
                @endif
            </div>

        </div>

    </div>

    <!-- Modal Catat Pelunasan Pembayaran -->
    <div x-show="showPayModal" 
         class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog" 
         aria-modal="true" 
         aria-labelledby="pay-modal-title"
         x-cloak>
        <!-- Independent Backdrop -->
        <div x-show="showPayModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/60 dark:bg-black/80"
             @click="showPayModal = false"
             aria-hidden="true"></div>

        <!-- Dialog Shell -->
        <div x-show="showPayModal"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             class="relative z-10 bg-white dark:bg-[#1C1C1E] w-full rounded-t-[28px] sm:rounded-3xl max-w-lg max-h-[92vh] flex flex-col overflow-hidden shadow-2xl border border-slate-200/80 dark:border-white/10 text-xs">
            
            <!-- Mobile Grab Handle -->
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto mt-3 mb-1"></div>

            <!-- Modal Header -->
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-white/10">
                <div>
                    <h3 id="pay-modal-title" class="font-bold text-slate-900 dark:text-white text-sm sm:text-base">Pencatatan Pelunasan Invoice</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Konfirmasi penerimaan pembayaran piutang klien (AR)</p>
                </div>
                <button type="button" 
                        @click="showPayModal = false" 
                        class="btn-apple-gray !p-2 rounded-full"
                        aria-label="Tutup modal">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('finance.invoices.partial-pay', $invoice->id) }}" method="POST" enctype="multipart/form-data" class="flex flex-col flex-1 overflow-hidden">
                @csrf

                <div class="p-6 space-y-4 overflow-y-auto flex-1">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="pay_invoice_number" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Invoice</label>
                            <input id="pay_invoice_number" type="text" value="{{ $invoice->invoice_number ?? $invoice->invoice_no }}" disabled
                                   class="w-full px-3.5 py-2.5 bg-slate-100 dark:bg-white/5 border border-slate-200 dark:border-white/10 rounded-xl text-slate-600 dark:text-slate-300 font-mono text-xs cursor-not-allowed">
                        </div>

                        <div>
                            <label for="pay_sisa_tagihan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Sisa Tagihan (IDR)</label>
                            <input id="pay_sisa_tagihan" type="text" value="Rp {{ number_format($invoice->sisa_tagihan_idr ?? $invoice->total_tagihan_idr, 0, ',', '.') }}" disabled
                                   class="w-full px-3.5 py-2.5 bg-slate-100 dark:bg-white/5 border border-slate-200 dark:border-white/10 rounded-xl text-slate-900 dark:text-white font-mono font-bold text-xs cursor-not-allowed tabular-nums">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="payment_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Pembayaran *</label>
                            <input type="date" name="payment_date" id="payment_date" value="{{ date('Y-m-d') }}" required
                                   class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors">
                        </div>
                        <div>
                            <label for="partial_pay_amount" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nominal Bayar (Parsial / Penuh / Lebih) *</label>
                            <input type="number" step="any" name="amount" id="partial_pay_amount" value="{{ (float) ($invoice->sisa_tagihan_idr ?? $invoice->total_tagihan_idr) }}" min="1" required
                                   class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs font-mono focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Jika melebihi sisa tagihan, kelebihan bayar otomatis menjadi Deposit Klien.</p>
                        </div>
                    </div>

                    <div>
                        <label for="pay_payment_proof" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Bukti Pembayaran (PDF/Gambar Opsional)</label>
                        <input id="pay_payment_proof" type="file" name="payment_proof" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] py-1">
                    </div>

                    <div>
                        <label for="account_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Rekening Bank Tujuan Penerimaan *</label>
                        <select name="account_id" id="account_id" required
                                class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors font-medium">
                            @if(isset($bankAccounts) && $bankAccounts->isNotEmpty())
                                @foreach($bankAccounts as $acc)
                                    <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->bank }} - {{ $acc->account_no }})</option>
                                @endforeach
                            @else
                                <option value="">Bank Central Asia (BCA) Operasional</option>
                            @endif
                        </select>
                    </div>

                    <div>
                        <label for="notes" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Referensi / Catatan</label>
                        <input type="text" name="notes" id="notes" placeholder="Contoh: Ref Transfer BCA-91823719"
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors">
                    </div>
                </div>

                <!-- Sticky Modal Footer -->
                <div class="px-6 py-4 bg-slate-50 dark:bg-[#252528] border-t border-slate-100 dark:border-white/10 flex items-center justify-end gap-3">
                    <button type="button" @click="showPayModal = false"
                            class="btn-apple-gray">
                        Batal
                    </button>
                    <button type="submit"
                            class="btn-apple-filled !bg-emerald-600 hover:!bg-emerald-700">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span>Konfirmasi Pelunasan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Kirim Email Tagihan Invoice (Divisi Finance) -->
    <div x-show="showSendMailModal" 
         class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         aria-labelledby="show-send-mail-title"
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
                        <h3 id="show-send-mail-title" class="text-sm font-bold text-slate-900 dark:text-white">Kirim Tagihan Invoice Klien Resmi</h3>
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

            <form action="{{ route('finance.invoices.send-email', $invoice->id) }}" method="POST" class="space-y-3.5">
                @csrf
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label for="mail_invoice_number" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Invoice</label>
                        <input id="mail_invoice_number" type="text" value="{{ $invoice->invoice_number ?? $invoice->invoice_no }}" readonly class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10 text-slate-700 dark:text-slate-200 text-xs font-mono font-bold cursor-not-allowed">
                    </div>
                    <div>
                        <label for="mail_total_tagihan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Total Tagihan</label>
                        <input id="mail_total_tagihan" type="text" value="Rp {{ number_format($invoice->total_tagihan ?? $invoice->total_amount ?? 0, 0, ',', '.') }}" readonly class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10 text-emerald-700 dark:text-emerald-400 text-xs font-bold font-mono cursor-not-allowed">
                    </div>
                </div>

                <div>
                    <label for="mail_recipient_email" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Finance Klien Penerima <span class="text-rose-500">*</span></label>
                    <input id="mail_recipient_email" type="email" name="recipient_email" value="{{ $invoice->client?->email }}" required placeholder="finance@klien.com" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    <p class="text-[11px] text-slate-400 mt-1">Dapat disesuaikan ke alamat email departemen AP (Accounts Payable) klien.</p>
                </div>

                <div>
                    <label for="mail_custom_notes" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Tagihan / Batas Jatuh Tempo (Opsional)</label>
                    <textarea id="mail_custom_notes" name="custom_notes" rows="3" placeholder="Informasi tambahan mengenai termin pembayaran atau instruksi transfer..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none"></textarea>
                </div>

                <!-- Info Rekening Bank Otomatis Disertakan -->
                <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/80 dark:border-white/10 space-y-1 text-[11px] text-slate-600 dark:text-slate-300">
                    <div class="flex items-center justify-between font-semibold">
                        <span class="flex items-center gap-1.5 text-slate-800 dark:text-white">
                            <i data-lucide="landmark" class="w-3.5 h-3.5 text-sky-600"></i>
                            <span>Rekening Tujuan Transfer Resmi Terlampir</span>
                        </span>
                        <a href="{{ route('emails.preview.invoice', $invoice->id) }}" target="_blank" class="text-purple-600 dark:text-purple-400 hover:underline font-semibold flex items-center gap-1" rel="noopener noreferrer">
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

    <!-- Modal Tambah Item Invoice (Manual / Pilih dari Pengeluaran Project) -->
    <div x-show="showAddItemModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="add-item-modal-title" class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75" @click="showAddItemModal = false" aria-hidden="true"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 text-xs">
            <div class="flex items-center justify-between pb-2 border-b border-black/5 dark:border-white/10">
                <h3 id="add-item-modal-title" class="text-sm font-bold text-slate-900 dark:text-white">Tambah Item Tagihan</h3>
                <button type="button" @click="showAddItemModal = false" aria-label="Tutup modal tambah item" class="btn-apple-gray !p-1 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>

            @if(!empty($projectExpensesData['expenses']))
            <div class="bg-black/[0.04] dark:bg-white/[0.05] p-1 rounded-2xl grid grid-cols-2 gap-1">
                <button type="button" @click="addTab = 'manual'" :class="addTab === 'manual' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] font-bold' : 'text-slate-600 dark:text-slate-400'" class="py-1.5 px-3 rounded-xl text-xs cursor-pointer">
                    Tambah Item Sendiri / Master
                </button>
                <button type="button" @click="addTab = 'project'" :class="addTab === 'project' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] font-bold' : 'text-slate-600 dark:text-slate-400'" class="py-1.5 px-3 rounded-xl text-xs cursor-pointer">
                    Pilih dari Pengeluaran Project ({{ count($projectExpensesData['expenses']) }})
                </button>
            </div>
            @endif

            <form x-show="addTab === 'manual'" action="{{ route('finance.invoices.items.store', $invoice->id) }}" method="POST" class="space-y-3">
                @csrf
                @if(isset($masterCostItems) && $masterCostItems->isNotEmpty())
                <div>
                    <label for="add_item_master_id" class="block font-semibold mb-1">Ambil Cepat dari Master Biaya (Opsional)</label>
                    <select id="add_item_master_id" x-model="selectedMasterId" @change="fillFromMaster()" class="input-apple !h-9 !text-xs w-full">
                        <option value="">-- Pilih Komponen Master Biaya --</option>
                        @foreach($masterCostItems as $mc)
                            <option value="{{ $mc->id }}">{{ $mc->name }} - Rp {{ number_format($mc->default_price_idr ?? 0, 0, ',', '.') }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div>
                    <label for="add_item_description" class="block font-semibold mb-1">Deskripsi Item *</label>
                    <input id="add_item_description" type="text" name="description" x-model="manualDesc" required class="input-apple !h-9 !text-xs w-full" placeholder="Contoh: Jasa Handling Tambahan / Sewa Gudang">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label for="add_item_qty" class="block font-semibold mb-1">Qty</label>
                        <input id="add_item_qty" type="number" step="any" name="qty" x-model.number="manualQty" min="0.01" class="input-apple !h-9 !text-xs w-full font-mono">
                    </div>
                    <div>
                        <label for="add_item_unit_price" class="block font-semibold mb-1">Harga (IDR) *</label>
                        <input id="add_item_unit_price" type="number" step="any" name="unit_price_idr" x-model.number="manualPrice" required min="0" class="input-apple !h-9 !text-xs w-full font-mono">
                    </div>
                    <div>
                        <label for="add_item_hpp" class="block font-semibold mb-1">HPP Item (IDR)</label>
                        <input id="add_item_hpp" type="number" step="any" name="hpp_idr" x-model.number="manualHpp" min="0" class="input-apple !h-9 !text-xs w-full font-mono">
                    </div>
                </div>
                <div>
                    <label for="add_item_line_kind" class="block font-semibold mb-1">Klasifikasi Pendataan (Internal)</label>
                    <select id="add_item_line_kind" name="line_kind" x-model="manualKind" class="input-apple !h-9 !text-xs w-full">
                        @if(!$invoice->isRembes())
                            <option value="JASA">Jasa (Kena PPN)</option>
                        @endif
                        <option value="REMBES">Rembes (Non-PPN)</option>
                    </select>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Hanya untuk pendataan internal &amp; perhitungan pajak, tidak ditampilkan pada invoice.</p>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAddItemModal = false" class="btn-apple-gray !h-8 !px-3">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-8 !px-4">Simpan Item</button>
                </div>
            </form>

            @if(!empty($projectExpensesData['expenses']))
            <form x-show="addTab === 'project'" action="{{ route('finance.invoices.items.store', $invoice->id) }}" method="POST" class="space-y-3">
                @csrf
                <div class="flex items-center justify-between text-[11px]">
                    <span class="font-semibold text-slate-700 dark:text-slate-300">Centang pengeluaran project yang akan ditambahkan ke invoice ini:</span>
                    <button type="button" @click="selectUnbilledExpenses()" class="px-2.5 py-1 rounded-lg bg-sky-50 dark:bg-sky-950/40 text-[#0284c7] font-semibold cursor-pointer">
                        Pilih yang Belum Ditagih
                    </button>
                </div>
                <div class="max-h-60 overflow-y-auto rounded-xl border border-slate-200 dark:border-white/10 divide-y divide-slate-100 dark:divide-white/5">
                    <template x-for="exp in projectExpenses" :key="exp.uid">
                        <label :for="'add_exp_' + exp.uid" class="flex items-center justify-between gap-2 p-2.5 hover:bg-slate-50 dark:hover:bg-white/[0.03] cursor-pointer">
                            <div class="flex items-start gap-2 min-w-0">
                                <input :id="'add_exp_' + exp.uid" type="checkbox" :value="exp.uid" x-model="selectedExpenseUids" class="mt-0.5 rounded text-[#0284c7]">
                                <div class="min-w-0">
                                    <div class="font-semibold text-slate-800 dark:text-slate-100" x-text="exp.description"></div>
                                    <div class="flex items-center gap-1.5 text-[11px] mt-0.5">
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300" x-text="exp.source_label"></span>
                                        <span :class="exp.line_kind === 'REMBES' ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-sky-500/15 text-sky-700 dark:text-sky-300'" class="px-1.5 py-0.5 rounded font-bold" x-text="exp.line_kind"></span>
                                        <template x-if="exp.already_billed">
                                            <span class="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-semibold" x-text="'Sudah di ' + exp.billed_invoice_no"></span>
                                        </template>
                                    </div>
                                </div>
                            </div>
                            <span class="font-mono font-bold text-slate-900 dark:text-white shrink-0" x-text="'Rp ' + Number(exp.amount || 0).toLocaleString('id-ID')"></span>
                        </label>
                    </template>
                </div>

                <template x-for="(pExp, pIdx) in pickedExpenses" :key="pExp.uid">
                    <div>
                        <input type="hidden" :name="'items[' + pIdx + '][description]'" :value="pExp.description">
                        <input type="hidden" :name="'items[' + pIdx + '][line_kind]'" :value="{{ $invoice->isRembes() ? "'REMBES'" : 'pExp.line_kind' }}">
                        <input type="hidden" :name="'items[' + pIdx + '][qty]'" :value="pExp.qty || 1">
                        <input type="hidden" :name="'items[' + pIdx + '][unit_price_idr]'" :value="pExp.unit_price_idr || pExp.amount">
                        <input type="hidden" :name="'items[' + pIdx + '][hpp_idr]'" :value="pExp.hpp_idr || 0">
                        <input type="hidden" :name="'items[' + pIdx + '][cost_item_id]'" :value="pExp.cost_item_id || ''">
                    </div>
                </template>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAddItemModal = false" class="btn-apple-gray !h-8 !px-3">Batal</button>
                    <button type="submit" :disabled="pickedExpenses.length === 0" class="btn-apple-filled !h-8 !px-4 disabled:opacity-40">
                        Tambahkan Terpilih (<span x-text="pickedExpenses.length"></span>)
                    </button>
                </div>
            </form>
            @endif
        </div>
    </div>

    <!-- Modal Edit Item Invoice -->
    <div x-show="showEditItemModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="edit-item-modal-title" class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75" @click="showEditItemModal = false" aria-hidden="true"></div>
        <div class="relative z-10 w-full sm:max-w-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 space-y-4 text-xs">
            <div class="flex items-center justify-between pb-2 border-b border-black/5 dark:border-white/10">
                <h3 id="edit-item-modal-title" class="text-sm font-bold text-slate-900 dark:text-white">Edit Item Invoice</h3>
                <button type="button" @click="showEditItemModal = false" aria-label="Tutup modal edit item" class="btn-apple-gray !p-1 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form :action="editLineUrl" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div>
                    <label for="edit_item_description" class="block font-semibold mb-1">Deskripsi Item *</label>
                    <input id="edit_item_description" type="text" name="description" x-model="editDesc" required class="input-apple !h-9 !text-xs w-full">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label for="edit_item_qty" class="block font-semibold mb-1">Qty</label>
                        <input id="edit_item_qty" type="number" step="any" name="qty" x-model.number="editQty" min="0.01" required class="input-apple !h-9 !text-xs w-full font-mono">
                    </div>
                    <div>
                        <label for="edit_item_unit_price" class="block font-semibold mb-1">Harga (IDR) *</label>
                        <input id="edit_item_unit_price" type="number" step="any" name="unit_price_idr" x-model.number="editPrice" min="0" required class="input-apple !h-9 !text-xs w-full font-mono">
                    </div>
                    <div>
                        <label for="edit_item_hpp" class="block font-semibold mb-1">HPP Item (IDR)</label>
                        <input id="edit_item_hpp" type="number" step="any" name="hpp_idr" x-model.number="editHpp" min="0" class="input-apple !h-9 !text-xs w-full font-mono">
                    </div>
                </div>
                <div>
                    <label for="edit_item_line_kind" class="block font-semibold mb-1">Klasifikasi Pendataan (Internal)</label>
                    <select id="edit_item_line_kind" name="line_kind" x-model="editKind" class="input-apple !h-9 !text-xs w-full">
                        @if(!$invoice->isRembes())
                            <option value="JASA">Jasa (Kena PPN)</option>
                        @endif
                        <option value="REMBES">Rembes (Non-PPN)</option>
                    </select>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Hanya untuk pendataan internal &amp; perhitungan pajak, tidak ditampilkan pada invoice.</p>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showEditItemModal = false" class="btn-apple-gray !h-8 !px-3">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-8 !px-4">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Revisi Invoice (setelah ada pembayaran) -->
    <div x-show="showReviseModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="revise-invoice-modal-title" class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75" @click="showReviseModal = false" aria-hidden="true"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 text-xs">
            <div class="flex items-center justify-between pb-2 border-b border-black/5 dark:border-white/10">
                <h3 id="revise-invoice-modal-title" class="text-sm font-bold text-slate-900 dark:text-white">Revisi Invoice (Koreksi Pasca Bayar)</h3>
                <button type="button" @click="showReviseModal = false" aria-label="Tutup modal revisi invoice" class="btn-apple-gray !p-1 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form action="{{ route('finance.invoices.revise', $invoice->id) }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label for="revise_reason" class="block font-semibold mb-1">Alasan Revisi *</label>
                    <textarea id="revise_reason" name="revision_reason" required rows="2" class="input-apple !py-1.5 !text-xs w-full" placeholder="Jelaskan alasan koreksi nilai atau item..."></textarea>
                </div>
                <div>
                    <label for="revise_adjustment_amount" class="block font-semibold mb-1">Nominal Penyesuaian (+ tambah / - kurang IDR)</label>
                    <input id="revise_adjustment_amount" type="number" step="any" name="adjustment_amount_idr" value="0" class="input-apple !h-9 !text-xs w-full font-mono">
                </div>
                <div>
                    <label for="revise_description" class="block font-semibold mb-1">Keterangan Penyesuaian</label>
                    <input id="revise_description" type="text" name="description" class="input-apple !h-9 !text-xs w-full" placeholder="Contoh: Koreksi biaya demurrage">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showReviseModal = false" class="btn-apple-gray !h-8 !px-3">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-8 !px-4 !bg-amber-600">Terbitkan Revisi</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Pilih Lampiran Document Project dalam 1 PDF Invoice -->
    <div x-show="showPdfBundleModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="pdf-bundle-modal-title"
         class="fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6">
        <div @click="showPdfBundleModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full max-w-7xl max-h-[92vh] overflow-y-auto rounded-2xl sm:rounded-3xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-2xl border border-black/[0.08] dark:border-white/[0.12]">
            <div class="sticky top-0 z-10 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
                <div class="max-w-4xl mx-auto w-full flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center shrink-0">
                            <i data-lucide="files" class="w-4 h-4"></i>
                        </div>
                        <div class="min-w-0">
                            <h3 id="pdf-bundle-modal-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">
                                Pilih Lampiran Dokumen Project untuk 1 PDF Invoice ({{ $invNumber }})
                            </h3>
                            <p class="text-[12px] text-slate-500 dark:text-slate-400">
                                Centang dokumen apa saja yang ingin digabung ke dalam 1 file PDF Invoice (e-Faktur Coretax, PDF PIB/PEB, berkas upload PIB/PEB, DO, maupun bukti bayar).
                            </p>
                        </div>
                    </div>
                    <button type="button" @click="showPdfBundleModal = false" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 cursor-pointer">
                        Tutup
                    </button>
                </div>
            </div>

            <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-24">
                <form method="GET" action="{{ route('pdf.invoice', $invoice->id) }}" target="_blank" class="max-w-4xl mx-auto w-full space-y-5">
                    @if($invoice->hasJasaItems() || $invoice->hasRembesItems())
                        <div class="rounded-2xl border border-black/[0.06] dark:border-white/10 bg-slate-50/70 dark:bg-white/[0.03] p-4 space-y-2">
                            <span class="block text-xs font-semibold text-slate-800 dark:text-slate-100">Tipe Dokumen PDF Invoice</span>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
                                <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] cursor-pointer">
                                    <input type="radio" name="scope" value="all" checked class="text-[#0284c7] focus:ring-[#0284c7]">
                                    <span class="font-medium text-slate-800 dark:text-slate-100">Gabungan (Semua)</span>
                                </label>
                                @if($invoice->hasJasaItems())
                                    <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] cursor-pointer">
                                        <input type="radio" name="scope" value="jasa" class="text-[#0284c7] focus:ring-[#0284c7]">
                                        <span class="font-medium text-sky-700 dark:text-sky-300">Invoice Jasa Saja</span>
                                    </label>
                                @endif
                                @if($invoice->hasRembesItems())
                                    <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] cursor-pointer">
                                        <input type="radio" name="scope" value="rembes" class="text-[#0284c7] focus:ring-[#0284c7]">
                                        <span class="font-medium text-amber-700 dark:text-amber-300">Invoice Rembes Saja</span>
                                    </label>
                                @endif
                            </div>
                        </div>
                    @endif
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 dark:bg-white/[0.04] border border-black/[0.06] dark:border-white/10 px-4 py-2.5 text-xs">
                        <span class="text-slate-700 dark:text-slate-300">
                            Dipilih: <strong class="font-mono text-[#0284c7]" x-text="selectedAttachments.length"></strong> dari <strong class="font-mono" x-text="allAttachmentKeys.length"></strong> dokumen
                        </span>
                        <div class="flex items-center gap-3">
                            <button type="button" @click="selectAllAttachments()" class="font-semibold text-[#0284c7] hover:underline cursor-pointer">Pilih Semua</button>
                            <button type="button" @click="clearAttachments()" class="font-semibold text-slate-500 hover:underline cursor-pointer">Kosongkan</button>
                        </div>
                    </div>

                    @forelse(($bundleAttachmentGroups ?? []) as $grpKey => $grp)
                        <div class="rounded-2xl border border-slate-200/80 dark:border-white/10 overflow-hidden bg-white dark:bg-[#1C1C1E]">
                            <div class="px-4 py-2.5 bg-slate-50 dark:bg-[#2C2C2E] border-b border-slate-200/70 dark:border-white/10 font-bold text-xs text-slate-800 dark:text-slate-100">
                                {{ $grp['label'] }} ({{ count($grp['items']) }})
                            </div>
                            <div class="divide-y divide-slate-100 dark:divide-white/5">
                                @foreach($grp['items'] as $attItem)
                                    @php $attInputId = 'bundle_att_' . $loop->parent->index . '_' . $loop->index; @endphp
                                    <label for="{{ $attInputId }}" class="flex items-start gap-3 px-4 py-3 hover:bg-sky-50/40 dark:hover:bg-white/[0.03] cursor-pointer">
                                        <input id="{{ $attInputId }}"
                                               type="checkbox"
                                               name="attachments[]"
                                               value="{{ $attItem['key'] }}"
                                               x-model="selectedAttachments"
                                               class="mt-0.5 rounded border-slate-300 text-[#0284c7] focus:ring-[#0284c7]">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="font-semibold text-slate-900 dark:text-white text-xs">{{ $attItem['title'] }}</span>
                                                <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 font-mono text-[11px] uppercase text-slate-600 dark:text-slate-300">
                                                    {{ $attItem['ext'] === 'system_view' ? 'PDF SISTEM' : ($attItem['ext'] === 'coretax_data' ? 'CORETAX' : strtoupper($attItem['ext'])) }}
                                                </span>
                                            </div>
                                            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">{{ $attItem['subtitle'] }}</div>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <div class="rounded-2xl border border-dashed border-slate-300 dark:border-white/15 p-8 text-center text-xs text-slate-500">
                            Belum ada lampiran dokumen project (e-Faktur Coretax / PIB / PEB / Berkas Upload) yang terhubung dengan invoice ini. Anda tetap bisa langsung mengunduh PDF Invoice utama.
                        </div>
                    @endforelse

                    <div class="flex flex-wrap items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="button" @click="showPdfBundleModal = false" class="btn-apple-gray !min-h-[40px] !px-4 cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-tinted !min-h-[40px] !px-4 cursor-pointer">
                            <i data-lucide="eye" class="w-4 h-4 shrink-0"></i>
                            <span>Pratinjau Gabungan</span>
                        </button>
                        <button type="submit" name="download" value="1" class="btn-apple-filled !min-h-[40px] !px-5 cursor-pointer">
                            <i data-lucide="download" class="w-4 h-4 shrink-0"></i>
                            <span>Download 1 PDF Sekarang</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

</div>
@endsection
