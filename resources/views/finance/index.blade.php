@extends('layouts.app')

@section('title', 'Finance & Treasury Overview')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        title="Finance & Treasury"
        subtitle="Pantau piutang klien (AR), hutang vendor (AP), likuiditas kas & bank, dan kepatuhan pajak."
        :breadcrumbs="[['label' => 'Finance & Treasury']]"
    >
        <x-slot name="actions">
            <x-action-menu label="Lainnya" size="md" :width="235">
                <a href="{{ route('finance.cash-bank.index') }}" class="action-menu-item">
                    <i data-lucide="landmark" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                    <span>Cash &amp; Bank</span>
                </a>
                <a href="{{ route('finance.cash-bank.recon.index') }}" class="action-menu-item">
                    <i data-lucide="git-compare" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                    <span>Rekonsiliasi Bank</span>
                </a>
                <a href="{{ route('finance.bills.index') }}" class="action-menu-item">
                    <i data-lucide="receipt" class="w-3.5 h-3.5 text-rose-500 shrink-0"></i>
                    <span>Accounts Payable (AP)</span>
                </a>
                <a href="{{ route('finance.approvals') }}" class="action-menu-item">
                    <i data-lucide="banknote" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i>
                    <span>Expense &amp; Pencairan Kas</span>
                </a>
                <a href="{{ route('finance.deposits.index') }}" class="action-menu-item">
                    <i data-lucide="wallet" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                    <span>Customer Deposits</span>
                </a>
                <a href="{{ route('finance.pnl') }}" class="action-menu-item">
                    <i data-lucide="coins" class="w-3.5 h-3.5 text-purple-600 shrink-0"></i>
                    <span>Job Profit &amp; Loss (P&amp;L)</span>
                </a>
                <div class="action-menu-divider"></div>
                <a href="{{ route('finance.tax.index') }}" class="action-menu-item">
                    <i data-lucide="percent" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                    <span>Pajak &amp; e-Faktur Coretax</span>
                </a>
                <a href="{{ route('finance.reports') }}" class="action-menu-item">
                    <i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-indigo-600 shrink-0"></i>
                    <span>Pusat Laporan Keuangan</span>
                </a>
            </x-action-menu>
            <a href="{{ route('finance.invoices.index') }}" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="file-text" class="w-4 h-4 shrink-0"></i>
                <span>Accounts Receivable (AR)</span>
            </a>
        </x-slot>
    </x-module-header>

    {{-- Unified Seamless Metric Strip --}}
    <section aria-label="Ringkasan Keuangan"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Piutang Berjalan (AR)</span>
                    <i data-lucide="clock" class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" aria-hidden="true"></i>
                </div>
                <div class="mt-1.5 text-xl sm:text-2xl font-semibold font-mono tracking-tight tabular-nums {{ ($totalAr ?? 0) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalAr, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Tagihan klien belum lunas</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Hutang Vendor (AP)</span>
                    <i data-lucide="receipt" class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" aria-hidden="true"></i>
                </div>
                <div class="mt-1.5 text-xl sm:text-2xl font-semibold font-mono tracking-tight tabular-nums {{ ($totalAp ?? 0) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalAp ?? 0, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Kewajiban vendor belum lunas</div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Likuiditas Kas &amp; Bank</span>
                    <i data-lucide="wallet" class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" aria-hidden="true"></i>
                </div>
                <div class="mt-1.5 text-xl sm:text-2xl font-semibold font-mono tracking-tight tabular-nums {{ ($totalCashBank ?? 0) > 0 ? 'text-[#0284c7] dark:text-[#38bdf8]' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalCashBank, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Saldo seluruh rekening aktif</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Billing Pabean Terbayar</span>
                    <i data-lucide="shield-check" class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" aria-hidden="true"></i>
                </div>
                <div class="mt-1.5 text-xl sm:text-2xl font-semibold font-mono tracking-tight tabular-nums {{ ($totalBilling ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalBilling, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">NTPN MPN G3 terverifikasi</div>
            </div>
        </div>
    </section>

    {{-- Navigasi Cepat Modul Finance & Treasury --}}
    <section aria-label="Menu Keuangan Korporasi"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <a href="{{ route('finance.invoices.index') }}" class="p-3.5 hover:bg-black/[0.02] dark:hover:bg-white/[0.03] transition-colors flex items-center gap-2.5">
                <i data-lucide="file-text" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                <span class="font-semibold text-slate-800 dark:text-slate-200 truncate">Piutang (AR)</span>
            </a>
            <a href="{{ route('finance.bills.index') }}" class="p-3.5 hover:bg-black/[0.02] dark:hover:bg-white/[0.03] transition-colors flex items-center gap-2.5">
                <i data-lucide="receipt" class="w-4 h-4 text-rose-500 shrink-0"></i>
                <span class="font-semibold text-slate-800 dark:text-slate-200 truncate">Hutang (AP)</span>
            </a>
            <a href="{{ route('finance.cash-bank.index') }}" class="p-3.5 hover:bg-black/[0.02] dark:hover:bg-white/[0.03] transition-colors flex items-center gap-2.5">
                <i data-lucide="landmark" class="w-4 h-4 text-emerald-600 shrink-0"></i>
                <span class="font-semibold text-slate-800 dark:text-slate-200 truncate">Kas &amp; Bank</span>
            </a>
            <a href="{{ route('finance.approvals') }}" class="p-3.5 hover:bg-black/[0.02] dark:hover:bg-white/[0.03] transition-colors flex items-center justify-between gap-2">
                <span class="flex items-center gap-2 min-w-0">
                    <i data-lucide="banknote" class="w-4 h-4 text-amber-600 shrink-0"></i>
                    <span class="font-semibold text-slate-800 dark:text-slate-200 truncate">Otorisasi</span>
                </span>
                @if(($pendingApprovalsCount ?? 0) > 0)
                    <span class="px-1.5 py-0.5 rounded-full text-[11px] font-mono font-bold bg-amber-500/15 text-amber-700 dark:text-amber-300 tabular-nums">{{ $pendingApprovalsCount }}</span>
                @endif
            </a>
            <a href="{{ route('finance.tax.index') }}" class="p-3.5 hover:bg-black/[0.02] dark:hover:bg-white/[0.03] transition-colors flex items-center gap-2.5">
                <i data-lucide="percent" class="w-4 h-4 text-indigo-600 shrink-0"></i>
                <span class="font-semibold text-slate-800 dark:text-slate-200 truncate">Pajak &amp; e-Faktur</span>
            </a>
            <a href="{{ route('finance.reports') }}" class="p-3.5 hover:bg-black/[0.02] dark:hover:bg-white/[0.03] transition-colors flex items-center gap-2.5">
                <i data-lucide="bar-chart-3" class="w-4 h-4 text-sky-600 shrink-0"></i>
                <span class="font-semibold text-slate-800 dark:text-slate-200 truncate">Pusat Laporan</span>
            </a>
        </div>
    </section>

    {{-- Tabel Daftar Tagihan Shipment Klien --}}
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-bold text-slate-900 dark:text-white text-sm">Daftar Tagihan Shipment Klien</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Penagihan jasa kepabeanan PPJK, trucking, serta penggantian talangan pabean.</p>
            </div>
            <a href="{{ route('finance.invoices.index') }}" class="text-xs font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline inline-flex items-center gap-1 min-h-[44px] sm:min-h-0">
                <span>Kelola Semua Invoice</span>
                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
            </a>
        </div>

        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-500 dark:text-slate-300 font-semibold text-[11px] border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="py-3 px-4">Nomor Invoice &amp; Shipment</th>
                        <th class="py-3 px-4">Nama Importir / Klien</th>
                        <th class="py-3 px-4 text-right">Talangan Pabean (IDR)</th>
                        <th class="py-3 px-4 text-right">Total Tagihan (IDR)</th>
                        <th class="py-3 px-4 text-center">Status Pembayaran</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($invoices as $inv)
                        <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3.5 px-4 font-mono font-semibold text-slate-900 dark:text-white">
                                <a href="{{ route('finance.invoices.show', $inv->id) }}" class="font-bold text-[#0284c7] dark:text-[#38bdf8] hover:underline">
                                    {{ $inv->invoice_number ?? $inv->invoice_no }}
                                </a>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-sans mt-0.5">
                                    Shipment: {{ $inv->shipment?->shipment_number ?? $inv->shipment?->project_no ?? '-' }}
                                </div>
                            </td>
                            <td class="py-3.5 px-4 font-medium text-slate-800 dark:text-slate-200">
                                {{ $inv->client->name ?? '-' }}
                            </td>
                            <td class="py-3.5 px-4 text-right font-mono font-semibold text-slate-700 dark:text-slate-300 tabular-nums">
                                Rp {{ number_format($inv->talangan_pabean_idr ?? 0, 0, ',', '.') }}
                            </td>
                            <td class="py-3.5 px-4 text-right font-mono font-bold text-slate-900 dark:text-white tabular-nums">
                                Rp {{ number_format($inv->total_tagihan_idr ?? 0, 0, ',', '.') }}
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                @if($inv->status === 'PAID')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800/60">
                                        Lunas (PAID)
                                    </span>
                                @elseif($inv->jatuh_tempo && $inv->jatuh_tempo->isPast())
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200/80 dark:border-rose-800/60">
                                        Jatuh Tempo
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/60">
                                        Menunggu Pelunasan
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <a href="{{ route('finance.invoices.show', $inv->id) }}" class="btn-apple-gray !h-8 !px-2.5 !text-[11px]">
                                        <span>Detail</span>
                                    </a>
                                    <x-action-menu :width="190" :title="'Opsi ' . ($inv->invoice_number ?? $inv->invoice_no)">
                                        <a href="{{ route('pdf.invoice', $inv->id) }}" target="_blank" rel="noopener noreferrer" class="action-menu-item">
                                            <i data-lucide="printer" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                                            <span>Cetak PDF Invoice</span>
                                        </a>
                                    </x-action-menu>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 text-center">
                                <div class="max-w-xs mx-auto flex flex-col items-center">
                                    <div class="w-10 h-10 rounded-2xl bg-black/5 dark:bg-white/10 flex items-center justify-center text-slate-400 mb-2">
                                        <i data-lucide="receipt" class="w-5 h-5"></i>
                                    </div>
                                    <p class="text-xs font-semibold text-slate-800 dark:text-white">Belum Ada Invoice Penagihan Aktif</p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Invoice diterbitkan otomatis setelah dokumen pabean dan biaya operasional shipment tervalidasi.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($invoices->hasPages())
            <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                {{ $invoices->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
