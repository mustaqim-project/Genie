@extends('layouts.app')

@section('title', 'Financial Reports Hub')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Pusat Laporan Keuangan"
        subtitle="Arus kas, piutang AR, hutang AP, expense, pembayaran vendor, penerimaan klien, rekonsiliasi bank, dan biaya proyek."
        :breadcrumbs="[
            ['label' => 'Finance & Treasury', 'url' => route('finance.index')],
            ['label' => 'Laporan Finance'],
        ]"
    >
        <x-slot name="actions">
            <form method="GET" action="{{ route('finance.reports') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <input type="date" name="date_from" aria-label="Tanggal mulai" value="{{ $dateFrom }}" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                <input type="date" name="date_to" aria-label="Tanggal selesai" value="{{ $dateTo }}" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">Filter</button>
            </form>
            <x-action-menu label="Laporan PSAK" size="md" :width="235">
                @can('accounting.view')
                <a href="{{ route('accounting.index', ['tab' => 'pnl']) }}" class="action-menu-item">
                    <i data-lucide="trending-up" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                    <span>Laba Rugi (P&amp;L)</span>
                </a>
                <a href="{{ route('accounting.index', ['tab' => 'balance_sheet']) }}" class="action-menu-item">
                    <i data-lucide="scale" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                    <span>Neraca (Balance Sheet)</span>
                </a>
                <a href="{{ route('accounting.index', ['tab' => 'cash_flow']) }}" class="action-menu-item">
                    <i data-lucide="arrow-left-right" class="w-3.5 h-3.5 text-indigo-600 shrink-0"></i>
                    <span>Arus Kas (PSAK 2)</span>
                </a>
                <a href="{{ route('accounting.index', ['tab' => 'trial_balance']) }}" class="action-menu-item">
                    <i data-lucide="table" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                    <span>Neraca Saldo (Trial Balance)</span>
                </a>
                <div class="action-menu-divider"></div>
                @endcan
                <button type="button" onclick="window.print()" class="action-menu-item">
                    <i data-lucide="printer" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                    <span>Cetak Ringkasan</span>
                </button>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    {{-- Unified Seamless Metric Strip --}}
    @php
        $arSum = (float) $outstandingInvoices->sum('sisa_tagihan_idr');
        $apSum = (float) $apBills->where('status', '!=', 'PAID')->sum('remaining_amount');
        $expPaidSum = (float) $expenses->where('status', 'PAID')->sum('amount_idr');
    @endphp
    <section aria-label="Ringkasan Laporan Keuangan"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <div class="text-slate-500 dark:text-slate-400 font-semibold text-[11px]">Arus Kas (Masuk vs Keluar)</div>
                <div class="text-lg font-semibold font-mono tabular-nums mt-1 {{ $cashIn > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white' }}">+Rp {{ number_format($cashIn, 0, ',', '.') }}</div>
                <div class="text-xs font-mono tabular-nums {{ $cashOut > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-500 dark:text-slate-400' }}">-Rp {{ number_format($cashOut, 0, ',', '.') }}</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-slate-500 dark:text-slate-400 font-semibold text-[11px]">Piutang AR / Belum Lunas</div>
                <div class="text-lg font-semibold font-mono tabular-nums mt-1 {{ $arSum > 0 ? 'text-[#0284c7] dark:text-[#38bdf8]' : 'text-slate-900 dark:text-white' }}">Rp {{ number_format($arSum, 0, ',', '.') }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">{{ $outstandingInvoices->count() }} Invoice Outstanding</div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="text-slate-500 dark:text-slate-400 font-semibold text-[11px]">Hutang AP Belum Lunas</div>
                <div class="text-lg font-semibold font-mono tabular-nums mt-1 {{ $apSum > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">Rp {{ number_format($apSum, 0, ',', '.') }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">{{ $apBills->where('status', '!=', 'PAID')->count() }} Tagihan Vendor</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-slate-500 dark:text-slate-400 font-semibold text-[11px]">Expense &amp; Realisasi Vendor</div>
                <div class="text-lg font-semibold font-mono tabular-nums text-slate-900 dark:text-white mt-1">Rp {{ number_format($expPaidSum, 0, ',', '.') }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">Vendor Paid: Rp {{ number_format((float) $vendorPayments->sum('amount'), 0, ',', '.') }}</div>
            </div>
        </div>
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <!-- Invoice Belum Lunas -->
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] font-bold text-sm text-slate-900 dark:text-white">Invoice Belum Lunas (AR Aging)</div>
            <div class="table-responsive max-h-72">
                <table class="w-full text-left">
                    <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr><th class="p-3">No. Invoice</th><th class="p-3">Klien</th><th class="p-3">Jatuh Tempo</th><th class="p-3 text-right">Sisa Tagihan</th></tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @forelse($outstandingInvoices as $inv)
                            <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02]">
                                <td class="p-3 font-mono font-bold text-slate-900 dark:text-white">{{ $inv->invoice_no }}</td>
                                <td class="p-3 text-slate-700 dark:text-slate-300">{{ $inv->client?->name ?? '-' }}</td>
                                <td class="p-3 font-mono tabular-nums text-slate-600 dark:text-slate-400">{{ $inv->jatuh_tempo?->format('d/m/Y') }}</td>
                                <td class="p-3 text-right font-mono font-bold text-rose-600 dark:text-rose-400 tabular-nums">Rp {{ number_format((float) $inv->sisa_tagihan_idr, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-6 text-center text-slate-500 dark:text-slate-400">Tidak ada invoice belum lunas pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Biaya per Project -->
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] font-bold text-sm text-slate-900 dark:text-white">Biaya per Project (Lapangan + AP)</div>
            <div class="table-responsive max-h-72">
                <table class="w-full text-left">
                    <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr><th class="p-3">Project</th><th class="p-3">Klien</th><th class="p-3 text-right">Ops</th><th class="p-3 text-right">AP</th><th class="p-3 text-right">Total</th></tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @forelse($projectCosts as $pc)
                            <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02]">
                                <td class="p-3 font-mono font-bold text-slate-900 dark:text-white">{{ $pc['project_no'] }}</td>
                                <td class="p-3 text-slate-700 dark:text-slate-300">{{ $pc['client'] }}</td>
                                <td class="p-3 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">Rp {{ number_format($pc['ops_cost'], 0, ',', '.') }}</td>
                                <td class="p-3 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">Rp {{ number_format($pc['ap_cost'], 0, ',', '.') }}</td>
                                <td class="p-3 text-right font-mono font-bold tabular-nums text-slate-900 dark:text-white">Rp {{ number_format($pc['total_cost'], 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-slate-500 dark:text-slate-400">Belum ada biaya proyek tercatat pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Rekonsiliasi Bank & Pelunasan Customer -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] font-bold text-sm text-slate-900 dark:text-white flex justify-between items-center">
                <span>Rekonsiliasi Bank (BCA &amp; Mandiri)</span>
                <a href="{{ route('finance.cash-bank.recon.index') }}" class="text-xs text-[#0284c7] dark:text-[#38bdf8] hover:underline">Buka Center</a>
            </div>
            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                @forelse($reconBatches as $rb)
                    <div class="p-3.5 flex justify-between text-slate-700 dark:text-slate-300">
                        <div><strong class="text-slate-900 dark:text-white">{{ $rb->bank_code }}</strong> ({{ $rb->date_from->format('d/m') }} – {{ $rb->date_to->format('d/m/Y') }})</div>
                        <div class="font-mono tabular-nums">Match: <strong class="text-slate-900 dark:text-white">{{ $rb->matched_count }}/{{ $rb->total_lines }}</strong></div>
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-500 dark:text-slate-400">Belum ada batch rekonsiliasi bank.</div>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] font-bold text-sm text-slate-900 dark:text-white">Pembayaran Customer (Lunas)</div>
            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] max-h-60 overflow-y-auto">
                @forelse($paidInvoices as $pi)
                    <div class="p-3.5 flex justify-between text-slate-700 dark:text-slate-300">
                        <div><strong class="font-mono text-slate-900 dark:text-white">{{ $pi->invoice_no }}</strong> - {{ $pi->client?->name ?? '-' }}</div>
                        <div class="font-mono font-bold text-emerald-600 dark:text-emerald-400 tabular-nums">Rp {{ number_format((float) $pi->total_tagihan_idr, 0, ',', '.') }}</div>
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-500 dark:text-slate-400">Belum ada invoice berstatus lunas.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
