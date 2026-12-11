@extends('layouts.app')

@section('title', 'Financial Reports Hub')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Financial Reports Hub"
        subtitle="Cash Flow, AR Aging, Accounts Payable (AP), Expenses, Vendor Payments, Customer Receipts, Outstanding Invoices, Bank Reconciliation & Project Costing."
        :breadcrumbs="[
            ['label' => 'Finance & Treasury', 'url' => route('finance.index')],
            ['label' => 'Financial Reports'],
        ]"
    >
        <x-slot name="actions">
            <form method="GET" action="{{ route('finance.reports') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <input type="date" name="date_from" value="{{ $dateFrom }}" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <input type="date" name="date_to" value="{{ $dateTo }}" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">Filter</button>
            </form>
        </x-slot>
    </x-module-header>

    <!-- Ringkasan 9 Laporan KPI (Horizontal Snap Slider Mobile + Grid Desktop) -->
    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0 sm:gap-4 text-xs">
        <div class="p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10">
            <div class="text-slate-400 font-bold uppercase text-[11px]">1. Cash Flow (In vs Out)</div>
            <div class="text-lg font-semibold font-mono text-emerald-600 mt-1">+Rp {{ number_format($cashIn, 0, ',', '.') }}</div>
            <div class="text-xs font-mono text-rose-600">-Rp {{ number_format($cashOut, 0, ',', '.') }}</div>
        </div>
        <div class="p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10">
            <div class="text-slate-400 font-bold uppercase text-[11px]">2 &amp; 7. Piutang AR / Belum Lunas</div>
            <div class="text-lg font-semibold font-mono text-[#0284c7] mt-1">Rp {{ number_format((float) $outstandingInvoices->sum('sisa_tagihan_idr'), 0, ',', '.') }}</div>
            <div class="text-[11px] text-slate-500">{{ $outstandingInvoices->count() }} Invoice Outstanding</div>
        </div>
        <div class="p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10">
            <div class="text-slate-400 font-bold uppercase text-[11px]">3. Hutang AP Belum Lunas</div>
            <div class="text-lg font-semibold font-mono text-rose-600 mt-1">Rp {{ number_format((float) $apBills->where('status', '!=', 'PAID')->sum('remaining_amount'), 0, ',', '.') }}</div>
            <div class="text-[11px] text-slate-500">{{ $apBills->where('status', '!=', 'PAID')->count() }} Tagihan Vendor</div>
        </div>
        <div class="p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10">
            <div class="text-slate-400 font-bold uppercase text-[11px]">4, 5, 6. Expense &amp; Realisasi</div>
            <div class="text-lg font-semibold font-mono text-slate-900 dark:text-white mt-1">Rp {{ number_format((float) $expenses->where('status', 'PAID')->sum('amount_idr'), 0, ',', '.') }}</div>
            <div class="text-[11px] text-slate-500">Vendor Paid: Rp {{ number_format((float) $vendorPayments->sum('amount'), 0, ',', '.') }}</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <!-- 7. Invoice Belum Lunas + 2. Aging -->
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/10 font-bold text-sm">7. Laporan Invoice Belum Lunas (AR Aging)</div>
            <div class="overflow-x-auto max-h-72">
                <table class="w-full text-left">
                    <thead class="bg-black/[0.02] text-[11px] uppercase text-slate-500">
                        <tr><th class="p-3">No. Invoice</th><th class="p-3">Klien</th><th class="p-3">Jatuh Tempo</th><th class="p-3 text-right">Sisa Tagihan</th></tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05]">
                        @foreach($outstandingInvoices as $inv)
                            <tr>
                                <td class="p-3 font-mono font-bold">{{ $inv->invoice_no }}</td>
                                <td class="p-3">{{ $inv->client?->name ?? '-' }}</td>
                                <td class="p-3 font-mono">{{ $inv->jatuh_tempo?->format('d/m/Y') }}</td>
                                <td class="p-3 text-right font-mono font-bold text-rose-600 tabular-nums">Rp {{ number_format((float) $inv->sisa_tagihan_idr, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 9. Laporan Biaya per Project -->
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/10 font-bold text-sm">9. Laporan Biaya per Project (Lapangan + AP)</div>
            <div class="overflow-x-auto max-h-72">
                <table class="w-full text-left">
                    <thead class="bg-black/[0.02] text-[11px] uppercase text-slate-500">
                        <tr><th class="p-3">Project</th><th class="p-3">Klien</th><th class="p-3 text-right">Ops</th><th class="p-3 text-right">AP</th><th class="p-3 text-right">Total</th></tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05]">
                        @foreach($projectCosts as $pc)
                            <tr>
                                <td class="p-3 font-mono font-bold">{{ $pc['project_no'] }}</td>
                                <td class="p-3">{{ $pc['client'] }}</td>
                                <td class="p-3 text-right font-mono tabular-nums">Rp {{ number_format($pc['ops_cost'], 0, ',', '.') }}</td>
                                <td class="p-3 text-right font-mono tabular-nums">Rp {{ number_format($pc['ap_cost'], 0, ',', '.') }}</td>
                                <td class="p-3 text-right font-mono font-bold tabular-nums">Rp {{ number_format($pc['total_cost'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 8. Rekonsiliasi Bank Summary & 6. Pelunasan Customer -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/10 font-bold text-sm flex justify-between items-center">
                <span>8. Laporan Rekonsiliasi Bank (BCA &amp; Mandiri)</span>
                <a href="{{ route('finance.cash-bank.recon.index') }}" class="text-xs text-[#0284c7] hover:underline">Buka Center</a>
            </div>
            <div class="divide-y divide-black/[0.05]">
                @forelse($reconBatches as $rb)
                    <div class="p-3 flex justify-between">
                        <div><strong>{{ $rb->bank_code }}</strong> ({{ $rb->date_from->format('d/m') }} – {{ $rb->date_to->format('d/m/Y') }})</div>
                        <div class="font-mono">Match: <strong>{{ $rb->matched_count }}/{{ $rb->total_lines }}</strong></div>
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-400">Belum ada batch rekonsiliasi bank.</div>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/10 font-bold text-sm">6. Laporan Pembayaran Customer (Lunas)</div>
            <div class="divide-y divide-black/[0.05] max-h-60 overflow-y-auto">
                @forelse($paidInvoices as $pi)
                    <div class="p-3 flex justify-between">
                        <div><strong class="font-mono">{{ $pi->invoice_no }}</strong> - {{ $pi->client?->name ?? '-' }}</div>
                        <div class="font-mono font-bold text-emerald-600 tabular-nums">Rp {{ number_format((float) $pi->total_tagihan_idr, 0, ',', '.') }}</div>
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-400">Belum ada invoice berstatus lunas.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
