@extends('layouts.app')

@section('title', 'Perpajakan Forwarding & PPJK - PPN 1.1% & PPh 23')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="{ activeTab: @js(request('tab', 'pelaporan_project')), editTaxRule: null, editExRate: null }">

    <x-module-header
        title="Kepatuhan Pajak & Rekapitulasi PPN / PPh 23"
        subtitle="Standar PMK No. 71/PMK.03/2022 (DPP Nilai Lain PPN Efektif 1.1%), Rekap Faktur Masukan, dan Estimasi PPh 23"
        badge="PMK 71/2022"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Finance', 'url' => route('finance.index')],
            ['label' => 'Perpajakan Forwarding & PPJK'],
        ]"
    >
        <x-slot name="actions">
            <form method="GET" action="{{ route('finance.tax.index') }}" class="flex items-center gap-2 bg-slate-50 dark:bg-[#2C2C2E] px-3 h-9 rounded-xl border border-slate-200 dark:border-white/10 shadow-xs text-xs">
                <select name="month" class="bg-transparent border-0 font-medium text-slate-700 dark:text-white focus:ring-0 cursor-pointer text-xs" onchange="this.form.submit()">
                    @for($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }} class="dark:bg-[#2C2C2E]">
                            {{ \Carbon\Carbon::create(2026, $m, 1)->translatedFormat('F') }}
                        </option>
                    @endfor
                </select>
                <span class="text-slate-300 dark:text-white/20">|</span>
                <select name="year" class="bg-transparent border-0 font-medium text-slate-700 dark:text-white focus:ring-0 cursor-pointer text-xs" onchange="this.form.submit()">
                    @for($y = now()->year - 1; $y <= now()->year + 1; $y++)
                        <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }} class="dark:bg-[#2C2C2E]">{{ $y }}</option>
                    @endfor
                </select>
            </form>
            <a href="{{ route('finance.tax.export', ['year' => $year, 'month' => $month]) }}" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="download" class="w-4 h-4 shrink-0"></i>
                <span>Export e-Faktur (CSV)</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- Alert Edukasi Regulasi PMK 71/2022 -->
    <div class="mb-6 p-4 rounded-2xl bg-sky-50 dark:bg-sky-950/40 border border-sky-100 dark:border-sky-800/60 flex items-start gap-3 text-xs text-sky-900 dark:text-sky-300">
        <i data-lucide="info" class="w-5 h-5 text-[#0284c7] flex-shrink-0 mt-0.5"></i>
        <div class="space-y-1">
            <span class="font-bold">Ketentuan Perpajakan Forwarding & PPJK Sesuai Regulasi Indonesia:</span>
            <p class="text-sky-800 dark:text-sky-400 leading-relaxed">
                1) <strong>PPN Jasa Pengurusan Transportasi (Freight Forwarding)</strong> dikenakan PPN dengan <em>DPP Nilai Lain</em> sebesar 10% dari jumlah tagihan jasa atau efektif <strong>1.1%</strong> (PMK No. 71/PMK.03/2022).<br>
                2) <strong>Biaya Talangan Pabean (Bea Masuk & Pajak Impor MPN G3)</strong> merupakan <em>reimbursable pass-through outlay</em> dan <strong>bukan objek PPN</strong> serta tidak dipungut PPh 23.<br>
                3) Faktur Pajak Keluaran Forwarding menggunakan kode transaksi faktur <strong>04</strong> (DPP Nilai Lain).
            </p>
        </div>
    </div>

    <!-- Apple HIG Bento Grid KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <!-- PPN Keluaran 1.1% -->
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-xs relative overflow-hidden group hover:border-slate-300 dark:hover:border-white/20 transition-colors">
            <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400 font-medium mb-2">
                <span class="tracking-normal font-bold text-[11px] text-sky-700 dark:text-sky-400">PPN Keluaran (1.1%)</span>
                <span class="p-1.5 rounded-lg bg-sky-50 dark:bg-sky-950/50 text-[#0284c7]">
                    <i data-lucide="arrow-up-right" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="text-2xl font-bold font-mono tabular-nums text-slate-900 dark:text-white tracking-tight">
                Rp {{ number_format($totalPpnKeluaran, 0, ',', '.') }}
            </div>
            <div class="mt-2 text-[11px] text-slate-500 dark:text-slate-400 flex items-center justify-between">
                <span>DPP Jasa: Rp {{ number_format($totalDppJasa, 0, ',', '.') }}</span>
                <span class="font-bold text-[#0284c7]">PMK 71/2022</span>
            </div>
        </div>

        <!-- PPN Masukan 11% -->
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-xs relative overflow-hidden group hover:border-slate-300 dark:hover:border-white/20 transition-colors">
            <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400 font-medium mb-2">
                <span class="tracking-normal font-bold text-[11px] text-indigo-700 dark:text-indigo-400">PPN Masukan (Kredit)</span>
                <span class="p-1.5 rounded-lg bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-400">
                    <i data-lucide="arrow-down-left" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="text-2xl font-bold font-mono tabular-nums text-slate-900 dark:text-white tracking-tight">
                Rp {{ number_format($totalPpnMasukan, 0, ',', '.') }}
            </div>
            <div class="mt-2 text-[11px] text-slate-500 dark:text-slate-400 flex items-center justify-between">
                <span>Dari Vendor Pelayaran & TPS</span>
                <span class="font-bold text-indigo-600 dark:text-indigo-400">11% Normal</span>
            </div>
        </div>

        <!-- Net PPN Kurang/Lebih Bayar -->
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-xs relative overflow-hidden group hover:border-slate-300 dark:hover:border-white/20 transition-colors">
            <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400 font-medium mb-2">
                <span class="tracking-normal font-bold text-[11px] {{ $netPpnPayable >= 0 ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400' }}">
                    {{ $netPpnPayable >= 0 ? 'PPN Kurang Bayar' : 'PPN Lebih Bayar' }}
                </span>
                <span class="p-1.5 rounded-lg {{ $netPpnPayable >= 0 ? 'bg-amber-50 dark:bg-amber-950/50 text-amber-600' : 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600' }}">
                    <i data-lucide="scale" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="text-2xl font-bold font-mono tabular-nums {{ $netPpnPayable >= 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400' }} tracking-tight">
                Rp {{ number_format(abs($netPpnPayable), 0, ',', '.') }}
            </div>
            <div class="mt-2 text-[11px] text-slate-500 dark:text-slate-400 flex items-center justify-between">
                <span>Setoran Masa SPT PPN</span>
                <span class="font-bold {{ $netPpnPayable >= 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                    {{ $netPpnPayable >= 0 ? 'Wajib Setor' : 'Kompensasi' }}
                </span>
            </div>
        </div>

        <!-- Estimasi PPh 23 (2%) -->
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-xs relative overflow-hidden group hover:border-slate-300 dark:hover:border-white/20 transition-colors">
            <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400 font-medium mb-2">
                <span class="tracking-normal font-bold text-[11px] text-purple-700 dark:text-purple-400">Estimasi PPh 23 (2%)</span>
                <span class="p-1.5 rounded-lg bg-purple-50 dark:bg-purple-950/50 text-purple-600 dark:text-purple-400">
                    <i data-lucide="receipt" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="text-2xl font-bold font-mono tabular-nums text-slate-900 dark:text-white tracking-tight">
                Rp {{ number_format($totalPph23Withheld, 0, ',', '.') }}
            </div>
            <div class="mt-2 text-[11px] text-slate-500 dark:text-slate-400 flex items-center justify-between">
                <span>Potongan dari Klien</span>
                <span class="font-bold text-purple-600 dark:text-purple-400">Bukti Potong Unifikasi</span>
            </div>
        </div>
    </div>

    <!-- Kalender Kepatuhan Pajak (Tax Due Date Schedule) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-xs p-5 mb-6">
        <h3 class="text-xs font-bold text-slate-900 dark:text-white tracking-normal mb-4 flex items-center gap-2">
            <i data-lucide="calendar" class="w-4 h-4 text-slate-600 dark:text-slate-400"></i>
            <span>Jadwal Batas Akhir & Kepatuhan Pelaporan Pajak Masa (Tax Calendar)</span>
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            @foreach($taxCalendar as $cal)
                <div class="p-4 rounded-xl border border-slate-100 dark:border-white/5 bg-slate-50/50 dark:bg-[#2C2C2E]/50 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs font-bold text-slate-800 dark:text-white">{{ $cal['title'] }}</span>
                            @if($cal['status'] === 'OVERDUE')
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-rose-100 dark:bg-rose-950/50 text-rose-800 dark:text-rose-300 border border-rose-200 dark:border-rose-800">Lewat Waktu</span>
                            @elseif($cal['status'] === 'URGENT')
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800">H-{{ $cal['days_left'] }} Hari</span>
                            @else
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">Tepat Waktu</span>
                            @endif
                        </div>
                        <div class="text-xs text-slate-500 dark:text-slate-400 mb-1">Masa Pajak: <strong>{{ $cal['period'] }}</strong></div>
                        <div class="text-xs text-slate-700 dark:text-slate-300 font-semibold mb-2">Jatuh Tempo: {{ $cal['due_date'] }}</div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed">{{ $cal['description'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Navigation Tabs (Segmented Control Anti-Slop) -->
    <div class="inline-flex flex-wrap p-1 rounded-xl bg-slate-200/70 dark:bg-white/10 mb-6 text-xs font-semibold gap-1">
        <button type="button" @click="activeTab = 'pelaporan_project'"
                :class="activeTab === 'pelaporan_project' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="py-2 px-4 rounded-lg transition-colors font-bold">
            Pelaporan Faktur Pajak &amp; Coretax ({{ ($projectTaxInvoices ?? collect())->count() }})
        </button>
        <button type="button" @click="activeTab = 'ppn_keluaran'"
                :class="activeTab === 'ppn_keluaran' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="py-2 px-4 rounded-lg transition-colors font-bold">
            Faktur Keluaran (PPN 1.1%) ({{ $invoices->count() }})
        </button>
        <button type="button" @click="activeTab = 'ppn_masukan'"
                :class="activeTab === 'ppn_masukan' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="py-2 px-4 rounded-lg transition-colors font-bold">
            Faktur Masukan (Vendor AP) ({{ $vendorBills->count() }})
        </button>
        <button type="button" @click="activeTab = 'tax_rules'"
                :class="activeTab === 'tax_rules' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="py-2 px-4 rounded-lg transition-colors font-bold">
            Master Tarif Pajak ({{ ($taxRules ?? collect())->count() }})
        </button>
        <button type="button" @click="activeTab = 'exchange_rates'"
                :class="activeTab === 'exchange_rates' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="py-2 px-4 rounded-lg transition-colors font-bold">
            Kurs Pajak KMK ({{ ($exchangeRates ?? collect())->count() }})
        </button>
    </div>

    <!-- TAB 0: Pelaporan Faktur Pajak per Project & Upload e-Faktur Coretax -->
    <div x-show="activeTab === 'pelaporan_project'">
        @include('finance.partials._project_tax_invoices_panel', [
            'projectTaxInvoices' => $projectTaxInvoices ?? collect(),
            'projectTaxSummary' => $projectTaxSummary ?? [],
            'availableShipments' => $availableShipments ?? collect(),
            'availableInvoices' => $availableInvoices ?? collect(),
        ])
    </div>

    <!-- TAB 1: Faktur Pajak Keluaran (Invoices) -->
    <div x-show="activeTab === 'ppn_keluaran'" class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-100 dark:border-white/10 flex items-center justify-between">
            <div>
                <h3 class="text-xs font-bold text-slate-900 dark:text-white">Daftar Faktur Pajak Keluaran (Kode 04 - DPP Nilai Lain)</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Pemberitahuan PPN Jasa Pengurusan Transportasi & PPJK atas dasar PMK No. 71/PMK.03/2022</p>
            </div>
            <span class="text-xs font-mono font-bold text-slate-700 dark:text-slate-300 tabular-nums">Total PPN: Rp {{ number_format($totalPpnKeluaran, 0, ',', '.') }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-semibold border-b border-slate-100 dark:border-white/10">
                    <tr>
                        <th class="py-3 px-4">No. Invoice & Tanggal</th>
                        <th class="py-3 px-4">Nama Importir / Klien</th>
                        <th class="py-3 px-4 text-right">DPP Jasa (IDR)</th>
                        <th class="py-3 px-4 text-right">PPN 1.1% (IDR)</th>
                        <th class="py-3 px-4 text-right">Talangan Non-PPN (IDR)</th>
                        <th class="py-3 px-4 text-right">Total Tagihan (IDR)</th>
                        <th class="py-3 px-4 text-center">Status Bayar</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                    @forelse($invoices as $inv)
                        @php
                            $dpp = (float) ($inv->jasa_ppjk_idr + $inv->biaya_trucking_idr);
                        @endphp
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-4">
                                <a href="{{ route('finance.invoices.show', $inv->id) }}" class="font-bold text-[#0284c7] hover:underline font-mono">
                                    {{ $inv->invoice_no }}
                                </a>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 tabular-nums">
                                    {{ $inv->tanggal ? $inv->tanggal->format('d M Y') : '-' }}
                                </div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-800 dark:text-white">{{ $inv->client?->name ?? 'Klien Umum' }}</div>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 font-mono tabular-nums">NPWP: {{ $inv->client?->npwp ?? '00.000.000.0-000.000' }}</div>
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-semibold text-slate-800 dark:text-slate-200 tabular-nums">
                                Rp {{ number_format($dpp, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-sky-700 dark:text-sky-400 tabular-nums">
                                Rp {{ number_format($inv->ppn_jasa_idr, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono text-slate-500 dark:text-slate-400 tabular-nums">
                                Rp {{ number_format($inv->talangan_pabean_idr, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-slate-900 dark:text-white tabular-nums">
                                Rp {{ number_format($inv->total_tagihan_idr, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-center">
                                @if($inv->status === 'PAID')
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">Lunas</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800">Belum Lunas</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center">
                                <a href="{{ route('finance.invoices.show', $inv->id) }}" class="btn-apple-gray !py-1 !px-2.5 !text-[11px]">
                                    Lihat Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-slate-400 dark:text-slate-500">
                                Tidak ada transaksi invoice terbit pada periode {{ \Carbon\Carbon::create(2026, $month, 1)->translatedFormat('F') }} {{ $year }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 2: Faktur Pajak Masukan (Vendor AP) -->
    <div x-show="activeTab === 'ppn_masukan'" class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-xs overflow-hidden" x-cloak>
        <div class="p-4 border-b border-slate-100 dark:border-white/10 flex items-center justify-between">
            <div>
                <h3 class="text-xs font-bold text-slate-900 dark:text-white">Daftar Faktur Pajak Masukan (Vendor Pelayaran & Depo Kontainer)</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Kredit Pajak Masukan dari transaksi pengeluaran resmi logistik</p>
            </div>
            <span class="text-xs font-mono font-bold text-indigo-700 dark:text-indigo-400 tabular-nums">Total Kredit: Rp {{ number_format($totalPpnMasukan, 0, ',', '.') }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-semibold border-b border-slate-100 dark:border-white/10">
                    <tr>
                        <th class="py-3 px-4">Ref. Tagihan Vendor</th>
                        <th class="py-3 px-4">Tipe Vendor</th>
                        <th class="py-3 px-4">Shipment Terkait</th>
                        <th class="py-3 px-4 text-right">Nilai Tagihan Bruto (IDR)</th>
                        <th class="py-3 px-4 text-right">Estimasi PPN Masukan 11% (IDR)</th>
                        <th class="py-3 px-4 text-center">Status Bayar</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                    @forelse($vendorBills as $bill)
                        @php
                            $isVat = in_array($bill->vendor_type, ['SHIPPING_LINE', 'TPS']);
                            $ppnVal = $isVat ? round((float) $bill->amount * (11 / 111), 2) : 0;
                        @endphp
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-4 font-mono font-bold text-slate-800 dark:text-white">
                                {{ $bill->ref_no }}
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 font-sans tabular-nums">
                                    {{ $bill->created_at ? $bill->created_at->format('d M Y') : '-' }}
                                </div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300">
                                    {{ $bill->vendor_type_label }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-slate-700 dark:text-slate-300">
                                {{ $bill->shipment?->shipment_number ?? '-' }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-semibold text-slate-900 dark:text-white tabular-nums">
                                Rp {{ number_format($bill->amount, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-bold {{ $isVat ? 'text-indigo-700 dark:text-indigo-400' : 'text-slate-400 dark:text-slate-500' }} tabular-nums">
                                @if($isVat)
                                    Rp {{ number_format($ppnVal, 0, ',', '.') }}
                                @else
                                    <span class="text-[11px] italic">Non-Kredit / Flat</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center">
                                @if($bill->status === 'PAID')
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">Lunas</span>
                                @elseif($bill->status === 'APPROVED')
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-sky-100 dark:bg-sky-950/50 text-sky-800 dark:text-sky-300 border border-sky-200 dark:border-sky-800">Disetujui</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800">Pending</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-400 dark:text-slate-500">
                                Tidak ada tagihan vendor pada periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 3: Master Tarif Pajak (tax_rules CRUD) -->
    <div x-show="activeTab === 'tax_rules'" x-cloak class="space-y-4">
        @canany(['finance.manage', 'accounting.manage'])
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-slate-200/80 dark:border-white/10 p-5 text-xs">
            <h3 class="font-bold text-slate-900 dark:text-white mb-3">Tambah Aturan Tarif Pajak Baru</h3>
            <form action="{{ route('finance.tax.rules.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 items-end">
                @csrf
                <input type="text" name="tax_type" required placeholder="Kode Pajak (PPN_JASA/PPH_23) *" class="input-apple !h-9 !text-xs font-mono">
                <input type="number" step="0.0001" min="0" name="rate_pct" required placeholder="Tarif (%) *" class="input-apple !h-9 !text-xs font-mono">
                <input type="text" name="tax_base_description" required placeholder="Dasar Pengenaan Pajak *" class="input-apple !h-9 !text-xs lg:col-span-2">
                <input type="date" name="effective_from" value="{{ now()->toDateString() }}" required class="input-apple !h-9 !text-xs">
                <input type="text" name="regulatory_reference" required placeholder="Dasar Regulasi (PMK/UU) *" class="input-apple !h-9 !text-xs">
                <div class="lg:col-span-6 flex justify-end">
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">
                        <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Tambah Aturan Pajak</span>
                    </button>
                </div>
            </form>
        </div>
        @endcanany

        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-slate-200/80 dark:border-white/10 overflow-hidden text-xs">
            <table class="w-full text-left">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] uppercase text-slate-500">
                    <tr>
                        <th class="py-3 px-4">Jenis Pajak</th>
                        <th class="py-3 px-4 text-right">Tarif (%)</th>
                        <th class="py-3 px-4">Deskripsi DPP & Regulasi</th>
                        <th class="py-3 px-4">Berlaku</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                    @forelse($taxRules ?? [] as $tr)
                    <tr>
                        <td class="py-3 px-4 font-mono font-bold">{{ $tr->tax_type }}</td>
                        <td class="py-3 px-4 text-right font-mono font-bold text-[#0284c7]">{{ number_format((float)$tr->rate_pct, 2) }}%</td>
                        <td class="py-3 px-4">
                            <div class="font-medium">{{ $tr->tax_base_description }}</div>
                            <div class="text-[11px] text-slate-400">{{ $tr->regulatory_reference }}</div>
                        </td>
                        <td class="py-3 px-4 font-mono text-[11px]">{{ $tr->effective_from?->format('d/m/Y') }} s/d {{ $tr->effective_until?->format('d/m/Y') ?? 'Seterusnya' }}</td>
                        <td class="py-3 px-4 text-center">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $tr->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">{{ $tr->is_active ? 'AKTIF' : 'NONAKTIF' }}</span>
                        </td>
                        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                            @canany(['finance.manage', 'accounting.manage'])
                            <button type="button" @click="editTaxRule = {{ \Illuminate\Support\Js::from(['id'=>$tr->id,'tax_type'=>$tr->tax_type,'rate_pct'=>(float)$tr->rate_pct,'tax_base_description'=>$tr->tax_base_description,'effective_from'=>$tr->effective_from?->format('Y-m-d'),'effective_until'=>$tr->effective_until?->format('Y-m-d') ?? '','regulatory_reference'=>$tr->regulatory_reference]) }}" class="btn-apple-gray !py-1 !px-2 !text-[11px]">Edit</button>
                            <form action="{{ route('finance.tax.rules.toggle', $tr->id) }}" method="POST" class="inline-block">@csrf @method('PATCH')<button type="submit" class="btn-apple-gray !py-1 !px-2 !text-[11px]">{{ $tr->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>
                            <form action="{{ route('finance.tax.rules.destroy', $tr->id) }}" method="POST" class="inline-block" onsubmit="return confirmSweetAlert(event, 'Hapus aturan pajak {{ $tr->tax_type }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">@csrf @method('DELETE')<button type="submit" class="btn-apple-gray !py-1 !px-2 !text-[11px] text-rose-600">Hapus</button></form>
                            @endcanany
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="py-8 text-center text-slate-400">Belum ada aturan tarif pajak.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 4: Kurs Pajak KMK (ceisa_exchange_rates CRUD) -->
    <div x-show="activeTab === 'exchange_rates'" x-cloak class="space-y-4">
        @canany(['finance.manage', 'accounting.manage'])
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-slate-200/80 dark:border-white/10 p-5 text-xs">
            <h3 class="font-bold text-slate-900 dark:text-white mb-3">Input / Koreksi Kurs Pajak KMK Manual</h3>
            <form action="{{ route('finance.tax.exchange-rates.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 items-end">
                @csrf
                <input type="text" name="kode_valuta" required placeholder="Valuta (USD/SGD/EUR) *" class="input-apple !h-9 !text-xs font-mono">
                <input type="number" step="0.0001" min="1" name="nilai_kurs" required placeholder="Nilai Kurs (IDR) *" class="input-apple !h-9 !text-xs font-mono">
                <input type="date" name="tanggal_mulai" value="{{ now()->startOfWeek()->toDateString() }}" required class="input-apple !h-9 !text-xs">
                <input type="date" name="tanggal_selesai" value="{{ now()->endOfWeek()->toDateString() }}" required class="input-apple !h-9 !text-xs">
                <input type="text" name="nomor_kmk" placeholder="Nomor KMK" class="input-apple !h-9 !text-xs font-mono">
                <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">+ Simpan Kurs</button>
            </form>
        </div>
        @endcanany

        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-slate-200/80 dark:border-white/10 overflow-hidden text-xs">
            <table class="w-full text-left">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] uppercase text-slate-500">
                    <tr>
                        <th class="py-3 px-4">Valuta</th>
                        <th class="py-3 px-4 text-right">Nilai Kurs (IDR)</th>
                        <th class="py-3 px-4">Periode Berlaku</th>
                        <th class="py-3 px-4">No. KMK / Sumber</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                    @forelse($exchangeRates ?? [] as $er)
                    <tr>
                        <td class="py-3 px-4 font-mono font-bold">{{ $er->kode_valuta }}</td>
                        <td class="py-3 px-4 text-right font-mono font-bold tabular-nums">Rp {{ number_format((float)$er->nilai_kurs, 2, ',', '.') }}</td>
                        <td class="py-3 px-4 font-mono text-[11px]">{{ $er->tanggal_mulai?->format('d/m/Y') }} s/d {{ $er->tanggal_selesai?->format('d/m/Y') }}</td>
                        <td class="py-3 px-4 text-[11px]">{{ $er->nomor_kmk ?: '-' }} ({{ $er->sumber ?? 'CEISA' }})</td>
                        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                            @canany(['finance.manage', 'accounting.manage'])
                            <button type="button" @click="editExRate = {{ \Illuminate\Support\Js::from(['id'=>$er->id,'kode_valuta'=>$er->kode_valuta,'nilai_kurs'=>(float)$er->nilai_kurs,'tanggal_mulai'=>$er->tanggal_mulai?->format('Y-m-d'),'tanggal_selesai'=>$er->tanggal_selesai?->format('Y-m-d'),'nomor_kmk'=>$er->nomor_kmk ?? '']) }}" class="btn-apple-gray !py-1 !px-2 !text-[11px]">Edit</button>
                            <form action="{{ route('finance.tax.exchange-rates.destroy', $er->id) }}" method="POST" class="inline-block" onsubmit="return confirmSweetAlert(event, 'Hapus kurs {{ $er->kode_valuta }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">@csrf @method('DELETE')<button type="submit" class="btn-apple-gray !py-1 !px-2 !text-[11px] text-rose-600">Hapus</button></form>
                            @endcanany
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada data kurs pajak KMK tersimpan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <template x-if="editTaxRule">
        <div class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-black/55 backdrop-blur-sm" @click="editTaxRule = null"></div>
            <div class="relative z-10 w-full sm:max-w-2xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-3 text-xs shadow-2xl">
                <h3 class="text-sm font-semibold text-black dark:text-white">Edit Aturan Tarif Pajak</h3>
                <form :action="'/finance/tax/rules/' + editTaxRule.id" method="POST" class="space-y-3">@csrf @method('PUT')
                    <div class="grid grid-cols-2 gap-2">
                        <input type="text" name="tax_type" x-model="editTaxRule.tax_type" required class="input-apple !h-9 !text-xs font-mono">
                        <input type="number" step="0.0001" name="rate_pct" x-model="editTaxRule.rate_pct" required class="input-apple !h-9 !text-xs font-mono">
                    </div>
                    <input type="text" name="tax_base_description" x-model="editTaxRule.tax_base_description" required class="input-apple !h-9 !text-xs w-full">
                    <div class="grid grid-cols-2 gap-2">
                        <input type="date" name="effective_from" x-model="editTaxRule.effective_from" required class="input-apple !h-9 !text-xs">
                        <input type="date" name="effective_until" x-model="editTaxRule.effective_until" class="input-apple !h-9 !text-xs">
                    </div>
                    <input type="text" name="regulatory_reference" x-model="editTaxRule.regulatory_reference" required class="input-apple !h-9 !text-xs w-full">
                    <div class="flex justify-end gap-2"><button type="button" @click="editTaxRule = null" class="btn-apple-gray">Batal</button><button type="submit" class="btn-apple-filled">Simpan</button></div>
                </form>
            </div>
        </div>
    </template>

    <template x-if="editExRate">
        <div class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-black/55 backdrop-blur-sm" @click="editExRate = null"></div>
            <div class="relative z-10 w-full sm:max-w-2xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-3 text-xs shadow-2xl">
                <h3 class="text-sm font-semibold text-black dark:text-white">Edit Kurs Pajak KMK</h3>
                <form :action="'/finance/tax/exchange-rates/' + editExRate.id" method="POST" class="space-y-3">@csrf @method('PUT')
                    <div class="grid grid-cols-2 gap-2">
                        <input type="text" name="kode_valuta" x-model="editExRate.kode_valuta" required class="input-apple !h-9 !text-xs font-mono">
                        <input type="number" step="0.0001" name="nilai_kurs" x-model="editExRate.nilai_kurs" required class="input-apple !h-9 !text-xs font-mono">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <input type="date" name="tanggal_mulai" x-model="editExRate.tanggal_mulai" required class="input-apple !h-9 !text-xs">
                        <input type="date" name="tanggal_selesai" x-model="editExRate.tanggal_selesai" required class="input-apple !h-9 !text-xs">
                    </div>
                    <input type="text" name="nomor_kmk" x-model="editExRate.nomor_kmk" class="input-apple !h-9 !text-xs w-full font-mono">
                    <div class="flex justify-end gap-2"><button type="button" @click="editExRate = null" class="btn-apple-gray">Batal</button><button type="submit" class="btn-apple-filled">Simpan</button></div>
                </form>
            </div>
        </div>
    </template>

</div>
@endsection
