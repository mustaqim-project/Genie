@extends('layouts.app')

@section('title', 'General Ledger (GL) & Financial Reporting')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="{ currentTab: '{{ $activeTab }}' }">

    <x-module-header
        title="General Ledger (GL) & Financial Reporting"
        subtitle="Double-Entry General Ledger, Profit & Loss (PMK 71/2022), Balance Sheet, Trial Balance, AR/AP Aging, dan Job Costing."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Accounting', 'url' => route('accounting.index')],
            ['label' => 'General Ledger (GL)']
        ]"
    >
        <x-slot name="actions">
            <form method="GET" action="{{ route('accounting.index') }}" class="flex items-center gap-2 bg-black/[0.04] dark:bg-white/[0.06] px-3 py-1.5 min-h-[38px] rounded-[10px] border border-black/[0.06] dark:border-white/[0.1] text-xs w-full sm:w-auto">
                <input type="hidden" name="tab" :value="currentTab">
                <span class="text-slate-500 dark:text-slate-400 font-semibold">Periode:</span>
                <input type="date" name="date_from" aria-label="Tanggal mulai periode" value="{{ $dateFrom->format('Y-m-d') }}" class="bg-transparent border-0 font-medium text-slate-700 dark:text-slate-200 focus:ring-0 cursor-pointer text-xs p-0" onchange="this.form.submit()">
                <span class="text-slate-400">s/d</span>
                <input type="date" name="date_to" aria-label="Tanggal akhir periode" value="{{ $dateTo->format('Y-m-d') }}" class="bg-transparent border-0 font-medium text-slate-700 dark:text-slate-200 focus:ring-0 cursor-pointer text-xs p-0" onchange="this.form.submit()">
            </form>

            @canany(['accounting.export', 'accounting.view'])
            <a href="{{ route('accounting.export-ledger', ['date_from' => $dateFrom->format('Y-m-d'), 'date_to' => $dateTo->format('Y-m-d')]) }}"
               class="btn-apple-filled !h-9 !px-4 !text-xs w-full sm:w-auto">
                <i data-lucide="download" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Export Jurnal CSV</span>
            </a>
            @endcanany

            <x-action-menu label="Lainnya" size="md" :width="240">
                @canany(['accounting.export', 'accounting.view'])
                <a href="{{ route('accounting.export-trial-balance', ['date_from' => $dateFrom->format('Y-m-d'), 'date_to' => $dateTo->format('Y-m-d')]) }}" class="action-menu-item">
                    <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true"></i>
                    <span>Export Neraca Saldo CSV</span>
                </a>
                <a href="{{ route('accounting.export-cash-flow', ['date_from' => $dateFrom->format('Y-m-d'), 'date_to' => $dateTo->format('Y-m-d')]) }}" class="action-menu-item">
                    <i data-lucide="arrow-left-right" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true"></i>
                    <span>Export Arus Kas CSV</span>
                </a>
                @endcanany
                <button type="button" onclick="window.print()" class="action-menu-item">
                    <i data-lucide="printer" class="w-3.5 h-3.5 text-slate-500 shrink-0" aria-hidden="true"></i>
                    <span>Cetak Laporan (Print / PDF)</span>
                </button>
                <div class="action-menu-divider"></div>
                <a href="{{ route('accounting.coa.index') }}" class="action-menu-item">
                    <i data-lucide="book-open" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true"></i>
                    <span>Chart of Accounts (COA)</span>
                </a>
                <a href="{{ route('finance.cost-items.index') }}" class="action-menu-item">
                    <i data-lucide="layers" class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true"></i>
                    <span>Cost &amp; Tariff Master</span>
                </a>
                <a href="{{ route('accounting.governance.index') }}" class="action-menu-item">
                    <i data-lucide="landmark" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true"></i>
                    <span>Fixed Assets &amp; Budget</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    {{-- Unified Seamless Metric Strip --}}
    <section aria-label="Ringkasan Akuntansi"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <div class="flex items-center justify-between text-xs font-medium mb-1">
                    <span class="font-semibold text-[11px] text-slate-500 dark:text-slate-400">Pendapatan Usaha</span>
                    <i data-lucide="trending-up" class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" aria-hidden="true"></i>
                </div>
                <div class="text-xl sm:text-2xl font-semibold font-mono text-slate-900 dark:text-white tracking-tight tabular-nums">
                    Rp {{ number_format($totalRevenue, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400 flex items-center justify-between gap-2">
                    <span>Jasa PPJK, Trucking &amp; Handling</span>
                    <span class="font-mono text-slate-500 dark:text-slate-400">4-xxxx</span>
                </div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="flex items-center justify-between text-xs font-medium mb-1">
                    <span class="font-semibold text-[11px] text-slate-500 dark:text-slate-400">Beban Pokok (HPP)</span>
                    <i data-lucide="trending-down" class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" aria-hidden="true"></i>
                </div>
                <div class="text-xl sm:text-2xl font-semibold font-mono tracking-tight tabular-nums {{ ($totalHpp ?? 0) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalHpp, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400 flex items-center justify-between gap-2">
                    <span>DO Pelayaran, Subkon &amp; TPS</span>
                    <span class="font-mono text-slate-500 dark:text-slate-400">5-1xxx</span>
                </div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="flex items-center justify-between text-xs font-medium mb-1">
                    <span class="font-semibold text-[11px] text-slate-500 dark:text-slate-400">Laba Kotor (Gross Profit)</span>
                    <span class="font-mono text-[11px] font-semibold text-slate-600 dark:text-slate-300 tabular-nums">{{ $grossMarginPct }}%</span>
                </div>
                <div class="text-xl sm:text-2xl font-semibold font-mono tracking-tight tabular-nums {{ $grossProfit > 0 ? 'text-emerald-600 dark:text-emerald-400' : ($grossProfit < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white') }}">
                    Rp {{ number_format($grossProfit, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Revenue dikurangi HPP</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="flex items-center justify-between text-xs font-medium mb-1">
                    <span class="font-semibold text-[11px] text-slate-500 dark:text-slate-400">Laba Bersih Berjalan</span>
                    <span class="font-mono text-[11px] font-semibold text-slate-600 dark:text-slate-300 tabular-nums">{{ $netMarginPct }}%</span>
                </div>
                <div class="text-xl sm:text-2xl font-semibold font-mono tracking-tight tabular-nums {{ $netOperatingProfit > 0 ? 'text-indigo-600 dark:text-indigo-400' : ($netOperatingProfit < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white') }}">
                    Rp {{ number_format($netOperatingProfit, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Setelah Beban OPEX</div>
            </div>
        </div>
    </section>

    <!-- Navigation Tabs -->
    <div class="flex flex-wrap items-center gap-4 border-b border-black/[0.08] dark:border-white/[0.1] text-xs font-semibold">
        <button type="button" @click="currentTab = 'pnl'"
                :class="currentTab === 'pnl' ? 'border-[#0284c7] text-[#0284c7] dark:text-[#38bdf8] border-b-2 font-bold pb-2.5' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-white pb-2.5'"
                class="cursor-pointer">
            1. Profit &amp; Loss (P&amp;L)
        </button>
        <button type="button" @click="currentTab = 'balance_sheet'"
                :class="currentTab === 'balance_sheet' ? 'border-[#0284c7] text-[#0284c7] dark:text-[#38bdf8] border-b-2 font-bold pb-2.5' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-white pb-2.5'"
                class="cursor-pointer">
            2. Balance Sheet (Neraca)
        </button>
        <button type="button" @click="currentTab = 'gl'"
                :class="currentTab === 'gl' ? 'border-[#0284c7] text-[#0284c7] dark:text-[#38bdf8] border-b-2 font-bold pb-2.5' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-white pb-2.5'"
                class="cursor-pointer">
            3. General Ledger (GL)
        </button>
        <button type="button" @click="currentTab = 'job_costing'"
                :class="currentTab === 'job_costing' ? 'border-[#0284c7] text-[#0284c7] dark:text-[#38bdf8] border-b-2 font-bold pb-2.5' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-white pb-2.5'"
                class="cursor-pointer">
            4. Job Costing (Margin)
        </button>
        <button type="button" @click="currentTab = 'trial_balance'"
                :class="currentTab === 'trial_balance' ? 'border-[#0284c7] text-[#0284c7] dark:text-[#38bdf8] border-b-2 font-bold pb-2.5' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-white pb-2.5'"
                class="cursor-pointer">
            5. Trial Balance (Neraca Saldo)
        </button>
        <button type="button" @click="currentTab = 'aging'"
                :class="currentTab === 'aging' ? 'border-[#0284c7] text-[#0284c7] dark:text-[#38bdf8] border-b-2 font-bold pb-2.5' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-white pb-2.5'"
                class="cursor-pointer">
            6. AR / AP Aging
        </button>
        <button type="button" @click="currentTab = 'faktur_pajak'"
                :class="currentTab === 'faktur_pajak' ? 'border-[#0284c7] text-[#0284c7] dark:text-[#38bdf8] border-b-2 font-bold pb-2.5' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-white pb-2.5'"
                class="cursor-pointer">
            7. Faktur Pajak Project &amp; Coretax ({{ ($projectTaxInvoices ?? collect())->count() }})
        </button>
        <button type="button" @click="currentTab = 'cash_flow'"
                :class="currentTab === 'cash_flow' ? 'border-[#0284c7] text-[#0284c7] dark:text-[#38bdf8] border-b-2 font-bold pb-2.5' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-white pb-2.5'"
                class="cursor-pointer">
            8. Arus Kas (PSAK 2)
        </button>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 1: LAPORAN LABA RUGI (PROFIT & LOSS STATEMENT) -->
    <!-- ========================================================================= -->
    <div x-show="currentTab === 'pnl'" class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden p-6 text-xs">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 mb-6 border-b border-black/[0.06] dark:border-white/[0.08] gap-2">
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-[#0284c7] dark:text-[#38bdf8]">PT Agung Trans Solusindo &bull; PSAK 1</div>
                <h2 class="font-bold text-sm text-slate-900 dark:text-white mt-0.5">Laporan Laba Rugi Komprehensif (Income Statement)</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Periode: {{ $dateFrom->translatedFormat('d F Y') }} s/d {{ $dateTo->translatedFormat('d F Y') }} &bull; Disajikan dalam Rupiah (IDR)</p>
            </div>
            <span class="px-2.5 py-1 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60 font-bold text-[11px] self-start sm:self-auto tabular-nums">
                Gross Margin: {{ $grossMarginPct }}% | Net Margin: {{ $netMarginPct }}%
            </span>
        </div>

        <div class="space-y-6">
            <!-- 1. PENDAPATAN USAHA -->
            <div>
                <div class="flex items-center justify-between font-bold text-slate-900 dark:text-white pb-2 border-b border-black/[0.08] dark:border-white/[0.1] text-[11px]">
                    <span>I. Pendapatan Usaha Logistik &amp; PPJK (Revenue)</span>
                    <span>Total (IDR)</span>
                </div>
                <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] mt-2">
                    @foreach($revenueAccounts as $acc)
                        <div class="flex items-center justify-between py-2 text-slate-700 dark:text-slate-300 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] px-2 rounded-lg">
                            <span class="font-mono text-slate-500 dark:text-slate-400">{{ $acc->code }} - <span class="text-slate-800 dark:text-slate-200 font-sans font-medium">{{ $acc->name }}</span></span>
                            <span class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($acc->total_amount, 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="flex items-center justify-between pt-3 mt-2 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-sky-800 dark:text-sky-300 text-xs px-2">
                    <span>Total Pendapatan Usaha (A)</span>
                    <span class="font-mono text-sm tabular-nums">Rp {{ number_format($totalRevenue, 0, ',', '.') }}</span>
                </div>
            </div>

            <!-- 2. BEBAN POKOK OPERASIONAL (HPP) -->
            <div>
                <div class="flex items-center justify-between font-bold text-slate-900 dark:text-white pb-2 border-b border-black/[0.08] dark:border-white/[0.1] text-[11px]">
                    <span>II. Beban Pokok Operasional Forwarding (Cost of Goods Sold / HPP)</span>
                    <span>Total (IDR)</span>
                </div>
                <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] mt-2">
                    @foreach($hppAccounts as $acc)
                        <div class="flex items-center justify-between py-2 text-slate-700 dark:text-slate-300 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] px-2 rounded-lg">
                            <span class="font-mono text-slate-500 dark:text-slate-400">{{ $acc->code }} - <span class="text-slate-800 dark:text-slate-200 font-sans font-medium">{{ $acc->name }}</span></span>
                            <span class="font-mono font-semibold text-rose-600 dark:text-rose-400 tabular-nums">Rp {{ number_format($acc->total_amount, 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="flex items-center justify-between pt-3 mt-2 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-rose-800 dark:text-rose-300 text-xs px-2">
                    <span>Total Beban Pokok Forwarding (B)</span>
                    <span class="font-mono text-sm tabular-nums">Rp {{ number_format($totalHpp, 0, ',', '.') }}</span>
                </div>
            </div>

            <!-- LABA KOTOR -->
            <div class="p-4 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-black/[0.06] dark:border-white/10 flex items-center justify-between font-bold text-xs">
                <div>
                    <span class="text-slate-800 dark:text-white text-sm">LABA KOTOR OPERASIONAL (A - B)</span>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-normal tabular-nums">Margin Laba Kotor Usaha: {{ $grossMarginPct }}%</div>
                </div>
                <span class="text-base font-mono font-bold text-emerald-600 dark:text-emerald-400 tabular-nums">
                    Rp {{ number_format($grossProfit, 0, ',', '.') }}
                </span>
            </div>

            <!-- 3. BEBAN USAHA & ADMINISTRASI UMUM (OPEX) -->
            <div>
                <div class="flex items-center justify-between font-bold text-slate-900 dark:text-white pb-2 border-b border-black/[0.08] dark:border-white/[0.1] text-[11px]">
                    <span>III. Beban Usaha &amp; Administrasi Umum (Operating Expenses / OPEX)</span>
                    <span>Total (IDR)</span>
                </div>
                <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] mt-2">
                    @forelse($opexAccounts as $acc)
                        <div class="flex items-center justify-between py-2 text-slate-700 dark:text-slate-300 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] px-2 rounded-lg">
                            <span class="font-mono text-slate-500 dark:text-slate-400">{{ $acc->code }} - <span class="text-slate-800 dark:text-slate-200 font-sans font-medium">{{ $acc->name }}</span></span>
                            <span class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($acc->total_amount, 0, ',', '.') }}</span>
                        </div>
                    @empty
                        <div class="py-2 px-2 text-slate-500 dark:text-slate-400 italic">Belum ada realisasi beban administrasi umum untuk periode ini.</div>
                    @endforelse
                </div>
                <div class="flex items-center justify-between pt-3 mt-2 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-slate-800 dark:text-slate-200 text-xs px-2">
                    <span>Total Beban Operasional Umum (C)</span>
                    <span class="font-mono text-sm tabular-nums">Rp {{ number_format($totalOpex, 0, ',', '.') }}</span>
                </div>
            </div>

            <!-- LABA BERSIH -->
            <div class="p-4 sm:p-5 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border-l-4 border-emerald-500 flex items-center justify-between font-bold">
                <div>
                    <span class="text-sm text-slate-900 dark:text-white">LABA BERSIH OPERASIONAL BERJALAN (NET PROFIT)</span>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-normal">Laba Kotor dikurangi Beban Operasional Umum</div>
                </div>
                <div class="text-right">
                    <span class="text-xl font-mono tabular-nums {{ $netOperatingProfit >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                        Rp {{ number_format($netOperatingProfit, 0, ',', '.') }}
                    </span>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums">Net Margin: {{ $netMarginPct }}%</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 2: NERACA KEUANGAN (BALANCE SHEET - PSAK 1 KLASIFIKASI KORPORASI)    -->
    <!-- ========================================================================= -->
    <div x-show="currentTab === 'balance_sheet'" class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden p-6 text-xs" x-cloak>
        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 mb-6 border-b border-black/[0.06] dark:border-white/[0.08] gap-3">
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-[#0284c7] dark:text-[#38bdf8]">PT Agung Trans Solusindo &bull; PSAK 1</div>
                <h2 class="font-bold text-sm text-slate-900 dark:text-white mt-0.5">Laporan Posisi Keuangan (Balance Sheet)</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Per Tanggal: {{ $dateTo->translatedFormat('d F Y') }} &bull; Disajikan dalam Rupiah (IDR)</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($currentRatio !== null)
                    <span class="inline-flex items-center px-2.5 py-1 rounded-xl bg-slate-100 dark:bg-white/[0.08] text-slate-700 dark:text-slate-200 font-mono font-semibold text-[11px] tabular-nums">
                        Current Ratio: {{ number_format($currentRatio, 2, ',', '.') }}x
                    </span>
                @endif
                @if($debtToEquityRatio !== null)
                    <span class="inline-flex items-center px-2.5 py-1 rounded-xl bg-slate-100 dark:bg-white/[0.08] text-slate-700 dark:text-slate-200 font-mono font-semibold text-[11px] tabular-nums">
                        DER: {{ number_format($debtToEquityRatio, 2, ',', '.') }}x
                    </span>
                @endif
                @if($isBalanceSheetBalanced)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60 font-bold text-[11px]">
                        <i data-lucide="check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400" aria-hidden="true"></i>
                        <span>NERACA SEIMBANG (ASET = KEWAJIBAN + EKUITAS)</span>
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60 font-bold text-[11px] tabular-nums">
                        <i data-lucide="x" class="w-4 h-4 text-rose-600 dark:text-rose-400" aria-hidden="true"></i>
                        <span>SELISIH: Rp {{ number_format($balanceDifference, 2, ',', '.') }}</span>
                    </span>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
            <!-- SISI KIRI: ASET (1-xxxx) -->
            <div class="space-y-5">
                <div class="pb-2 border-b-2 border-slate-900 dark:border-white/30 font-bold text-slate-900 dark:text-white text-xs flex justify-between">
                    <span>ASET (AKTIVA)</span>
                    <span>JUMLAH (IDR)</span>
                </div>

                <div>
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 px-2 mb-1">Aset Lancar (Current Assets)</div>
                    <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @forelse($currentAssets as $acc)
                            <div class="flex items-center justify-between py-2 text-slate-700 dark:text-slate-300 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] px-2 rounded-lg">
                                <span class="font-mono text-slate-500 dark:text-slate-400 text-[11px]">{{ $acc->code }} - <span class="text-slate-800 dark:text-slate-200 font-sans font-medium">{{ $acc->name }}</span></span>
                                <span class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($acc->total_amount, 0, ',', '.') }}</span>
                            </div>
                        @empty
                            <div class="py-2 px-2 text-slate-400 italic">Tidak ada akun aset lancar.</div>
                        @endforelse
                    </div>
                    <div class="flex items-center justify-between pt-2.5 mt-1 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-slate-800 dark:text-slate-200 px-2">
                        <span>Total Aset Lancar</span>
                        <span class="font-mono tabular-nums">Rp {{ number_format($totalCurrentAssets, 0, ',', '.') }}</span>
                    </div>
                </div>

                @if($nonCurrentAssets->isNotEmpty())
                <div>
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 px-2 mb-1">Aset Tidak Lancar (Non-Current Assets)</div>
                    <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @foreach($nonCurrentAssets as $acc)
                            <div class="flex items-center justify-between py-2 text-slate-700 dark:text-slate-300 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] px-2 rounded-lg">
                                <span class="font-mono text-slate-500 dark:text-slate-400 text-[11px]">{{ $acc->code }} - <span class="text-slate-800 dark:text-slate-200 font-sans font-medium">{{ $acc->name }}</span></span>
                                <span class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($acc->total_amount, 0, ',', '.') }}</span>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex items-center justify-between pt-2.5 mt-1 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-slate-800 dark:text-slate-200 px-2">
                        <span>Total Aset Tidak Lancar</span>
                        <span class="font-mono tabular-nums">Rp {{ number_format($totalNonCurrentAssets, 0, ',', '.') }}</span>
                    </div>
                </div>
                @endif

                <div class="p-4 rounded-xl bg-sky-50/70 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-800/50 flex items-center justify-between font-bold text-xs mt-6">
                    <span class="text-sky-900 dark:text-sky-200 font-bold">TOTAL ASET</span>
                    <span class="text-base font-mono text-sky-900 dark:text-sky-200 font-bold tabular-nums">
                        Rp {{ number_format($totalAssets, 0, ',', '.') }}
                    </span>
                </div>
            </div>

            <!-- SISI KANAN: KEWAJIBAN & EKUITAS (2-xxxx & 3-xxxx) -->
            <div class="space-y-6">
                <!-- KEWAJIBAN -->
                <div class="space-y-4">
                    <div class="pb-2 border-b-2 border-slate-900 dark:border-white/30 font-bold text-slate-900 dark:text-white text-xs flex justify-between">
                        <span>KEWAJIBAN &amp; HUTANG (PASIVA)</span>
                        <span>JUMLAH (IDR)</span>
                    </div>

                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 px-2 mb-1">Kewajiban Jangka Pendek (Current Liabilities)</div>
                        <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                            @forelse($currentLiabilities as $acc)
                                <div class="flex items-center justify-between py-2 text-slate-700 dark:text-slate-300 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] px-2 rounded-lg">
                                    <span class="font-mono text-slate-500 dark:text-slate-400 text-[11px]">{{ $acc->code }} - <span class="text-slate-800 dark:text-slate-200 font-sans font-medium">{{ $acc->name }}</span></span>
                                    <span class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($acc->total_amount, 0, ',', '.') }}</span>
                                </div>
                            @empty
                                <div class="py-2 px-2 text-slate-400 italic">Tidak ada akun kewajiban jangka pendek.</div>
                            @endforelse
                        </div>
                        <div class="flex items-center justify-between pt-2.5 mt-1 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-slate-800 dark:text-slate-200 px-2">
                            <span>Total Kewajiban Jangka Pendek</span>
                            <span class="font-mono tabular-nums">Rp {{ number_format($totalCurrentLiabilities, 0, ',', '.') }}</span>
                        </div>
                    </div>

                    @if($nonCurrentLiabilities->isNotEmpty())
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 px-2 mb-1">Kewajiban Jangka Panjang (Non-Current)</div>
                        <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                            @foreach($nonCurrentLiabilities as $acc)
                                <div class="flex items-center justify-between py-2 text-slate-700 dark:text-slate-300 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] px-2 rounded-lg">
                                    <span class="font-mono text-slate-500 dark:text-slate-400 text-[11px]">{{ $acc->code }} - <span class="text-slate-800 dark:text-slate-200 font-sans font-medium">{{ $acc->name }}</span></span>
                                    <span class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($acc->total_amount, 0, ',', '.') }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    <div class="flex items-center justify-between pt-3 mt-2 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-slate-800 dark:text-slate-200 text-xs px-2">
                        <span>Total Kewajiban</span>
                        <span class="font-mono text-sm tabular-nums">Rp {{ number_format($totalLiabilities, 0, ',', '.') }}</span>
                    </div>
                </div>

                <!-- EKUITAS -->
                <div>
                    <div class="pb-2 border-b border-black/[0.1] dark:border-white/[0.15] font-bold text-slate-900 dark:text-white text-[11px] flex justify-between">
                        <span>EKUITAS &amp; MODAL PEMILIK</span>
                        <span>JUMLAH (IDR)</span>
                    </div>

                    <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] mt-2">
                        <div class="flex items-center justify-between py-2 text-slate-700 dark:text-slate-300 px-2">
                            <span class="font-mono text-slate-500 dark:text-slate-400 text-[11px]">3-1100 - <span class="text-slate-800 dark:text-slate-200 font-sans font-medium">Modal Disetor Saham</span></span>
                            <span class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($capitalPaid, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex items-center justify-between py-2 text-slate-700 dark:text-slate-300 px-2">
                            <span class="font-mono text-slate-500 dark:text-slate-400 text-[11px]">3-2100 - <span class="text-slate-800 dark:text-slate-200 font-sans font-medium">Laba Ditahan</span></span>
                            <span class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($retainedEarnings, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex items-center justify-between py-2 text-slate-700 dark:text-slate-300 px-2">
                            <span class="font-mono text-slate-500 dark:text-slate-400 text-[11px]">3-3100 - <span class="text-slate-800 dark:text-slate-200 font-sans font-medium">Laba Periode Berjalan</span></span>
                            <span class="font-mono font-semibold text-emerald-600 dark:text-emerald-400 tabular-nums">Rp {{ number_format($currentEarnings, 0, ',', '.') }}</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-3 mt-2 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-slate-800 dark:text-slate-200 text-xs px-2">
                        <span>Total Ekuitas</span>
                        <span class="font-mono text-sm tabular-nums">Rp {{ number_format($totalEquity, 0, ',', '.') }}</span>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-slate-100 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 flex items-center justify-between font-bold text-xs">
                    <span class="text-slate-900 dark:text-white font-bold">TOTAL KEWAJIBAN &amp; EKUITAS</span>
                    <span class="text-base font-mono text-slate-900 dark:text-white font-bold tabular-nums">
                        Rp {{ number_format($totalLiabilities + $totalEquity, 0, ',', '.') }}
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 3: BUKU BESAR & JURNAL UMUM (GENERAL LEDGER) -->
    <!-- ========================================================================= -->
    <div x-show="currentTab === 'gl'" class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden" x-cloak>
        <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-xs font-bold text-slate-900 dark:text-white">Buku Jurnal Umum Otomatis (General Ledger Entries)</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Seluruh entri double-entry yang dihasilkan otomatis oleh sistem maupun jurnal manual</p>
            </div>
            
            <div class="flex flex-wrap items-center gap-2">
                @canany(['accounting.journal.manage', 'accounting.manage'])
                <button type="button" onclick="document.getElementById('modalManualEntry').classList.remove('hidden')"
                        class="btn-apple-filled">
                    <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                    <span>Buat Jurnal Manual</span>
                </button>
                @endcanany

                <!-- Filter GL -->
                <form method="GET" action="{{ route('accounting.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="tab" value="gl">
                    <select name="account_id" aria-label="Filter akun COA" class="px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs font-medium text-slate-700 dark:text-slate-200 focus:outline-none" onchange="this.form.submit()">
                        <option value="">-- Semua Akun (COA) --</option>
                        @foreach($allCoas as $c)
                            <option value="{{ $c->id }}" {{ request('account_id') == $c->id ? 'selected' : '' }}>
                                {{ $c->code }} - {{ $c->name }}
                            </option>
                        @endforeach
                    </select>
                    <input type="text" name="search" aria-label="Cari memo atau nomor referensi jurnal" value="{{ request('search') }}" placeholder="Cari memo / no ref..."
                           class="px-2.5 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none w-44">
                    <button type="submit" class="btn-apple-gray !h-8 !px-3 !text-xs">
                        Filter
                    </button>
                </form>
            </div>
        </div>

        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="py-3 px-4">Tanggal &amp; Ref Jurnal</th>
                        <th class="py-3 px-4">Keterangan Memo Transaksi</th>
                        <th class="py-3 px-4">Kode &amp; Nama Akun (COA)</th>
                        <th class="py-3 px-4 text-right">Debit (IDR)</th>
                        <th class="py-3 px-4 text-right">Kredit (IDR)</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($journalEntries as $entry)
                        @foreach($entry->lines as $idx => $line)
                            <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors {{ $idx === 0 ? 'border-t-2 border-black/[0.08] dark:border-white/[0.12]' : '' }}">
                                @if($idx === 0)
                                    <td rowspan="{{ $entry->lines->count() }}" class="py-3 px-4 align-top bg-white dark:bg-[#1C1C1E] border-r border-black/[0.06] dark:border-white/[0.08]">
                                        <div class="font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $entry->entry_date ? $entry->entry_date->format('d/m/Y') : '-' }}</div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">JU-{{ substr($entry->id, 0, 8) }}</div>
                                        <span class="inline-block mt-1 px-1.5 py-0.5 rounded text-[11px] font-bold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300">
                                            {{ $entry->source_type }}
                                        </span>
                                    </td>
                                    <td rowspan="{{ $entry->lines->count() }}" class="py-3 px-4 align-top bg-white dark:bg-[#1C1C1E] border-r border-black/[0.06] dark:border-white/[0.08] text-slate-700 dark:text-slate-300 leading-relaxed">
                                        <div class="font-medium text-slate-900 dark:text-white">{{ $entry->memo }}</div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Dicatat: {{ $entry->postedBy?->name ?? 'System Auto' }}</div>
                                    </td>
                                @endif
                                <td class="py-2.5 px-4 font-mono">
                                    <span class="font-bold text-slate-700 dark:text-slate-200">{{ $line->account?->code ?? '-' }}</span>
                                    <span class="text-slate-500 dark:text-slate-400 font-sans text-[11px] ml-1">{{ $line->account?->name ?? '-' }}</span>
                                </td>
                                <td class="py-2.5 px-4 text-right font-mono font-semibold tabular-nums {{ $line->debit > 0 ? 'text-slate-900 dark:text-white' : 'text-slate-300 dark:text-slate-600' }}">
                                    {{ $line->debit > 0 ? 'Rp ' . number_format($line->debit, 0, ',', '.') : '-' }}
                                </td>
                                <td class="py-2.5 px-4 text-right font-mono font-semibold tabular-nums {{ $line->credit > 0 ? 'text-slate-900 dark:text-white' : 'text-slate-300 dark:text-slate-600' }}">
                                    {{ $line->credit > 0 ? 'Rp ' . number_format($line->credit, 0, ',', '.') : '-' }}
                                </td>
                                @if($idx === 0)
                                    <td rowspan="{{ $entry->lines->count() }}" class="py-3 px-4 align-top bg-white dark:bg-[#1C1C1E] text-center">
                                        @if($entry->is_balanced)
                                            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300">Balanced</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-rose-100 dark:bg-rose-950/50 text-rose-800 dark:text-rose-300">Unbalanced</span>
                                        @endif
                                    </td>
                                    <td rowspan="{{ $entry->lines->count() }}" class="py-3 px-4 align-top bg-white dark:bg-[#1C1C1E] text-center">
                                        @if($entry->source_type !== 'REVERSAL')
                                            @canany(['accounting.journal.manage', 'accounting.manage'])
                                            <form action="{{ route('accounting.reverse', $entry->id) }}" method="POST" data-confirm="Buat jurnal pembalik (Reversal) untuk entri ini?">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/40 hover:bg-amber-100 dark:hover:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60 font-semibold text-[11px] cursor-pointer">
                                                    Balik Jurnal
                                                </button>
                                            </form>
                                            @else
                                            <span class="text-[11px] text-slate-400 font-mono">POSTED</span>
                                            @endcanany
                                        @else
                                            <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">REVERSAL</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-500 dark:text-slate-400">
                                Belum ada entri jurnal akuntansi pada periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($journalEntries->hasPages())
            <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                {{ $journalEntries->links() }}
            </div>
        @endif
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 4: JOB COSTING & PROFIT MARGIN PER SHIPMENT -->
    <!-- ========================================================================= -->
    <div x-show="currentTab === 'job_costing'" class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden" x-cloak>
        <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
            <div>
                <h2 class="text-xs font-bold text-slate-900 dark:text-white">Analisis Job Costing &amp; Profit Margin per Pengiriman (Shipment)</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Perbandingan riil antara pendapatan jasa forwarding vs beban langsung vendor per order</p>
            </div>
            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">20 Order Pengiriman Terbaru</span>
        </div>

        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="py-3 px-4">Shipment &amp; Aju Dokumen</th>
                        <th class="py-3 px-4">Nama Importir / Klien</th>
                        <th class="py-3 px-4 text-right">Revenue Jasa (IDR)</th>
                        <th class="py-3 px-4 text-right">Beban Vendor HPP (IDR)</th>
                        <th class="py-3 px-4 text-right">Gross Margin (IDR)</th>
                        <th class="py-3 px-4 text-center">Margin (%)</th>
                        <th class="py-3 px-4">Faktur Pajak &amp; Coretax</th>
                        <th class="py-3 px-4 text-center">Status Keuangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($shipments as $sh)
                        <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-4 font-mono">
                                <div class="font-bold text-[#0284c7] dark:text-[#38bdf8]">{{ $sh['number'] }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-sans">Aju: {{ $sh['aju'] }} ({{ $sh['doc_type'] }})</div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-800 dark:text-slate-200">{{ $sh['client'] }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">Tahap: {{ $sh['status'] }}</div>
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-semibold text-slate-900 dark:text-white tabular-nums">
                                Rp {{ number_format($sh['revenue'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-semibold text-rose-600 dark:text-rose-400 tabular-nums">
                                Rp {{ number_format($sh['cost'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-bold tabular-nums {{ $sh['margin_idr'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                Rp {{ number_format($sh['margin_idr'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-center">
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold font-mono tabular-nums {{ $sh['margin_pct'] >= 20 ? 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300' : ($sh['margin_pct'] > 0 ? 'bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300' : 'bg-rose-100 dark:bg-rose-950/50 text-rose-800 dark:text-rose-300') }}">
                                    {{ $sh['margin_pct'] }}%
                                </span>
                            </td>
                            <td class="py-3 px-4 text-xs">
                                @if(($sh['tax_count'] ?? 0) > 0)
                                    <div class="font-mono font-semibold text-slate-800 dark:text-slate-200">{{ $sh['tax_latest_no'] ?: ($sh['tax_count'] . ' Faktur') }}</div>
                                    <div class="text-[11px] {{ !empty($sh['tax_has_efaktur']) ? 'text-emerald-700 dark:text-emerald-400 font-semibold' : 'text-amber-700 dark:text-amber-400' }}">
                                        {{ $sh['tax_latest_status'] ?? 'DRAFT' }}{{ !empty($sh['tax_has_efaktur']) ? ' • e-Faktur Coretax' : '' }}
                                    </div>
                                @else
                                    <button type="button" @click="currentTab = 'faktur_pajak'" class="text-[11px] font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline cursor-pointer">
                                        + Catat Faktur
                                    </button>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center">
                                @if($sh['health'] === 'HEALTHY')
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300">Sangat Sehat</span>
                                @elseif($sh['health'] === 'LOW_MARGIN')
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300">Margin Rendah</span>
                                @elseif($sh['health'] === 'LOSS')
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-rose-100 dark:bg-rose-950/50 text-rose-800 dark:text-rose-300">Rugi</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300">Belum Ditagihkan</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-slate-500 dark:text-slate-400">Belum ada data shipment untuk dianalisis.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 5: NERACA SALDO (TRIAL BALANCE)                                       -->
    <!-- ========================================================================= -->
    <div x-show="currentTab === 'trial_balance'" x-cloak class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden p-6 text-xs">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 mb-4 border-b border-black/[0.06] dark:border-white/[0.08] gap-2">
            <div>
                <h2 class="font-bold text-sm text-slate-900 dark:text-white">Neraca Saldo (Trial Balance)</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Saldo Awal, Mutasi Periode, dan Saldo Akhir per Akun COA</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-1 rounded-xl font-bold text-[11px] {{ $trialBalance['is_balanced'] ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60' : 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60' }}">
                    {{ $trialBalance['is_balanced'] ? 'SEIMBANG (Debit = Kredit)' : 'TIDAK SEIMBANG' }}
                </span>
                <a href="{{ route('accounting.export-trial-balance', ['date_from' => $dateFrom->format('Y-m-d'), 'date_to' => $dateTo->format('Y-m-d')]) }}"
                   class="btn-apple-gray !h-8 !px-3 !text-[11px]">
                    Export CSV
                </a>
            </div>
        </div>

        <div class="table-responsive">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-500 dark:text-slate-300 text-[11px] border-b border-black/[0.06] dark:border-white/[0.08]">
                        <th class="py-2.5 px-3">Kode</th>
                        <th class="py-2.5 px-3">Nama Akun</th>
                        <th class="py-2.5 px-3 text-right">Awal (D)</th>
                        <th class="py-2.5 px-3 text-right">Awal (K)</th>
                        <th class="py-2.5 px-3 text-right">Mutasi (D)</th>
                        <th class="py-2.5 px-3 text-right">Mutasi (K)</th>
                        <th class="py-2.5 px-3 text-right">Akhir (D)</th>
                        <th class="py-2.5 px-3 text-right">Akhir (K)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] font-mono text-[11px] tabular-nums">
                    @forelse($trialBalance['rows'] as $tb)
                    <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02]">
                        <td class="py-2 px-3 text-slate-500 dark:text-slate-400">{{ $tb['code'] }}</td>
                        <td class="py-2 px-3 font-sans font-medium text-slate-800 dark:text-slate-200">{{ $tb['name'] }}</td>
                        <td class="py-2 px-3 text-right text-slate-700 dark:text-slate-300">{{ number_format($tb['opening_debit'], 0, ',', '.') }}</td>
                        <td class="py-2 px-3 text-right text-slate-700 dark:text-slate-300">{{ number_format($tb['opening_credit'], 0, ',', '.') }}</td>
                        <td class="py-2 px-3 text-right text-sky-700 dark:text-sky-400">{{ number_format($tb['period_debit'], 0, ',', '.') }}</td>
                        <td class="py-2 px-3 text-right text-rose-700 dark:text-rose-400">{{ number_format($tb['period_credit'], 0, ',', '.') }}</td>
                        <td class="py-2 px-3 text-right font-bold text-slate-900 dark:text-white">{{ number_format($tb['ending_debit'], 0, ',', '.') }}</td>
                        <td class="py-2 px-3 text-right font-bold text-slate-900 dark:text-white">{{ number_format($tb['ending_credit'], 0, ',', '.') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="py-8 text-center font-sans text-slate-500 dark:text-slate-400">Belum ada mutasi jurnal pada periode ini.</td></tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-slate-50 dark:bg-[#2C2C2E] font-bold font-mono text-[11px] border-t-2 border-black/[0.08] dark:border-white/[0.1] tabular-nums">
                    <tr>
                        <td colspan="2" class="py-2.5 px-3 font-sans text-slate-900 dark:text-white">TOTAL NERACA SALDO</td>
                        <td class="py-2.5 px-3 text-right text-slate-900 dark:text-white">{{ number_format($trialBalance['totals']['opening_debit'], 0, ',', '.') }}</td>
                        <td class="py-2.5 px-3 text-right text-slate-900 dark:text-white">{{ number_format($trialBalance['totals']['opening_credit'], 0, ',', '.') }}</td>
                        <td class="py-2.5 px-3 text-right text-slate-900 dark:text-white">{{ number_format($trialBalance['totals']['period_debit'], 0, ',', '.') }}</td>
                        <td class="py-2.5 px-3 text-right text-slate-900 dark:text-white">{{ number_format($trialBalance['totals']['period_credit'], 0, ',', '.') }}</td>
                        <td class="py-2.5 px-3 text-right text-sky-800 dark:text-sky-300">{{ number_format($trialBalance['totals']['ending_debit'], 0, ',', '.') }}</td>
                        <td class="py-2.5 px-3 text-right text-sky-800 dark:text-sky-300">{{ number_format($trialBalance['totals']['ending_credit'], 0, ',', '.') }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 6: AGING PIUTANG (AR) & HUTANG (AP)                                   -->
    <!-- ========================================================================= -->
    <div x-show="currentTab === 'aging'" x-cloak class="space-y-6 text-xs">
        <!-- AR Aging -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden p-6">
            <div class="flex items-center justify-between pb-4 mb-4 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div>
                    <h2 class="font-bold text-sm text-slate-900 dark:text-white">Analisis Umur Piutang Usaha (AR Aging Schedule)</h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Per tanggal {{ $dateTo->translatedFormat('d F Y') }}</p>
                </div>
                <span class="font-mono font-bold text-sm text-sky-700 dark:text-sky-400 tabular-nums">Total AR: Rp {{ number_format($arAging['buckets']['total'], 0, ',', '.') }}</span>
            </div>
            <div class="table-responsive">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-500 dark:text-slate-300 text-[11px] border-b border-black/[0.06] dark:border-white/[0.08]">
                            <th class="py-2 px-3">Klien</th>
                            <th class="py-2 px-3 text-right">Current</th>
                            <th class="py-2 px-3 text-right">1-30 Hari</th>
                            <th class="py-2 px-3 text-right">31-60 Hari</th>
                            <th class="py-2 px-3 text-right">61-90 Hari</th>
                            <th class="py-2 px-3 text-right">&gt; 90 Hari</th>
                            <th class="py-2 px-3 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] font-mono text-[11px] tabular-nums">
                        @forelse($arAging['entities'] as $row)
                        <tr>
                            <td class="py-2 px-3 font-sans font-semibold text-slate-800 dark:text-slate-200">{{ $row['name'] }} ({{ $row['invoice_count'] }})</td>
                            <td class="py-2 px-3 text-right text-slate-700 dark:text-slate-300">{{ number_format($row['current'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-right text-slate-700 dark:text-slate-300">{{ number_format($row['1_30'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-right text-amber-600 dark:text-amber-400">{{ number_format($row['31_60'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-right text-orange-600 dark:text-orange-400">{{ number_format($row['61_90'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-right text-rose-600 dark:text-rose-400 font-bold">{{ number_format($row['over_90'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-right font-bold text-slate-900 dark:text-white">{{ number_format($row['total'], 0, ',', '.') }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="7" class="py-6 text-center font-sans text-slate-500 dark:text-slate-400">Tidak ada piutang belum lunas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- AP Aging -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden p-6">
            <div class="flex items-center justify-between pb-4 mb-4 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div>
                    <h2 class="font-bold text-sm text-slate-900 dark:text-white">Analisis Umur Hutang Vendor (AP Aging Schedule)</h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Per tanggal {{ $dateTo->translatedFormat('d F Y') }}</p>
                </div>
                <span class="font-mono font-bold text-sm text-rose-700 dark:text-rose-400 tabular-nums">Total AP: Rp {{ number_format($apAging['buckets']['total'], 0, ',', '.') }}</span>
            </div>
            <div class="table-responsive">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-500 dark:text-slate-300 text-[11px] border-b border-black/[0.06] dark:border-white/[0.08]">
                            <th class="py-2 px-3">Vendor</th>
                            <th class="py-2 px-3 text-right">Current</th>
                            <th class="py-2 px-3 text-right">1-30 Hari</th>
                            <th class="py-2 px-3 text-right">31-60 Hari</th>
                            <th class="py-2 px-3 text-right">61-90 Hari</th>
                            <th class="py-2 px-3 text-right">&gt; 90 Hari</th>
                            <th class="py-2 px-3 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] font-mono text-[11px] tabular-nums">
                        @forelse($apAging['entities'] as $row)
                        <tr>
                            <td class="py-2 px-3 font-sans font-semibold text-slate-800 dark:text-slate-200">{{ $row['name'] }} ({{ $row['bill_count'] }})</td>
                            <td class="py-2 px-3 text-right text-slate-700 dark:text-slate-300">{{ number_format($row['current'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-right text-slate-700 dark:text-slate-300">{{ number_format($row['1_30'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-right text-amber-600 dark:text-amber-400">{{ number_format($row['31_60'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-right text-orange-600 dark:text-orange-400">{{ number_format($row['61_90'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-right text-rose-600 dark:text-rose-400 font-bold">{{ number_format($row['over_90'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-right font-bold text-slate-900 dark:text-white">{{ number_format($row['total'], 0, ',', '.') }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="7" class="py-6 text-center font-sans text-slate-500 dark:text-slate-400">Tidak ada hutang vendor belum lunas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 7: PELAPORAN FAKTUR PAJAK PER PROJECT & UPLOAD e-FAKTUR CORETAX       -->
    <!-- ========================================================================= -->
    <div x-show="currentTab === 'faktur_pajak'" x-cloak>
        @include('finance.partials._project_tax_invoices_panel', [
            'projectTaxInvoices' => $projectTaxInvoices ?? collect(),
            'projectTaxSummary' => $projectTaxSummary ?? [],
            'availableShipments' => $availableShipments ?? collect(),
            'availableInvoices' => $availableInvoices ?? collect(),
        ])
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 8: LAPORAN ARUS KAS (CASH FLOW STATEMENT - PSAK 2 METODE LANGSUNG)    -->
    <!-- ========================================================================= -->
    <div x-show="currentTab === 'cash_flow'" x-cloak class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden p-6 text-xs space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-black/[0.06] dark:border-white/[0.08] gap-2">
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-[#0284c7] dark:text-[#38bdf8]">PT Agung Trans Solusindo &bull; PSAK 2</div>
                <h2 class="font-bold text-sm text-slate-900 dark:text-white mt-0.5">Laporan Arus Kas (Cash Flow Statement — Metode Langsung)</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Periode: {{ $dateFrom->translatedFormat('d F Y') }} s/d {{ $dateTo->translatedFormat('d F Y') }} &bull; Disajikan dalam Rupiah (IDR)</p>
            </div>
            <a href="{{ route('accounting.export-cash-flow', ['date_from' => $dateFrom->format('Y-m-d'), 'date_to' => $dateTo->format('Y-m-d')]) }}"
               class="btn-apple-gray !h-8 !px-3 !text-[11px] self-start sm:self-auto">
                <i data-lucide="download" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Export Arus Kas CSV</span>
            </a>
        </div>

        <div class="space-y-5">
            <!-- I. Aktivitas Operasi -->
            <div>
                <div class="flex items-center justify-between font-bold text-slate-900 dark:text-white pb-2 border-b border-black/[0.08] dark:border-white/[0.1] text-[11px]">
                    <span>I. Arus Kas dari Aktivitas Operasi (Operating Activities)</span>
                    <span>Jumlah (IDR)</span>
                </div>
                <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] mt-2">
                    @forelse($cashFlow['operating_rows'] ?? [] as $row)
                        <div class="flex items-center justify-between py-2 px-2 text-slate-700 dark:text-slate-300">
                            <span>{{ $row['label'] }}</span>
                            <span class="font-mono font-semibold tabular-nums {{ $row['amount'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                {{ $row['amount'] < 0 ? '(Rp ' . number_format(abs($row['amount']), 0, ',', '.') . ')' : 'Rp ' . number_format($row['amount'], 0, ',', '.') }}
                            </span>
                        </div>
                    @empty
                        <div class="py-2 px-2 text-slate-400 italic">Belum ada mutasi kas aktivitas operasi pada periode ini.</div>
                    @endforelse
                </div>
                <div class="flex items-center justify-between pt-3 mt-2 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-slate-900 dark:text-white px-2">
                    <span>Arus Kas Bersih dari Aktivitas Operasi</span>
                    <span class="font-mono text-sm tabular-nums {{ ($cashFlow['net_operating'] ?? 0) >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                        {{ ($cashFlow['net_operating'] ?? 0) < 0 ? '(Rp ' . number_format(abs($cashFlow['net_operating']), 0, ',', '.') . ')' : 'Rp ' . number_format($cashFlow['net_operating'] ?? 0, 0, ',', '.') }}
                    </span>
                </div>
            </div>

            <!-- II. Aktivitas Investasi -->
            <div>
                <div class="flex items-center justify-between font-bold text-slate-900 dark:text-white pb-2 border-b border-black/[0.08] dark:border-white/[0.1] text-[11px]">
                    <span>II. Arus Kas dari Aktivitas Investasi (Investing Activities)</span>
                    <span>Jumlah (IDR)</span>
                </div>
                <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] mt-2">
                    @forelse($cashFlow['investing_rows'] ?? [] as $row)
                        <div class="flex items-center justify-between py-2 px-2 text-slate-700 dark:text-slate-300">
                            <span>{{ $row['label'] }}</span>
                            <span class="font-mono font-semibold tabular-nums {{ $row['amount'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                {{ $row['amount'] < 0 ? '(Rp ' . number_format(abs($row['amount']), 0, ',', '.') . ')' : 'Rp ' . number_format($row['amount'], 0, ',', '.') }}
                            </span>
                        </div>
                    @empty
                        <div class="py-2 px-2 text-slate-400 italic">Tidak ada aktivitas investasi pada periode ini.</div>
                    @endforelse
                </div>
                <div class="flex items-center justify-between pt-3 mt-2 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-slate-900 dark:text-white px-2">
                    <span>Arus Kas Bersih dari Aktivitas Investasi</span>
                    <span class="font-mono text-sm tabular-nums">Rp {{ number_format($cashFlow['net_investing'] ?? 0, 0, ',', '.') }}</span>
                </div>
            </div>

            <!-- III. Aktivitas Pendanaan -->
            <div>
                <div class="flex items-center justify-between font-bold text-slate-900 dark:text-white pb-2 border-b border-black/[0.08] dark:border-white/[0.1] text-[11px]">
                    <span>III. Arus Kas dari Aktivitas Pendanaan (Financing Activities)</span>
                    <span>Jumlah (IDR)</span>
                </div>
                <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] mt-2">
                    @forelse($cashFlow['financing_rows'] ?? [] as $row)
                        <div class="flex items-center justify-between py-2 px-2 text-slate-700 dark:text-slate-300">
                            <span>{{ $row['label'] }}</span>
                            <span class="font-mono font-semibold tabular-nums {{ $row['amount'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                {{ $row['amount'] < 0 ? '(Rp ' . number_format(abs($row['amount']), 0, ',', '.') . ')' : 'Rp ' . number_format($row['amount'], 0, ',', '.') }}
                            </span>
                        </div>
                    @empty
                        <div class="py-2 px-2 text-slate-400 italic">Tidak ada aktivitas pendanaan pada periode ini.</div>
                    @endforelse
                </div>
                <div class="flex items-center justify-between pt-3 mt-2 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-slate-900 dark:text-white px-2">
                    <span>Arus Kas Bersih dari Aktivitas Pendanaan</span>
                    <span class="font-mono text-sm tabular-nums">Rp {{ number_format($cashFlow['net_financing'] ?? 0, 0, ',', '.') }}</span>
                </div>
            </div>

            <!-- Ringkasan Posisi Kas -->
            <div class="rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-black/[0.06] dark:border-white/10 p-4 space-y-2">
                <div class="flex items-center justify-between text-slate-700 dark:text-slate-300">
                    <span class="font-semibold">Kenaikan / (Penurunan) Bersih Kas &amp; Setara Kas</span>
                    <span class="font-mono font-bold tabular-nums {{ ($cashFlow['net_change'] ?? 0) >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                        {{ ($cashFlow['net_change'] ?? 0) < 0 ? '(Rp ' . number_format(abs($cashFlow['net_change']), 0, ',', '.') . ')' : 'Rp ' . number_format($cashFlow['net_change'] ?? 0, 0, ',', '.') }}
                    </span>
                </div>
                <div class="flex items-center justify-between text-slate-600 dark:text-slate-400">
                    <span>Saldo Kas &amp; Bank Awal Periode</span>
                    <span class="font-mono tabular-nums">Rp {{ number_format($cashFlow['opening_cash'] ?? 0, 0, ',', '.') }}</span>
                </div>
                <div class="flex items-center justify-between pt-2 border-t border-black/[0.08] dark:border-white/[0.1] font-bold text-sm text-slate-900 dark:text-white">
                    <span>SALDO KAS &amp; BANK AKHIR PERIODE</span>
                    <span class="font-mono text-base text-[#0284c7] dark:text-[#38bdf8] tabular-nums">Rp {{ number_format($cashFlow['ending_cash'] ?? 0, 0, ',', '.') }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- MANAJEMEN PERIODE AKUNTANSI (TUTUP BUKU & BUKA KEMBALI PERIODE)           -->
    <!-- ========================================================================= -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden p-6 text-xs space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <h2 class="font-bold text-sm text-slate-900 dark:text-white">Manajemen Periode Akuntansi (Closing &amp; Reopen Period)</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Kunci periode buku bulanan untuk mengkonsolidasi Laba/Rugi ke Laba Ditahan, atau buka kembali periode terkunci (otorisasi Pimpinan).</p>
            </div>
        </div>

        @canany(['accounting.period.manage', 'accounting.manage'])
        <form action="{{ route('accounting.close-period') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-5 gap-3 items-end bg-slate-50 dark:bg-[#2C2C2E]/60 p-4 rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
            @csrf
            <div>
                <label for="close_period_name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Periode *</label>
                <input id="close_period_name" type="text" name="name" required value="{{ now()->format('Y-m') }}" placeholder="Contoh: 2026-11" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-mono text-xs">
            </div>
            <div>
                <label for="close_start_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Mulai *</label>
                <input id="close_start_date" type="date" name="start_date" required value="{{ now()->startOfMonth()->toDateString() }}" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white text-xs">
            </div>
            <div>
                <label for="close_end_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Akhir *</label>
                <input id="close_end_date" type="date" name="end_date" required value="{{ now()->endOfMonth()->toDateString() }}" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white text-xs">
            </div>
            <div>
                <label for="close_notes" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Tutup Buku</label>
                <input id="close_notes" type="text" name="closing_notes" placeholder="Catatan audit..." class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
            </div>
            <div>
                <button type="submit" class="btn-apple-filled w-full !h-9 justify-center cursor-pointer">
                    Tutup Buku Periode
                </button>
            </div>
        </form>
        @endcanany

        <div class="table-responsive">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-500 dark:text-slate-300 text-[11px] border-b border-black/[0.06] dark:border-white/[0.08]">
                        <th class="py-2 px-3">Periode</th>
                        <th class="py-2 px-3">Rentang Tanggal</th>
                        <th class="py-2 px-3">Status</th>
                        <th class="py-2 px-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-[11px]">
                    @forelse($periods ?? [] as $period)
                        <tr>
                            <td class="py-2 px-3 font-mono font-bold text-slate-900 dark:text-white">{{ $period->name }}</td>
                            <td class="py-2 px-3 font-mono text-slate-600 dark:text-slate-300 tabular-nums">
                                {{ $period->start_date ? \Carbon\Carbon::parse($period->start_date)->format('d/m/Y') : '-' }}
                                s/d
                                {{ $period->end_date ? \Carbon\Carbon::parse($period->end_date)->format('d/m/Y') : '-' }}
                            </td>
                            <td class="py-2 px-3">
                                @if($period->is_closed)
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 dark:bg-rose-950/50 text-rose-800 dark:text-rose-300">CLOSED / TERKUNCI</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300">OPEN</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-right">
                                @if($period->is_closed)
                                    @canany(['accounting.period.manage', 'accounting.manage'])
                                    <form action="{{ route('accounting.reopen-period', $period->id) }}" method="POST" class="inline-block" data-confirm="Buka kembali periode buku {{ $period->name }}?">
                                        @csrf
                                        <button type="submit" class="px-3 py-1 rounded-lg bg-amber-100 dark:bg-amber-950/50 hover:bg-amber-200 dark:hover:bg-amber-950/70 text-amber-900 dark:text-amber-300 font-semibold text-[11px] cursor-pointer">
                                            Buka Kembali (Reopen)
                                        </button>
                                    </form>
                                    @endcanany
                                @else
                                    <span class="text-slate-500 dark:text-slate-400 text-[11px]">Aktif Terbuka</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-4 text-center text-slate-500 dark:text-slate-400">Belum ada periode akuntansi yang dicatat.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- Modal Buat Jurnal Manual Double-Entry (Independent Backdrop & Adaptive Bottom Sheet) -->
<div id="modalManualEntry" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="manual-entry-modal-title">
    <div class="fixed inset-0 bg-black/60 dark:bg-black/75" onclick="document.getElementById('modalManualEntry').classList.add('hidden')" aria-hidden="true"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-4xl max-h-[96vh] sm:max-h-[92vh] rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.12] flex flex-col overflow-hidden shadow-2xl text-xs">
        <div class="sm:hidden w-10 h-1 rounded-full bg-black/15 dark:bg-white/20 mx-auto my-2 shrink-0"></div>
        <div class="px-5 py-4 bg-[#F2F2F7]/50 dark:bg-white/[0.02] border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-4 shrink-0">
            <div>
                <h3 id="manual-entry-modal-title" class="text-sm font-bold text-slate-900 dark:text-white mb-0">Buat Jurnal Manual (Double-Entry)</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Total Debit dan Total Kredit wajib seimbang sebelum diposting ke Buku Besar.</p>
            </div>
            <button type="button" onclick="document.getElementById('modalManualEntry').classList.add('hidden')" aria-label="Tutup modal jurnal manual" class="w-8 h-8 rounded-full bg-black/[0.05] dark:bg-white/[0.08] flex items-center justify-center text-slate-500 hover:text-slate-900 dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
            </button>
        </div>

        <form action="{{ route('accounting.manual-entry') }}" method="POST" class="flex-1 overflow-y-auto p-5 pb-24 sm:pb-6 space-y-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="manual_entry_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Jurnal *</label>
                    <input id="manual_entry_date" type="date" name="entry_date" required value="{{ now()->toDateString() }}" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                </div>
                <div class="sm:col-span-2">
                    <label for="manual_entry_memo" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Memo / Keterangan Transaksi *</label>
                    <input id="manual_entry_memo" type="text" name="memo" required placeholder="Contoh: Penyesuaian beban administrasi bank bulan berjalan" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                </div>
            </div>

            <div class="space-y-2" id="manualEntryLinesContainer">
                <div class="grid grid-cols-12 gap-2 font-semibold text-[11px] text-slate-500 dark:text-slate-400 px-1">
                    <div class="col-span-6">Akun COA</div>
                    <div class="col-span-3 text-right">Debit (IDR)</div>
                    <div class="col-span-3 text-right">Kredit (IDR)</div>
                </div>
                @for($lineIdx = 0; $lineIdx < 2; $lineIdx++)
                <div class="grid grid-cols-12 gap-2 items-center manual-entry-line">
                    <div class="col-span-6">
                        <select name="lines[{{ $lineIdx }}][account_id]" aria-label="Akun COA baris jurnal" required class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                            @foreach($allCoas as $c)
                                <option value="{{ $c->id }}">{{ $c->code }} - {{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-span-3">
                        <input type="number" step="any" min="0" name="lines[{{ $lineIdx }}][debit]" aria-label="Nominal Debit (IDR)" value="0" oninput="updateManualEntryTotals()" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-right font-mono text-xs manual-debit">
                    </div>
                    <div class="col-span-3">
                        <input type="number" step="any" min="0" name="lines[{{ $lineIdx }}][credit]" aria-label="Nominal Kredit (IDR)" value="0" oninput="updateManualEntryTotals()" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-right font-mono text-xs manual-credit">
                    </div>
                </div>
                @endfor
            </div>

            <div class="flex items-center justify-between pt-2 border-t border-black/[0.06] dark:border-white/[0.08] text-[11px]">
                <button type="button" onclick="addManualEntryLine()" class="inline-flex items-center gap-1 text-sky-600 dark:text-sky-400 hover:underline font-semibold cursor-pointer">
                    <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                    <span>Tambah Baris Akun</span>
                </button>
                <div class="font-mono font-bold text-slate-700 dark:text-slate-200" id="manualEntryBalanceStatus">
                    Debit: Rp 0 | Kredit: Rp 0
                </div>
            </div>

            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2">
                <button type="button" onclick="document.getElementById('modalManualEntry').classList.add('hidden')" class="btn-apple-gray w-full sm:w-auto">Batal</button>
                <button type="submit" id="manualEntrySubmitBtn" class="btn-apple-filled w-full sm:w-auto">Posting Jurnal Manual</button>
            </div>
        </form>
    </div>
</div>

<script>
let manualLineIndex = 2;
function addManualEntryLine() {
    const container = document.getElementById('manualEntryLinesContainer');
    const firstRow = container ? container.querySelector('.manual-entry-line') : null;
    if (!container || !firstRow) return;
    const clone = firstRow.cloneNode(true);
    clone.querySelector('select').name = 'lines[' + manualLineIndex + '][account_id]';
    const dInput = clone.querySelector('.manual-debit');
    const cInput = clone.querySelector('.manual-credit');
    dInput.name = 'lines[' + manualLineIndex + '][debit]';
    dInput.value = '0';
    cInput.name = 'lines[' + manualLineIndex + '][credit]';
    cInput.value = '0';
    container.appendChild(clone);
    manualLineIndex++;
    updateManualEntryTotals();
}

function updateManualEntryTotals() {
    let debit = 0;
    let credit = 0;
    document.querySelectorAll('.manual-debit').forEach(el => { debit += parseFloat(el.value || 0); });
    document.querySelectorAll('.manual-credit').forEach(el => { credit += parseFloat(el.value || 0); });
    const diff = Math.abs(debit - credit);
    const isBalanced = debit > 0 && diff < 0.05;
    const statusEl = document.getElementById('manualEntryBalanceStatus');
    const submitBtn = document.getElementById('manualEntrySubmitBtn');
    if (statusEl) {
        const badge = debit === 0 && credit === 0
            ? ''
            : (isBalanced ? ' • SEIMBANG' : ' • SELISIH: Rp ' + diff.toLocaleString('id-ID'));
        statusEl.textContent = 'Debit: Rp ' + debit.toLocaleString('id-ID') + ' | Kredit: Rp ' + credit.toLocaleString('id-ID') + badge;
        statusEl.className = 'font-mono font-bold ' + (isBalanced
            ? 'text-emerald-600 dark:text-emerald-400'
            : (debit === 0 && credit === 0 ? 'text-slate-700 dark:text-slate-200' : 'text-rose-600 dark:text-rose-400'));
    }
    if (submitBtn) {
        submitBtn.disabled = !isBalanced;
        submitBtn.classList.toggle('opacity-50', !isBalanced);
        submitBtn.classList.toggle('cursor-not-allowed', !isBalanced);
    }
}

document.addEventListener('DOMContentLoaded', updateManualEntryTotals);
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        document.getElementById('modalManualEntry')?.classList.add('hidden');
    }
});
</script>
@endsection
