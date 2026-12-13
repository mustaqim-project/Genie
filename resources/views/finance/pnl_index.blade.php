@extends('layouts.app')

@section('title', 'Job Profit & Loss (P&L)')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        title="Job Profit &amp; Loss (P&amp;L)"
        subtitle="Analisis profitabilitas per shipment: pendapatan invoice dikurangi seluruh beban DO, TPS, trucking, dan lapangan."
        :breadcrumbs="[
            ['label' => 'Finance & Treasury', 'url' => route('finance.index')],
            ['label' => 'Job Profit & Loss (P&L)'],
        ]"
    >
        <x-slot name="actions">
            <x-action-menu label="Lainnya" size="md" :width="215">
                <a href="{{ route('finance.pnl.export', request()->all()) }}" class="action-menu-item">
                    <i data-lucide="sheet" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                    <span>Export Excel (.xlsx)</span>
                </a>
                <a href="{{ route('finance.deposits.index') }}" class="action-menu-item">
                    <i data-lucide="wallet" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                    <span>Customer Deposits</span>
                </a>
            </x-action-menu>
            <a href="{{ route('finance.invoices.index') }}" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="receipt" class="w-4 h-4 shrink-0"></i>
                <span>Accounts Receivable (AR)</span>
            </a>
        </x-slot>
    </x-module-header>

    {{-- Unified Seamless Metric Strip --}}
    <section aria-label="Ringkasan Profit &amp; Loss"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-5 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 block mb-1">Total Omzet (Jasa + Rembes)</span>
                <div class="text-lg sm:text-xl font-semibold font-mono text-slate-900 dark:text-white tracking-tight tabular-nums">
                    Rp {{ number_format($totalRevenue, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Termasuk Jasa &amp; Rembes Masuk</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 block mb-1">Rincian Rembes Masuk</span>
                <div class="text-lg sm:text-xl font-semibold font-mono tracking-tight tabular-nums {{ ($totalRembes ?? 0) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalRembes ?? 0, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Masuk Omzet (vs Biaya Keluar)</div>
            </div>

            <div class="p-4 sm:p-5">
                <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 block mb-1">Total Biaya Dikeluarkan</span>
                <div class="text-lg sm:text-xl font-semibold font-mono tracking-tight tabular-nums {{ (($totalHpp ?? 0) + $totalCost) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format(($totalHpp ?? 0) + $totalCost, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">HPP + DO + Expense + AP + Rembes</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 block mb-1">Gross / Net Profit</span>
                <div class="text-lg sm:text-xl font-semibold font-mono tracking-tight tabular-nums {{ $totalGrossProfit > 0 ? 'text-emerald-600 dark:text-emerald-400' : ($totalGrossProfit < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white') }}">
                    Rp {{ number_format($totalGrossProfit, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                    {{ $totalGrossProfit >= 0 ? 'Surplus Laba Pekerjaan' : 'Defisit Operasional' }}
                </div>
            </div>

            <div class="p-4 sm:p-5 col-span-2 lg:col-span-1">
                <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 block mb-1">Margin Laba</span>
                <div class="text-lg sm:text-xl font-semibold font-mono text-slate-900 dark:text-white tracking-tight tabular-nums">
                    {{ $avgMarginPct }}%
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Rasio terhadap Omzet Jasa</div>
            </div>
        </div>
    </section>

    <!-- Filter & Pencarian Bar -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 sm:p-5 border border-black/[0.06] dark:border-white/[0.08]">
        <form method="GET" action="{{ route('finance.pnl') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            <div>
                <label for="pnl_client_id" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Pilih Klien</label>
                <select id="pnl_client_id" name="client_id" class="w-full text-xs rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-800 dark:text-white px-3 py-2 focus:ring-[#0284c7] focus:border-[#0284c7]">
                    <option value="">-- Semua Klien --</option>
                    @foreach($clients as $c)
                        <option value="{{ $c->id }}" {{ request('client_id') == $c->id ? 'selected' : '' }}>
                            {{ $c->nama_perusahaan }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="pnl_type" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Layanan</label>
                <select id="pnl_type" name="type" class="w-full text-xs rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-800 dark:text-white px-3 py-2 focus:ring-[#0284c7] focus:border-[#0284c7]">
                    <option value="">-- Semua Jenis --</option>
                    <option value="IMPORT" {{ request('type') == 'IMPORT' ? 'selected' : '' }}>Impor (Import)</option>
                    <option value="EXPORT" {{ request('type') == 'EXPORT' ? 'selected' : '' }}>Ekspor (Export)</option>
                </select>
            </div>

            <div>
                <label for="pnl_date_from" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Periode Dari</label>
                <input id="pnl_date_from" type="date" name="date_from" value="{{ request('date_from') }}" class="w-full text-xs rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-800 dark:text-white px-3 py-2 focus:ring-[#0284c7] focus:border-[#0284c7]">
            </div>

            <div>
                <label for="pnl_date_to" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Periode Sampai</label>
                <input id="pnl_date_to" type="date" name="date_to" value="{{ request('date_to') }}" class="w-full text-xs rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-800 dark:text-white px-3 py-2 focus:ring-[#0284c7] focus:border-[#0284c7]">
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="btn-apple-filled flex-1 !h-9 text-xs flex items-center justify-center gap-1.5">
                    <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                    <span>Terapkan</span>
                </button>
                <a href="{{ route('finance.pnl') }}" aria-label="Reset filter P&amp;L" class="btn-apple-gray !h-9 px-3 text-xs flex items-center justify-center text-slate-500">
                    <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                </a>
            </div>
        </form>
    </div>

    <!-- Tabel Rincian PnL Job Order -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Rincian Profitabilitas Tiap Pekerjaan (Job Order)</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Margin laba otomatis terkalkulasi saat biaya operasional dan invoice diterbitkan</p>
            </div>
            <span class="text-xs font-mono font-semibold text-slate-500 dark:text-slate-400 tabular-nums">
                {{ number_format($shipments->total()) }} Pekerjaan
            </span>
        </div>

        <div class="table-responsive">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-black/[0.06] dark:border-white/[0.08] bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold text-slate-500 dark:text-slate-300">
                        <th class="py-3 px-4">No. Job &amp; Tanggal</th>
                        <th class="py-3 px-4">Klien &amp; Layanan</th>
                        <th class="py-3 px-4">B/L / AWB &amp; No Aju</th>
                        <th class="py-3 px-4 text-right">Total Omzet</th>
                        <th class="py-3 px-4 text-right text-amber-600 dark:text-amber-400">Rembes Masuk</th>
                        <th class="py-3 px-4 text-right">Beban DO</th>
                        <th class="py-3 px-4 text-right">Biaya Lapangan</th>
                        <th class="py-3 px-4 text-right">Total Biaya Keluar</th>
                        <th class="py-3 px-4 text-right">Gross Profit</th>
                        <th class="py-3 px-4 text-center">Margin %</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-slate-700 dark:text-slate-300">
                    @forelse($shipments as $shipment)
                        @php
                            $activeInvs = $shipment->invoices->where('status', '!=', 'VOID');
                            $rev = (float) $activeInvs->sum('total_tagihan_idr');
                            $rembes = (float) $activeInvs->where('invoice_type', 'REMBES')->sum('total_tagihan_idr');
                            $hpp = (float) $activeInvs->sum('hpp_idr');
                            $doCost = (float) ($shipment->biaya_tebus_do_idr ?? 0)
                                + (float) $shipment->doPaymentRequests
                                    ->where('status', 'PAID')
                                    ->where('payment_option', \App\Models\DoPaymentRequest::OPTION_FINANCE_PAY)
                                    ->sum('amount_idr');
                            $paidExpNos = $shipment->expenseRequests->where('status', 'PAID')->pluck('request_no')->filter()->all();
                            $opsCost = (float) $shipment->operationCosts
                                ->reject(fn ($oc) => strtoupper((string) $oc->cost_category) === 'REFUND' || $oc->isGeneratedFromExpenseNos($paidExpNos))
                                ->sum('amount')
                                + (float) $shipment->expenseRequests->where('status', 'PAID')->sum('amount_idr')
                                + (float) $shipment->vendorBills->whereIn('status', ['APPROVED', 'PARTIAL', 'PAID'])->sum('amount');
                            $totCost = $hpp + $doCost + $opsCost;
                            $profit = $rev - $totCost;
                            $margin = $rev > 0 ? round(($profit / $rev) * 100, 1) : ($profit < 0 ? -100 : 0);
                        @endphp
                        <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-4">
                                <span class="font-bold font-mono text-slate-900 dark:text-white">{{ $shipment->project_no ?? 'SHIP-'.$shipment->id }}</span>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">{{ $shipment->created_at ? $shipment->created_at->format('d M Y') : '-' }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $shipment->client->nama_perusahaan ?? 'Non-Client' }}</span>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                    {{ $shipment->type ?? 'IMPORT' }}
                                </div>
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px]">
                                <div class="text-slate-800 dark:text-slate-200">{{ $shipment->bl_number ?? $shipment->m_awb ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $shipment->nomor_aju ?? 'Aju: -' }}</div>
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-semibold text-blue-600 dark:text-blue-400 tabular-nums">
                                Rp {{ number_format($rev, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-semibold text-amber-600 dark:text-amber-400 tabular-nums">
                                Rp {{ number_format($rembes, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono text-slate-600 dark:text-slate-400 tabular-nums">
                                Rp {{ number_format($doCost, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono text-slate-600 dark:text-slate-400 tabular-nums">
                                Rp {{ number_format($opsCost, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-medium text-rose-600 dark:text-rose-400 tabular-nums">
                                Rp {{ number_format($totCost, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-bold tabular-nums {{ $profit >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                Rp {{ number_format($profit, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold font-mono tabular-nums {{ $margin >= 20 ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400' : ($margin >= 5 ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400' : 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-400') }}">
                                    {{ $margin }}%
                                </span>
                            </td>
                            <td class="py-3 px-4 text-center">
                                <x-action-menu :width="195" :title="'Opsi ' . ($shipment->project_no ?? $shipment->id)">
                                    <a href="{{ route('core.traffic.index') }}" class="action-menu-item">
                                        <i data-lucide="truck" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                                        <span>Lihat Biaya Traffic</span>
                                    </a>
                                    <a href="{{ route('finance.invoices.index') }}" class="action-menu-item">
                                        <i data-lucide="receipt" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                                        <span>Lihat Invoice Klien</span>
                                    </a>
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="py-8 text-center text-slate-500 dark:text-slate-400">
                                <i data-lucide="inbox" class="w-8 h-8 mx-auto mb-2 opacity-50"></i>
                                Belum ada data transaksi atau pekerjaan yang cocok dengan filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($shipments->hasPages())
            <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                {{ $shipments->links() }}
            </div>
        @endif
    </div>
</div>
@endsection