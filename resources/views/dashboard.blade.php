@extends('layouts.app')

@section('title', 'Dashboard Operasional & Eksekutif')

@section('content')
@php
    $dashUser = auth()->user();
    $isSuperDash = $dashUser && $dashUser->isSuperAdmin();
    $canDocViewDash = $isSuperDash || ($dashUser && $dashUser->hasPermission('document.view'));
    $canDoViewDash = $isSuperDash || ($dashUser && $dashUser->hasPermission('do.view'));
    $canTrafficViewDash = $isSuperDash || ($dashUser && $dashUser->hasPermission('traffic.view'));
    $canFinancialDash = $isSuperDash || ($dashUser && $dashUser->hasPermission('dashboard.financial'));
    $canFinanceModuleDash = $isSuperDash || ($dashUser && $dashUser->hasAnyPermission(['finance.view', 'finance.manage', 'dashboard.financial', 'accounting.view']));
    $canHrmDash = $isSuperDash || ($dashUser && $dashUser->hasAnyPermission(['hrm.view', 'hrm.manage']));
    $canShipmentsDash = $canDocViewDash || $canDoViewDash || $canTrafficViewDash;
    $canApprovalDash = $isSuperDash || ($dashUser && $dashUser->hasAnyPermission(['approval.view', 'approval.manage', 'finance.ap_approve', 'finance.manage', 'document.approve', 'hrm.manage', 'crm.deal', 'setting.manage']));
    $canCeisaLogDash = $isSuperDash || ($dashUser && $dashUser->hasAnyPermission(['document.view', 'setting.manage']));
    $canCeisaTestDash = $isSuperDash || ($dashUser && $dashUser->hasPermission('setting.manage'));

    $cs = $customsSummary ?? [];
    $tr = $treasuryStats ?? [];
    $att = $attendanceStats ?? [];
    $ov = $overdueMonitor ?? [];
    $pnl = $projectPnl ?? [];

    $finFilters = $tr['filters'] ?? ['period' => 'all', 'from' => '', 'to' => '', 'label' => 'Semua Periode', 'client_id' => '', 'account_id' => ''];
    $hasActiveFinFilter = ($finFilters['period'] ?? 'all') !== 'all'
        || !empty($finFilters['client_id'])
        || !empty($finFilters['account_id']);
@endphp
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    {{-- 1. PAGE HEADER & ACTION MENU --}}
    <x-module-header
        title="Dashboard Operasional"
        subtitle="Ringkasan dokumen PIB/PEB, kas &amp; piutang-hutang, overdue lintas divisi, absensi pegawai, dan PnL proyek."
        badge="CEISA 4.0 Terhubung"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'GENIE', 'url' => route('dashboard')],
            ['label' => 'Dashboard'],
        ]"
    >
        <x-slot name="actions">
            @if($canDocViewDash)
            <a href="{{ route('core.document.index') }}" class="btn-apple-filled">
                <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                <span>Shipment Orders</span>
            </a>
            @endif

            <x-action-menu label="Lainnya" size="md" :width="232" title="Navigasi Cepat">
                @if($canDocViewDash)
                <a href="{{ route('bc20.index') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="file-down" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                    <span>Impor (BC 2.0 PIB)</span>
                </a>
                <a href="{{ route('bc30.index') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="file-up" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                    <span>Ekspor (BC 3.0 PEB)</span>
                </a>
                @endif
                @if($canDoViewDash)
                <a href="{{ route('core.do.index') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="file-check" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                    <span>Delivery Order (DO)</span>
                </a>
                @endif
                @if($canTrafficViewDash)
                <a href="{{ route('core.traffic.index') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="truck" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                    <span>Traffic &amp; Trucking</span>
                </a>
                @endif
                @if($canFinanceModuleDash)
                <div class="action-menu-divider"></div>
                <a href="{{ route('finance.pnl') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="trending-up" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                    <span>Laporan PnL Proyek</span>
                </a>
                <a href="{{ route('finance.cash-bank.index') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="landmark" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                    <span>Kas &amp; Bank</span>
                </a>
                @endif
                @if($canHrmDash)
                <a href="{{ route('hrm.index') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="users" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                    <span>HRM &amp; Absensi</span>
                </a>
                @endif
                <div class="action-menu-divider"></div>
                @if($canApprovalDash)
                <a href="{{ route('approvals.index') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="shield-check" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                    <span>Pusat Persetujuan</span>
                </a>
                @endif
                <a href="{{ route('todos.index', ['scope' => 'my_tasks']) }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="list-checks" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                    <span>Papan To-Do</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    {{-- 2. RINGKASAN PIB / PEB (SELESAI VS BERJALAN) & PENGAPALAN --}}
    @if($canDocViewDash || $canShipmentsDash)
    <section aria-label="Ringkasan dokumen PIB, PEB, dan pengapalan"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            @if($canDocViewDash)
            <a href="{{ route('bc20.index') }}" class="group p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12px] font-medium text-black/55 dark:text-white/55">Impor (PIB BC 2.0)</span>
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-black/25 dark:text-white/25 group-hover:text-[#0284c7] transition-colors"></i>
                </div>
                <div class="text-[26px] font-semibold tabular-nums text-black dark:text-white tracking-tight mt-1">
                    {{ number_format((int) ($cs['pib_total'] ?? $totalBC20)) }}
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11.5px] tabular-nums">
                    <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-400 font-medium">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        <span>{{ (int) ($cs['pib_selesai'] ?? 0) }} Selesai</span>
                    </span>
                    <span class="inline-flex items-center gap-1 text-sky-700 dark:text-sky-400 font-medium">
                        <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                        <span>{{ (int) ($cs['pib_berjalan'] ?? 0) }} Berjalan</span>
                    </span>
                </div>
                @if($canFinancialDash && $totalCifIdr !== null)
                    <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate tabular-nums">
                        CIF Rp {{ number_format($totalCifIdr, 0, ',', '.') }}
                    </div>
                @endif
            </a>

            <a href="{{ route('bc30.index') }}" class="group p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12px] font-medium text-black/55 dark:text-white/55">Ekspor (PEB BC 3.0)</span>
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-black/25 dark:text-white/25 group-hover:text-[#0284c7] transition-colors"></i>
                </div>
                <div class="text-[26px] font-semibold tabular-nums text-black dark:text-white tracking-tight mt-1">
                    {{ number_format((int) ($cs['peb_total'] ?? $totalBC30)) }}
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11.5px] tabular-nums">
                    <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-400 font-medium">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        <span>{{ (int) ($cs['peb_selesai'] ?? 0) }} Selesai</span>
                    </span>
                    <span class="inline-flex items-center gap-1 text-sky-700 dark:text-sky-400 font-medium">
                        <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                        <span>{{ (int) ($cs['peb_berjalan'] ?? 0) }} Berjalan</span>
                    </span>
                </div>
                @if($canFinancialDash && $totalFobIdr !== null)
                    <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate tabular-nums">
                        FOB Rp {{ number_format($totalFobIdr, 0, ',', '.') }}
                    </div>
                @endif
            </a>

            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Total Dokumen PIB &amp; PEB</div>
                <div class="text-[26px] font-semibold tabular-nums text-black dark:text-white tracking-tight mt-1">
                    {{ number_format((int) ($cs['total_all'] ?? $totalDoc)) }}
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11.5px] tabular-nums">
                    <span class="text-emerald-700 dark:text-emerald-400 font-medium">{{ (int) ($cs['total_selesai'] ?? 0) }} Selesai</span>
                    <span class="text-black/30 dark:text-white/30">·</span>
                    <span class="text-sky-700 dark:text-sky-400 font-medium">{{ (int) ($cs['total_berjalan'] ?? 0) }} Berjalan</span>
                </div>
                <div class="text-[11px] text-black/50 dark:text-white/50 mt-1 truncate tabular-nums">
                    SPPB: {{ (int) ($cs['sppb'] ?? $totalSppb) }} · NPE: {{ (int) ($cs['npe'] ?? $totalNpe) }} · Billing aktif: <strong class="{{ (int) $totalBillingAktif > 0 ? 'text-amber-600 dark:text-amber-400' : '' }}">{{ (int) $totalBillingAktif }}</strong>
                </div>
            </div>
            @endif

            <a href="{{ route('core.document.index') }}" class="group p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block {{ !$canDocViewDash ? 'sm:col-span-2 lg:col-span-4' : '' }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12px] font-medium text-black/55 dark:text-white/55">Proyek Pengapalan</span>
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-black/25 dark:text-white/25 group-hover:text-[#0284c7] transition-colors"></i>
                </div>
                <div class="text-[26px] font-semibold tabular-nums text-black dark:text-white tracking-tight mt-1">
                    {{ number_format((int) ($totalShipments ?? 0)) }}
                </div>
                <div class="mt-2 text-[11.5px] text-black/55 dark:text-white/55 truncate tabular-nums">
                    {{ $shipmentsCollecting ?? 0 }} berkas · {{ $shipmentsBilling ?? 0 }} billing · {{ $shipmentsDo ?? 0 }} DO · {{ $shipmentsTraffic ?? 0 }} traffic
                </div>
            </a>
        </div>
    </section>
    @endif

    {{-- 3. TOTAL KAS, TOTAL AR & AP BESERTA FILTERNYA --}}
    @if(!empty($tr['enabled']))
    <section aria-label="Ringkasan kas, piutang, dan hutang beserta filter" class="space-y-2.5">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <h2 class="text-[15px] font-semibold text-black dark:text-white">Posisi Kas, Piutang (AR) &amp; Hutang (AP)</h2>
                <p class="text-[12px] text-black/50 dark:text-white/50">Filter berdasarkan periode, rekening kas/bank, atau klien.</p>
            </div>

            <form action="{{ route('dashboard') }}" method="GET"
                  x-data="{ period: '{{ $finFilters['period'] ?? 'all' }}' }"
                  class="flex flex-wrap items-center gap-2 text-[12px]">
                @if(request()->filled('hrm_period'))
                    <input type="hidden" name="hrm_period" value="{{ request('hrm_period') }}">
                @endif

                <label for="dash_fin_period" class="sr-only">Periode Keuangan</label>
                <select id="dash_fin_period" name="fin_period" x-model="period"
                        class="h-8 px-2.5 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/15 text-black dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="all">Semua Periode</option>
                    <option value="this_month">Bulan Ini</option>
                    <option value="last_30">30 Hari Terakhir</option>
                    <option value="this_year">Tahun Ini</option>
                    <option value="custom">Rentang Tanggal</option>
                </select>

                <template x-if="period === 'custom'">
                    <div class="flex items-center gap-1.5">
                        <input type="date" name="fin_from" value="{{ $finFilters['from'] ?? '' }}" aria-label="Dari tanggal"
                               class="h-8 px-2 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/15 text-black dark:text-white text-[11px] font-mono">
                        <span class="text-black/40 dark:text-white/40">&ndash;</span>
                        <input type="date" name="fin_to" value="{{ $finFilters['to'] ?? '' }}" aria-label="Sampai tanggal"
                               class="h-8 px-2 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/15 text-black dark:text-white text-[11px] font-mono">
                    </div>
                </template>

                <label for="dash_fin_account" class="sr-only">Rekening Kas dan Bank</label>
                <select id="dash_fin_account" name="fin_account_id"
                        class="h-8 px-2.5 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/15 text-black dark:text-white max-w-[180px] focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">Semua Rekening Kas/Bank</option>
                    @foreach($tr['accounts'] ?? collect() as $acc)
                        <option value="{{ $acc->id }}" {{ ($finFilters['account_id'] ?? '') === $acc->id ? 'selected' : '' }}>
                            {{ $acc->name }}
                        </option>
                    @endforeach
                </select>

                <label for="dash_fin_client" class="sr-only">Klien</label>
                <select id="dash_fin_client" name="fin_client_id"
                        class="h-8 px-2.5 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/15 text-black dark:text-white max-w-[180px] focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">Semua Klien</option>
                    @foreach($tr['clients'] ?? collect() as $cli)
                        <option value="{{ $cli->id }}" {{ ($finFilters['client_id'] ?? '') === $cli->id ? 'selected' : '' }}>
                            {{ $cli->name }}
                        </option>
                    @endforeach
                </select>

                <button type="submit" class="btn-apple-filled !h-8 !px-3 !text-[12px]">
                    Terapkan
                </button>
                @if($hasActiveFinFilter)
                    <a href="{{ route('dashboard', request()->only('hrm_period')) }}" class="btn-apple-gray !h-8 !px-3 !text-[12px]">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
                <a href="{{ route('finance.cash-bank.index') }}" class="group p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[12px] font-medium text-black/55 dark:text-white/55">Total Saldo Kas &amp; Bank</span>
                        <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-black/25 dark:text-white/25 group-hover:text-[#0284c7]"></i>
                    </div>
                    <div class="text-[24px] font-semibold tabular-nums tracking-tight mt-1 text-black dark:text-white font-mono">
                        Rp {{ number_format((float) ($tr['cash_balance'] ?? 0), 0, ',', '.') }}
                    </div>
                    <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] tabular-nums">
                        <span class="text-emerald-700 dark:text-emerald-400">Masuk: Rp {{ number_format((float) ($tr['cash_in'] ?? 0), 0, ',', '.') }}</span>
                        <span class="text-rose-700 dark:text-rose-400">Keluar: Rp {{ number_format((float) ($tr['cash_out'] ?? 0), 0, ',', '.') }}</span>
                    </div>
                </a>

                <a href="{{ route('finance.invoices.index') }}" class="group p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[12px] font-medium text-black/55 dark:text-white/55">Total Piutang Klien (AR)</span>
                        <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-black/25 dark:text-white/25 group-hover:text-[#0284c7]"></i>
                    </div>
                    <div class="text-[24px] font-semibold tabular-nums tracking-tight mt-1 font-mono {{ ($tr['ar_total'] ?? 0) > 0 ? 'text-[#0284c7] dark:text-[#38bdf8]' : 'text-black dark:text-white' }}">
                        Rp {{ number_format((float) ($tr['ar_total'] ?? 0), 0, ',', '.') }}
                    </div>
                    <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] tabular-nums text-black/55 dark:text-white/55">
                        <span>{{ (int) ($tr['ar_count'] ?? 0) }} invoice belum lunas</span>
                        @if(($tr['ar_overdue_count'] ?? 0) > 0)
                            <span class="text-rose-600 dark:text-rose-400 font-semibold">
                                {{ (int) $tr['ar_overdue_count'] }} jatuh tempo (Rp {{ number_format((float) $tr['ar_overdue_total'], 0, ',', '.') }})
                            </span>
                        @endif
                    </div>
                </a>

                <a href="{{ route('finance.bills.index') }}" class="group p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors block">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[12px] font-medium text-black/55 dark:text-white/55">Total Hutang Vendor (AP)</span>
                        <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-black/25 dark:text-white/25 group-hover:text-[#0284c7]"></i>
                    </div>
                    <div class="text-[24px] font-semibold tabular-nums tracking-tight mt-1 font-mono {{ ($tr['ap_total'] ?? 0) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-black dark:text-white' }}">
                        Rp {{ number_format((float) ($tr['ap_total'] ?? 0), 0, ',', '.') }}
                    </div>
                    <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] tabular-nums text-black/55 dark:text-white/55">
                        <span>{{ (int) ($tr['ap_count'] ?? 0) }} tagihan berjalan</span>
                        @if(($tr['ap_overdue_count'] ?? 0) > 0)
                            <span class="text-rose-600 dark:text-rose-400 font-semibold">
                                {{ (int) $tr['ap_overdue_count'] }} jatuh tempo (Rp {{ number_format((float) $tr['ap_overdue_total'], 0, ',', '.') }})
                            </span>
                        @endif
                    </div>
                </a>
            </div>
        </div>
    </section>
    @endif

    {{-- 4. DAFTAR OVERDUE LINTAS MODUL (DO · TRAFFIC · AR · AP) --}}
    @if(!empty($ov['enabled']))
    @php
        $ovCounts = $ov['counts'] ?? ['all' => 0, 'do' => 0, 'traffic' => 0, 'ar' => 0, 'ap' => 0];
    @endphp
    <section aria-label="Monitoring item terlambat dan jatuh tempo"
             x-data="{ ovTab: 'all' }"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="px-4 sm:px-5 py-3.5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <i data-lucide="clock-alert" class="w-4 h-4 {{ ($ovCounts['all'] ?? 0) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-black/45 dark:text-white/45' }} shrink-0"></i>
                <div>
                    <h2 class="text-[15px] font-semibold text-black dark:text-white">Daftar Jatuh Tempo &amp; Terlambat (Overdue)</h2>
                    <p class="text-[11.5px] text-black/50 dark:text-white/50">Klik baris untuk langsung membuka modul DO, Traffic, Invoice AR, atau Tagihan Vendor terkait.</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 text-[11.5px] font-medium" role="tablist" aria-label="Filter kategori overdue">
                <button type="button" role="tab" @click="ovTab = 'all'"
                        :class="ovTab === 'all' ? 'bg-black text-white dark:bg-white dark:text-black' : 'bg-black/[0.04] dark:bg-white/[0.06] text-black/70 dark:text-white/70 hover:bg-black/[0.08]'"
                        class="px-2.5 py-1 rounded-lg transition-colors cursor-pointer tabular-nums">
                    Semua ({{ $ovCounts['all'] ?? 0 }})
                </button>
                @if(!empty($ov['can_do']))
                <button type="button" role="tab" @click="ovTab = 'do'"
                        :class="ovTab === 'do' ? 'bg-black text-white dark:bg-white dark:text-black' : 'bg-black/[0.04] dark:bg-white/[0.06] text-black/70 dark:text-white/70 hover:bg-black/[0.08]'"
                        class="px-2.5 py-1 rounded-lg transition-colors cursor-pointer tabular-nums">
                    DO ({{ $ovCounts['do'] ?? 0 }})
                </button>
                @endif
                @if(!empty($ov['can_traffic']))
                <button type="button" role="tab" @click="ovTab = 'traffic'"
                        :class="ovTab === 'traffic' ? 'bg-black text-white dark:bg-white dark:text-black' : 'bg-black/[0.04] dark:bg-white/[0.06] text-black/70 dark:text-white/70 hover:bg-black/[0.08]'"
                        class="px-2.5 py-1 rounded-lg transition-colors cursor-pointer tabular-nums">
                    Traffic ({{ $ovCounts['traffic'] ?? 0 }})
                </button>
                @endif
                @if(!empty($ov['can_finance']))
                <button type="button" role="tab" @click="ovTab = 'ar'"
                        :class="ovTab === 'ar' ? 'bg-black text-white dark:bg-white dark:text-black' : 'bg-black/[0.04] dark:bg-white/[0.06] text-black/70 dark:text-white/70 hover:bg-black/[0.08]'"
                        class="px-2.5 py-1 rounded-lg transition-colors cursor-pointer tabular-nums">
                    AR ({{ $ovCounts['ar'] ?? 0 }})
                </button>
                <button type="button" role="tab" @click="ovTab = 'ap'"
                        :class="ovTab === 'ap' ? 'bg-black text-white dark:bg-white dark:text-black' : 'bg-black/[0.04] dark:bg-white/[0.06] text-black/70 dark:text-white/70 hover:bg-black/[0.08]'"
                        class="px-2.5 py-1 rounded-lg transition-colors cursor-pointer tabular-nums">
                    AP ({{ $ovCounts['ap'] ?? 0 }})
                </button>
                @endif
            </div>
        </div>

        @foreach(['all', 'do', 'traffic', 'ar', 'ap'] as $tabKey)
            @php $tabRows = $ov[$tabKey] ?? collect(); @endphp
            <div x-show="ovTab === '{{ $tabKey }}'" @if($tabKey !== 'all') x-cloak @endif class="divide-y divide-black/[0.05] dark:divide-white/[0.06] max-h-[340px] overflow-y-auto custom-scrollbar">
                @forelse($tabRows as $item)
                    @php
                        $pillCls = match ($item['type'] ?? '') {
                            'DO' => 'bg-amber-500/12 text-amber-700 dark:text-amber-300',
                            'TRAFFIC' => 'bg-purple-500/12 text-purple-700 dark:text-purple-300',
                            'AR' => 'bg-sky-500/12 text-sky-700 dark:text-sky-300',
                            'AP' => 'bg-rose-500/12 text-rose-700 dark:text-rose-300',
                            default => 'bg-black/5 text-black/70',
                        };
                    @endphp
                    <a href="{{ $item['url'] }}"
                       class="px-4 sm:px-5 py-3 flex items-center justify-between gap-3 hover:bg-black/[0.02] dark:hover:bg-white/[0.025] transition-colors group">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="px-2 py-0.5 rounded-md text-[10.5px] font-bold font-mono shrink-0 {{ $pillCls }}">
                                {{ $item['type_label'] }}
                            </span>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-mono font-semibold text-[12.5px] text-black dark:text-white group-hover:text-[#0284c7] transition-colors">
                                        {{ $item['ref'] }}
                                    </span>
                                    <span class="text-[12.5px] text-black/75 dark:text-white/75 truncate max-w-[220px]">
                                        {{ $item['title'] }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-black/50 dark:text-white/50 truncate">
                                    {{ $item['detail'] }}
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 shrink-0">
                            @if(($item['amount'] ?? null) !== null)
                                <span class="font-mono font-semibold text-[12px] text-black dark:text-white tabular-nums hidden sm:inline">
                                    Rp {{ number_format((float) $item['amount'], 0, ',', '.') }}
                                </span>
                            @endif
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-500/12 text-rose-700 dark:text-rose-300 tabular-nums">
                                {{ $item['badge_text'] }}
                            </span>
                            <i data-lucide="chevron-right" class="w-4 h-4 text-black/25 dark:text-white/25 group-hover:text-[#0284c7] transition-colors"></i>
                        </div>
                    </a>
                @empty
                    <div class="px-4 py-8 text-center text-[12.5px] text-black/50 dark:text-white/50">
                        Tidak ada item overdue pada kategori ini.
                    </div>
                @endforelse
            </div>
        @endforeach
    </section>
    @endif

    {{-- 5. PNL PER PROJECT --}}
    @if(!empty($pnl['enabled']))
    <section aria-label="Profit and Loss per Project"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="px-4 sm:px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-[15px] font-semibold text-black dark:text-white">Profit &amp; Loss (PnL) per Project</h2>
                <p class="text-[11.5px] text-black/50 dark:text-white/50">Ringkasan omzet tagihan terhadap biaya langsung per proyek pengapalan.</p>
            </div>
            <div class="flex flex-wrap items-center gap-4 text-[12px] tabular-nums">
                <div>
                    <span class="text-black/50 dark:text-white/50">Omzet:</span>
                    <strong class="font-mono text-black dark:text-white">Rp {{ number_format((float) ($pnl['total_revenue'] ?? 0), 0, ',', '.') }}</strong>
                </div>
                <div>
                    <span class="text-black/50 dark:text-white/50">Biaya:</span>
                    <strong class="font-mono text-black dark:text-white">Rp {{ number_format((float) ($pnl['total_cost'] ?? 0), 0, ',', '.') }}</strong>
                </div>
                <div>
                    <span class="text-black/50 dark:text-white/50">Laba Bersih:</span>
                    <strong class="font-mono {{ ($pnl['total_profit'] ?? 0) >= 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                        Rp {{ number_format((float) ($pnl['total_profit'] ?? 0), 0, ',', '.') }} ({{ number_format((float) ($pnl['avg_margin_pct'] ?? 0), 1) }}%)
                    </strong>
                </div>
                <a href="{{ route('finance.pnl') }}" class="inline-flex items-center gap-1 text-[#0284c7] dark:text-[#0A84FF] font-medium hover:underline">
                    <span>Detail PnL</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                </a>
            </div>
        </div>

        <div class="table-responsive overflow-x-auto">
            <table class="w-full text-left text-[12.5px]">
                <thead class="text-[11px] font-medium text-black/55 dark:text-white/55 bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="py-2.5 px-4">Project</th>
                        <th class="py-2.5 px-4">Klien</th>
                        <th class="py-2.5 px-4 hidden md:table-cell">Layanan</th>
                        <th class="py-2.5 px-4 text-right">Omzet (IDR)</th>
                        <th class="py-2.5 px-4 text-right">Biaya (IDR)</th>
                        <th class="py-2.5 px-4 text-right">PnL / Laba (IDR)</th>
                        <th class="py-2.5 px-4 text-right">Margin</th>
                        <th class="py-2.5 px-4 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($pnl['rows'] ?? collect() as $pRow)
                        @php
                            $pnlHealthBadge = match ($pRow['health'] ?? '') {
                                'LOSS' => ['Rugi', 'bg-rose-500/12 text-rose-700 dark:text-rose-300'],
                                'LOW_MARGIN' => ['Margin Tipis', 'bg-amber-500/12 text-amber-700 dark:text-amber-300'],
                                'PENDING_BILLING' => ['Belum Ditagih', 'bg-black/[0.05] dark:bg-white/[0.08] text-black/60 dark:text-white/60'],
                                default => ['Untung', 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300'],
                            };
                        @endphp
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-2.5 px-4 font-mono">
                                <a href="{{ $pRow['url'] }}" class="font-semibold text-[#0284c7] dark:text-[#0A84FF] hover:underline">
                                    {{ $pRow['project_no'] }}
                                </a>
                            </td>
                            <td class="py-2.5 px-4">
                                <div class="font-medium text-black dark:text-white truncate max-w-[180px]">{{ $pRow['client_name'] }}</div>
                            </td>
                            <td class="py-2.5 px-4 hidden md:table-cell font-mono text-[11.5px] text-black/60 dark:text-white/60">
                                {{ $pRow['service_label'] }}
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono tabular-nums text-black dark:text-white">
                                Rp {{ number_format((float) $pRow['revenue'], 0, ',', '.') }}
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono tabular-nums text-black/70 dark:text-white/70">
                                Rp {{ number_format((float) $pRow['cost'], 0, ',', '.') }}
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono font-semibold tabular-nums {{ $pRow['profit'] >= 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                {{ $pRow['profit'] < 0 ? '-' : '' }}Rp {{ number_format(abs((float) $pRow['profit']), 0, ',', '.') }}
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono tabular-nums text-black/80 dark:text-white/80">
                                {{ number_format((float) $pRow['margin_pct'], 1) }}%
                            </td>
                            <td class="py-2.5 px-4 text-center">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $pnlHealthBadge[1] }}">
                                    {{ $pnlHealthBadge[0] }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-black/50 dark:text-white/50 text-[12.5px]">
                                Belum ada data proyek pada filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif

    {{-- 6. REKAP ABSENSI KEPEGAWAIAN (NAMA, TELAT & IZIN) --}}
    @if(!empty($att['enabled']))
    <section aria-label="Rekap absensi kepegawaian"
             x-data="{ empSearch: '' }"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="px-4 sm:px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-[15px] font-semibold text-black dark:text-white">Absensi Kepegawaian</h2>
                    <span class="text-[11px] px-2 py-0.5 rounded-full bg-black/[0.05] dark:bg-white/[0.08] text-black/65 dark:text-white/65 font-medium tabular-nums">
                        Hari ini: {{ (int) ($att['today_present'] ?? 0) }} hadir · {{ (int) ($att['today_late'] ?? 0) }} telat · {{ (int) ($att['today_leave'] ?? 0) }} izin
                    </span>
                </div>
                <p class="text-[11.5px] text-black/50 dark:text-white/50 mt-0.5">
                    Rekap ketepatan waktu dan izin pegawai ({{ $att['period_label'] ?? 'Bulan Ini' }}).
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-[12px]">
                <input type="text" x-model="empSearch" placeholder="Cari nama pegawai..." aria-label="Cari nama pegawai"
                       class="h-8 px-3 rounded-xl bg-black/[0.03] dark:bg-white/[0.05] border border-black/10 dark:border-white/15 text-black dark:text-white text-[12px] w-44 focus:outline-none focus:ring-2 focus:ring-[#0284c7]">

                <form action="{{ route('dashboard') }}" method="GET" class="inline-flex items-center gap-1.5">
                    @foreach(['fin_period', 'fin_from', 'fin_to', 'fin_client_id', 'fin_account_id'] as $keepKey)
                        @if(request()->filled($keepKey))
                            <input type="hidden" name="{{ $keepKey }}" value="{{ request($keepKey) }}">
                        @endif
                    @endforeach
                    <label for="dash_hrm_period" class="sr-only">Periode Absensi</label>
                    <select id="dash_hrm_period" name="hrm_period" onchange="this.form.submit()"
                            class="h-8 px-2.5 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/15 text-black dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                        <option value="this_month" {{ ($att['period'] ?? 'this_month') === 'this_month' ? 'selected' : '' }}>Bulan Ini</option>
                        <option value="last_30" {{ ($att['period'] ?? '') === 'last_30' ? 'selected' : '' }}>30 Hari Terakhir</option>
                        <option value="this_year" {{ ($att['period'] ?? '') === 'this_year' ? 'selected' : '' }}>Tahun Ini</option>
                        <option value="all" {{ ($att['period'] ?? '') === 'all' ? 'selected' : '' }}>Semua Waktu</option>
                    </select>
                </form>

                <a href="{{ route('hrm.index', ['tab' => 'attendance']) }}" class="inline-flex items-center gap-1 text-[#0284c7] dark:text-[#0A84FF] font-medium hover:underline ml-1">
                    <span>Kelola HRM</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                </a>
            </div>
        </div>

        <div class="table-responsive overflow-x-auto max-h-[340px] overflow-y-auto custom-scrollbar">
            <table class="w-full text-left text-[12.5px]">
                <thead class="text-[11px] font-medium text-black/55 dark:text-white/55 bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/[0.06] dark:border-white/[0.08] sticky top-0 z-10">
                    <tr>
                        <th class="py-2.5 px-4">Nama Pegawai</th>
                        <th class="py-2.5 px-4 hidden sm:table-cell">Jabatan / Tim</th>
                        <th class="py-2.5 px-4 text-right">Hadir</th>
                        <th class="py-2.5 px-4 text-right">Telat</th>
                        <th class="py-2.5 px-4 text-right">Izin / Cuti</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($att['rows'] ?? collect() as $empRow)
                        <tr x-show="!empSearch || @js(strtolower($empRow['name'])).includes(empSearch.toLowerCase())"
                            class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-2.5 px-4">
                                <a href="{{ $empRow['url'] }}" class="font-semibold text-black dark:text-white hover:text-[#0284c7] transition-colors">
                                    {{ $empRow['name'] }}
                                </a>
                                <div class="text-[11px] font-mono text-black/45 dark:text-white/45">{{ $empRow['nik'] }}</div>
                            </td>
                            <td class="py-2.5 px-4 hidden sm:table-cell text-black/65 dark:text-white/65">
                                {{ $empRow['position'] }}
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono tabular-nums text-black dark:text-white">
                                {{ (int) $empRow['present_count'] }}x
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono tabular-nums">
                                @if((int) $empRow['late_count'] > 0)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-500/12 text-rose-700 dark:text-rose-300">
                                        {{ (int) $empRow['late_count'] }}x ({{ (int) $empRow['late_minutes'] }} mnt)
                                    </span>
                                @else
                                    <span class="text-black/45 dark:text-white/45">0x</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono tabular-nums">
                                @if((int) $empRow['leave_count'] > 0)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-500/12 text-amber-700 dark:text-amber-300">
                                        {{ (int) $empRow['leave_count'] }}x
                                    </span>
                                @else
                                    <span class="text-black/45 dark:text-white/45">0x</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-black/50 dark:text-white/50 text-[12.5px]">
                                Belum ada data karyawan aktif.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif

    {{-- 7. FOKUS PERAN --}}
    @if(!empty($roleDashboard))
    <section aria-label="Fokus pekerjaan">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-2 mb-2.5">
            <div class="min-w-0">
                <div class="flex flex-wrap items-baseline gap-2">
                    <h2 class="text-[15px] font-semibold text-black dark:text-white truncate">{{ $roleDashboard['title'] }}</h2>
                    @if(!empty($roleDashboard['badge']))
                        <span class="text-[11px] font-mono text-black/45 dark:text-white/45 shrink-0">{{ $roleDashboard['badge'] }}</span>
                    @endif
                </div>
                <p class="text-[12px] text-black/55 dark:text-white/55 mt-0.5 truncate">{{ $roleDashboard['subtitle'] }}</p>
            </div>
            @if($canApprovalDash)
            <a href="{{ route('approvals.index') }}" class="inline-flex items-center gap-1.5 text-[12px] font-medium text-[#0284c7] dark:text-[#0A84FF] hover:underline shrink-0">
                <span>Pusat Persetujuan</span>
                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
            </a>
            @endif
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
                @foreach($roleDashboard['cards'] as $card)
                    @php
                        $cardRaw = $card['value'] ?? 0;
                        $isZeroCard = is_numeric($cardRaw) ? ((float) $cardRaw == 0.0) : (trim((string) $cardRaw) === '0');
                        $toneText = $isZeroCard
                            ? 'text-black dark:text-white'
                            : match ($card['tone'] ?? 'sky') {
                                'rose' => 'text-rose-600 dark:text-rose-400',
                                'amber' => 'text-amber-600 dark:text-amber-400',
                                'emerald' => 'text-emerald-600 dark:text-emerald-400',
                                'indigo' => 'text-indigo-600 dark:text-indigo-400',
                                default => 'text-sky-600 dark:text-sky-400',
                            };
                    @endphp
                    <a href="{{ $card['route'] }}"
                       class="group p-4 sm:p-5 hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors block">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[12px] font-medium text-black/60 dark:text-white/60 truncate">{{ $card['label'] }}</span>
                            <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-black/25 dark:text-white/25 group-hover:text-black/60 dark:group-hover:text-white/60 transition-colors shrink-0"></i>
                        </div>
                        <div class="text-[24px] font-semibold tabular-nums mt-1.5 {{ $toneText }}">{{ $card['value'] }}</div>
                        <div class="text-[11px] text-black/50 dark:text-white/50 mt-0.5 truncate">{{ $card['sub'] }}</div>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    {{-- 8. TUGAS HARI INI --}}
    <section aria-label="Tugas hari ini">
        <div class="flex items-center justify-between gap-3 mb-2.5">
            <div class="flex items-center gap-2">
                <i data-lucide="list-checks" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                <h2 class="text-[15px] font-semibold text-black dark:text-white">To-Do List Kegiatan Hari Ini</h2>
            </div>
            <a href="{{ route('todos.index', ['scope' => 'my_tasks']) }}" class="inline-flex items-center gap-1.5 text-[12px] font-medium text-[#0284c7] dark:text-[#0A84FF] hover:underline shrink-0">
                <span>Buka Papan To-Do</span>
                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
            </a>
        </div>

        @if(isset($todayDailyTodos) && $todayDailyTodos->isNotEmpty())
            <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] divide-y divide-black/[0.06] dark:divide-white/[0.08]">
                @foreach($todayDailyTodos as $dailyTodo)
                    <div class="p-4 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[13px] font-semibold text-black dark:text-white truncate">{{ $dailyTodo->title }}</span>
                            @if($dailyTodo->priority === 'URGENT')
                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-medium bg-rose-500/12 text-rose-700 dark:text-rose-300 shrink-0">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                    Prioritas tinggi
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-medium bg-sky-500/12 text-sky-700 dark:text-sky-300 shrink-0">
                                    <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                                    Terjadwal
                                </span>
                            @endif
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                            @foreach($dailyTodo->checklists->take(5) as $chk)
                                <div class="flex items-start gap-2 text-[12px] text-black/75 dark:text-white/75">
                                    @if($chk->is_completed)
                                        <i data-lucide="check-circle-2" class="w-3.5 h-3.5 mt-0.5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true"></i>
                                    @else
                                        <span class="mt-1.5 w-1.5 h-1.5 mx-1 rounded-full bg-black/30 dark:bg-white/35 shrink-0" aria-hidden="true"></span>
                                    @endif
                                    <span class="{{ $chk->is_completed ? 'line-through opacity-55' : '' }}">{{ $chk->item_text }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] px-4 py-4 flex items-center justify-between flex-wrap gap-2 text-[12px] text-black/60 dark:text-white/60">
                <span>Belum ada tugas aktif hari ini.</span>
                <a href="{{ route('todos.index') }}" class="text-[#0284c7] dark:text-[#0A84FF] font-medium hover:underline">Kelola To-Do &rarr;</a>
            </div>
        @endif
    </section>

    {{-- 9. WORKSPACE UTAMA: PROYEK PENGAPALAN TERKINI & AKTIVITAS CEISA 4.0 --}}
    @if($canShipmentsDash || $canCeisaLogDash)
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        @if($canShipmentsDash)
        <section class="{{ $canCeisaLogDash ? 'lg:col-span-2' : 'lg:col-span-3' }} rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden flex flex-col">
            <div class="px-4 sm:px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-black dark:text-white text-[15px]">Proyek Pengapalan Terkini</h2>
                    <p class="text-[12px] text-black/50 dark:text-white/50 mt-0.5">Berkas pengapalan aktif dan status operasional</p>
                </div>
                @if($canDocViewDash)
                <a href="{{ route('core.document.index') }}" class="inline-flex items-center gap-1.5 text-[12px] font-medium text-[#0284c7] dark:text-[#0A84FF] hover:underline shrink-0">
                    <span>Lihat Semua</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                </a>
                @endif
            </div>

            <div class="table-responsive overflow-x-auto flex-1">
                <table class="w-full text-left text-[13px]">
                    <thead class="text-[12px] font-medium text-black/55 dark:text-white/55 bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="py-3 px-4">Proyek &amp; B/L</th>
                            <th class="py-3 px-4">Klien</th>
                            <th class="py-3 px-4 hidden sm:table-cell">Kapal &amp; Kontainer</th>
                            <th class="py-3 px-4">Tahap</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @forelse($recentShipments as $shp)
                            @php
                                $rawStatus = (string) ($shp->status ?? $shp->status_tahap ?? 'DRAFT');
                                $statusLabel = match ($rawStatus) {
                                    'DOC_COLLECTING' => 'Kumpul Berkas',
                                    'DOC_READY' => 'Berkas Siap',
                                    'HS_DETECTED' => 'HS Terdeteksi',
                                    'DRAFT_REVIEW' => 'Review Draf',
                                    'CEISA_SUBMITTED' => 'Terkirim CEISA',
                                    'BILLING_ISSUED' => 'Billing Terbit',
                                    'DO_PROCESSING' => 'Proses DO',
                                    'DO_RELEASED' => 'DO Terbit',
                                    'DELIVERED_POD' => 'Terkirim (POD)',
                                    'COMPLETED' => 'Selesai',
                                    default => $rawStatus,
                                };
                            @endphp
                            <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                                <td class="py-3 px-4">
                                    <a href="{{ route('core.document.show', $shp->id) }}" class="font-mono font-semibold text-[#0284c7] dark:text-[#0A84FF] hover:underline">
                                        {{ $shp->shipment_number ?? $shp->project_no }}
                                    </a>
                                    <div class="text-[11px] text-black/50 dark:text-white/50 mt-0.5 tabular-nums">
                                        B/L: {{ $shp->bl_number ?? '-' }}
                                    </div>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-medium text-black dark:text-white truncate max-w-[160px]">{{ $shp->client->name ?? '-' }}</div>
                                    <div class="text-[11px] font-mono text-black/50 dark:text-white/50 mt-0.5">
                                        {{ $shp->type === 'EXPORT' ? 'Ekspor · BC 3.0' : 'Impor · BC 2.0' }}
                                    </div>
                                </td>
                                <td class="py-3 px-4 text-black/75 dark:text-white/75 hidden sm:table-cell">
                                    <div class="truncate max-w-[140px]">{{ $shp->vessel_name ?? '-' }}</div>
                                    <div class="text-[11px] font-mono text-black/50 dark:text-white/50 mt-0.5">{{ $shp->nomor_kontainer ?? '1 Kontainer' }}</div>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium whitespace-nowrap
                                        @if(in_array($rawStatus, ['BILLING_ISSUED', 'DO_RELEASED', 'DELIVERED_POD', 'COMPLETED'])) bg-emerald-500/12 text-emerald-700 dark:text-emerald-300
                                        @elseif(in_array($rawStatus, ['DOC_READY', 'HS_DETECTED', 'DRAFT_REVIEW', 'CEISA_SUBMITTED'])) bg-indigo-500/12 text-indigo-700 dark:text-indigo-300
                                        @elseif($rawStatus === 'DO_PROCESSING') bg-amber-500/12 text-amber-700 dark:text-amber-300
                                        @else bg-black/[0.06] dark:bg-white/[0.08] text-black/70 dark:text-white/70 @endif">
                                        <span class="w-1.5 h-1.5 rounded-full bg-current opacity-75"></span>
                                        <span>{{ $statusLabel }}</span>
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right">
                                    <a href="{{ route('core.document.show', $shp->id) }}"
                                       class="inline-flex items-center gap-1 text-[12px] font-medium text-black/70 dark:text-white/75 hover:text-[#0284c7] dark:hover:text-[#0A84FF] transition-colors">
                                        <span>Detail</span>
                                        <i data-lucide="chevron-right" class="w-3.5 h-3.5 shrink-0"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-black/50 dark:text-white/50 text-[13px]">
                                    Belum ada proyek pengapalan aktif.
                                    <a href="{{ route('core.document.index') }}" class="text-[#0284c7] dark:text-[#0A84FF] font-medium hover:underline ml-1">Buat Shipment Order &rarr;</a>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @endif

        @if($canCeisaLogDash)
        <section class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden flex flex-col">
            <div class="px-4 sm:px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-black dark:text-white text-[15px]">Aktivitas CEISA 4.0</h2>
                    <p class="text-[12px] text-black/50 dark:text-white/50 mt-0.5">Riwayat transmisi ke DJBC</p>
                </div>
                <a href="{{ route('config.index') }}" class="text-[12px] font-medium text-[#0284c7] dark:text-[#0A84FF] hover:underline shrink-0">
                    Pengaturan
                </a>
            </div>

            <div class="flex-1 divide-y divide-black/[0.05] dark:divide-white/[0.06] overflow-y-auto max-h-[360px] custom-scrollbar">
                @forelse($recentLogs as $log)
                    <div class="px-4 py-3 text-[12px] hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="font-mono font-semibold text-[11px] shrink-0 {{ $log->method === 'POST' ? 'text-emerald-700 dark:text-emerald-300' : 'text-sky-700 dark:text-sky-300' }}">
                                    {{ $log->method }}
                                </span>
                                <span class="font-mono text-black/80 dark:text-white/80 truncate text-[11px]">{{ $log->endpoint }}</span>
                            </div>
                            <span class="inline-flex items-center gap-1.5 font-medium text-[11px] font-mono tabular-nums shrink-0 {{ $log->status_code === 200 ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $log->status_code === 200 ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                                {{ $log->status_code }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between text-black/50 dark:text-white/50 text-[11px] tabular-nums">
                            <span class="font-mono">{{ $log->duration_ms ?? 0 }} ms</span>
                            <span>{{ $log->created_at ? $log->created_at->diffForHumans() : '-' }}</span>
                        </div>
                    </div>
                @empty
                    <div class="py-12 px-4 text-center text-black/50 dark:text-white/50 text-[12px]">
                        Belum ada riwayat transmisi CEISA 4.0.
                    </div>
                @endforelse
            </div>

            @if($canCeisaTestDash)
            <div class="p-4 bg-black/[0.015] dark:bg-white/[0.02] border-t border-black/[0.06] dark:border-white/[0.08]">
                <form action="{{ route('config.test-auth') }}" method="POST" class="w-full">
                    @csrf
                    <button type="submit" class="btn-apple-gray w-full justify-center">
                        <i data-lucide="zap" class="w-4 h-4 text-black/60 dark:text-white/60 shrink-0"></i>
                        <span>Uji Koneksi DJBC</span>
                    </button>
                </form>
            </div>
            @endif
        </section>
        @endif

    </div>
    @endif

</div>
@endsection
