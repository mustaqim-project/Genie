@extends('layouts.app')

@section('title', 'Tax Compliance & Exchange Rates (PPN & PPh 23)')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{ activeTab: @js(request('tab', 'pelaporan_project')), editTaxRule: null, editExRate: null, showCoretaxExportModal: false }"
     @keydown.escape.window="editTaxRule = null; editExRate = null; showCoretaxExportModal = false">

    <x-module-header
        title="Pajak &amp; Kurs KMK"
        subtitle="Standar PMK No. 71/PMK.03/2022 (PPN 1.1%), Faktur Masukan, PPh 23, dan Kurs Pajak CEISA."
        badge="PMK 71/2022"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Master Data', 'url' => route('finance.index')],
            ['label' => 'Pajak & Kurs KMK'],
        ]"
    >
        <x-slot name="actions">
            <form method="GET" action="{{ route('finance.tax.index') }}" class="flex items-center gap-2 bg-slate-50 dark:bg-[#2C2C2E] px-3 h-9 rounded-xl border border-black/10 dark:border-white/15 text-xs">
                <select name="month" aria-label="Pilih bulan masa pajak" class="bg-transparent border-0 font-medium text-slate-700 dark:text-white focus:ring-0 cursor-pointer text-xs" onchange="this.form.submit()">
                    @for($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }} class="dark:bg-[#2C2C2E]">
                            {{ \Carbon\Carbon::create(2026, $m, 1)->translatedFormat('F') }}
                        </option>
                    @endfor
                </select>
                <span class="text-slate-300 dark:text-white/20">|</span>
                <select name="year" aria-label="Pilih tahun masa pajak" class="bg-transparent border-0 font-medium text-slate-700 dark:text-white focus:ring-0 cursor-pointer text-xs" onchange="this.form.submit()">
                    @for($y = now()->year - 1; $y <= now()->year + 1; $y++)
                        <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }} class="dark:bg-[#2C2C2E]">{{ $y }}</option>
                    @endfor
                </select>
            </form>
            @canany(['tax.export', 'tax.view', 'finance.view', 'accounting.view'])
            <a href="{{ route('finance.tax.export', ['year' => $year, 'month' => $month]) }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="file-spreadsheet" class="w-4 h-4 shrink-0"></i>
                <span>Export CSV</span>
            </a>
            <button type="button" @click="showCoretaxExportModal = true" class="btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">
                <i data-lucide="file-code-2" class="w-4 h-4 shrink-0"></i>
                <span>Export XML Coretax</span>
            </button>
            @endcanany
        </x-slot>
    </x-module-header>

    {{-- Callout Regulasi PMK 71/2022 --}}
    <div class="rounded-xl bg-sky-500/[0.07] dark:bg-sky-950/30 border-l-2 border-[#0284c7] px-4 py-3 flex items-start gap-2.5 text-xs text-sky-900 dark:text-sky-200">
        <i data-lucide="info" class="w-4 h-4 text-[#0284c7] dark:text-[#38bdf8] shrink-0 mt-0.5" aria-hidden="true"></i>
        <div class="space-y-0.5 leading-snug">
            <strong class="font-semibold">Ketentuan PPN &amp; PPh Forwarding (PMK No. 71/PMK.03/2022):</strong>
            <p class="text-sky-800 dark:text-sky-300">
                Jasa Freight Forwarding menggunakan DPP Nilai Lain 10% (efektif <strong>1.1%</strong>, kode faktur <strong>04</strong>). Biaya Talangan Pabean (MPN G3) bersifat <em>pass-through</em> dan bukan objek PPN maupun PPh 23.
            </p>
        </div>
    </div>

    {{-- Unified Seamless Metric Strip --}}
    <section aria-label="Ringkasan Pajak Masa"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <span class="font-semibold text-[11px] text-slate-500 dark:text-slate-400 block mb-1">PPN Keluaran (1.1%)</span>
                <div class="text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ ($totalPpnKeluaran ?? 0) > 0 ? 'text-[#0284c7] dark:text-[#38bdf8]' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalPpnKeluaran, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">DPP Jasa: Rp {{ number_format($totalDppJasa, 0, ',', '.') }}</div>
            </div>

            <div class="p-4 sm:p-5">
                <span class="font-semibold text-[11px] text-slate-500 dark:text-slate-400 block mb-1">PPN Masukan (Kredit)</span>
                <div class="text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ ($totalPpnMasukan ?? 0) > 0 ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalPpnMasukan, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Dari Vendor Pelayaran &amp; TPS (11%)</div>
            </div>

            <div class="p-4 sm:p-5">
                <span class="font-semibold text-[11px] text-slate-500 dark:text-slate-400 block mb-1">
                    {{ $netPpnPayable >= 0 ? 'PPN Kurang Bayar' : 'PPN Lebih Bayar' }}
                </span>
                <div class="text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ abs($netPpnPayable) > 0 ? ($netPpnPayable >= 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400') : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format(abs($netPpnPayable), 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">{{ $netPpnPayable >= 0 ? 'Wajib Setor SPT Masa' : 'Kompensasi Masa Berikut' }}</div>
            </div>

            <div class="p-4 sm:p-5">
                <span class="font-semibold text-[11px] text-slate-500 dark:text-slate-400 block mb-1">Estimasi PPh 23 (2%)</span>
                <div class="text-xl sm:text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">
                    Rp {{ number_format($totalPph23Withheld, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Potongan Klien &bull; Bukti Potong Unifikasi</div>
            </div>
        </div>
    </section>

    <!-- Kalender Kepatuhan Pajak (Unified Strip) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="px-5 py-3.5 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center gap-2 text-xs font-bold text-slate-900 dark:text-white">
            <i data-lucide="calendar" class="w-4 h-4 text-slate-500 dark:text-slate-400"></i>
            <span>Jadwal Batas Akhir Pelaporan Pajak Masa</span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            @foreach($taxCalendar as $cal)
                <div class="p-4 sm:p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <span class="text-xs font-bold text-slate-800 dark:text-white">{{ $cal['title'] }}</span>
                            @if($cal['status'] === 'OVERDUE')
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 dark:bg-rose-950/50 text-rose-800 dark:text-rose-300">Lewat Waktu</span>
                            @elseif($cal['status'] === 'URGENT')
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300">H-{{ $cal['days_left'] }} Hari</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300">Tepat Waktu</span>
                            @endif
                        </div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400">Masa: <strong>{{ $cal['period'] }}</strong> &bull; Jatuh Tempo: <strong class="text-slate-700 dark:text-slate-200 tabular-nums">{{ $cal['due_date'] }}</strong></div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">{{ $cal['description'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="inline-flex flex-wrap p-1 rounded-xl bg-black/[0.05] dark:bg-white/[0.08] text-xs font-semibold gap-1">
        <button type="button" @click="activeTab = 'pelaporan_project'"
                :class="activeTab === 'pelaporan_project' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-0 py-2 px-4 rounded-lg transition-colors font-bold cursor-pointer">
            Pelaporan Faktur Pajak &amp; Coretax ({{ ($projectTaxInvoices ?? collect())->count() }})
        </button>
        <button type="button" @click="activeTab = 'ppn_keluaran'"
                :class="activeTab === 'ppn_keluaran' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-0 py-2 px-4 rounded-lg transition-colors font-bold cursor-pointer">
            Faktur Keluaran (PPN 1.1%) ({{ $invoices->count() }})
        </button>
        <button type="button" @click="activeTab = 'ppn_masukan'"
                :class="activeTab === 'ppn_masukan' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-0 py-2 px-4 rounded-lg transition-colors font-bold cursor-pointer">
            Faktur Masukan (Vendor AP) ({{ $vendorBills->count() }})
        </button>
        <button type="button" @click="activeTab = 'tax_rules'"
                :class="activeTab === 'tax_rules' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-0 py-2 px-4 rounded-lg transition-colors font-bold cursor-pointer">
            Master Tarif Pajak ({{ ($taxRules ?? collect())->count() }})
        </button>
        <button type="button" @click="activeTab = 'exchange_rates'"
                :class="activeTab === 'exchange_rates' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-0 py-2 px-4 rounded-lg transition-colors font-bold cursor-pointer">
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
    <div x-show="activeTab === 'ppn_keluaran'" class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
            <div>
                <h3 class="text-xs font-bold text-slate-900 dark:text-white">Daftar Faktur Pajak Keluaran (Kode 04 - DPP Nilai Lain)</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Pemberitahuan PPN Jasa Pengurusan Transportasi &amp; PPJK atas dasar PMK No. 71/PMK.03/2022</p>
            </div>
            <div class="flex items-center gap-3">
                <span class="text-xs font-mono font-bold text-slate-700 dark:text-slate-300 tabular-nums">Total PPN: Rp {{ number_format($totalPpnKeluaran, 0, ',', '.') }}</span>
                @canany(['tax.export', 'tax.view', 'finance.view', 'accounting.view'])
                <a href="{{ route('finance.tax.export-coretax-xml', ['year' => $year, 'month' => $month, 'source' => 'invoices']) }}"
                   class="btn-apple-tinted !min-h-[30px] !px-3 !text-[11px] shrink-0">
                    <i data-lucide="file-code-2" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Unduh XML Coretax</span>
                </a>
                @endcanany
            </div>
        </div>
        <div class="table-responsive">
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
    <div x-show="activeTab === 'ppn_masukan'" class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden" x-cloak>
        <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
            <div>
                <h3 class="text-xs font-bold text-slate-900 dark:text-white">Daftar Faktur Pajak Masukan (Vendor Pelayaran &amp; Depo Kontainer)</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Kredit Pajak Masukan dari transaksi pengeluaran resmi logistik</p>
            </div>
            <span class="text-xs font-mono font-bold text-indigo-700 dark:text-indigo-400 tabular-nums">Total Kredit: Rp {{ number_format($totalPpnMasukan, 0, ',', '.') }}</span>
        </div>
        <div class="table-responsive">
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
        @canany(['tax.manage', 'finance.manage', 'accounting.manage'])
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 text-xs">
            <h3 class="font-bold text-slate-900 dark:text-white mb-3">Tambah Aturan Tarif Pajak Baru</h3>
            <form action="{{ route('finance.tax.rules.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 items-end">
                @csrf
                <input type="text" name="tax_type" aria-label="Kode pajak" required placeholder="Kode Pajak (PPN_JASA/PPH_23) *" class="input-apple !h-9 !text-xs font-mono">
                <input type="number" step="any" min="0" name="rate_pct" aria-label="Tarif persen" required placeholder="Tarif (%) *" class="input-apple !h-9 !text-xs font-mono">
                <input type="text" name="tax_base_description" aria-label="Dasar pengenaan pajak" required placeholder="Dasar Pengenaan Pajak *" class="input-apple !h-9 !text-xs lg:col-span-2">
                <input type="date" name="effective_from" aria-label="Berlaku sejak" value="{{ now()->toDateString() }}" required class="input-apple !h-9 !text-xs">
                <input type="text" name="regulatory_reference" aria-label="Dasar regulasi" required placeholder="Dasar Regulasi (PMK/UU) *" class="input-apple !h-9 !text-xs">
                <div class="lg:col-span-6 flex justify-end">
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">
                        <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Tambah Aturan Pajak</span>
                    </button>
                </div>
            </form>
        </div>
        @endcanany

        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden text-xs">
            <div class="table-responsive">
                <table class="w-full text-left">
                    <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="py-3 px-4">Jenis Pajak</th>
                            <th class="py-3 px-4 text-right">Tarif (%)</th>
                            <th class="py-3 px-4">Deskripsi DPP &amp; Regulasi</th>
                            <th class="py-3 px-4">Berlaku</th>
                            <th class="py-3 px-4 text-center">Status</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @forelse($taxRules ?? [] as $tr)
                        <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02]">
                            <td class="py-3 px-4 font-mono font-bold text-slate-900 dark:text-white">{{ $tr->tax_type }}</td>
                            <td class="py-3 px-4 text-right font-mono font-bold tabular-nums text-[#0284c7] dark:text-[#38bdf8]">{{ number_format((float)$tr->rate_pct, 2) }}%</td>
                            <td class="py-3 px-4">
                                <div class="font-medium text-slate-800 dark:text-slate-200">{{ $tr->tax_base_description }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $tr->regulatory_reference }}</div>
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px] text-slate-600 dark:text-slate-300 tabular-nums">{{ $tr->effective_from?->format('d/m/Y') }} s/d {{ $tr->effective_until?->format('d/m/Y') ?? 'Seterusnya' }}</td>
                            <td class="py-3 px-4 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $tr->is_active ? 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300' : 'bg-slate-200 dark:bg-white/10 text-slate-600 dark:text-slate-400' }}">{{ $tr->is_active ? 'AKTIF' : 'NONAKTIF' }}</span>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                @canany(['tax.manage', 'finance.manage', 'accounting.manage'])
                                <x-action-menu :width="185" :title="'Opsi ' . $tr->tax_type">
                                    <button type="button" @click="editTaxRule = {{ \Illuminate\Support\Js::from(['id'=>$tr->id,'tax_type'=>$tr->tax_type,'rate_pct'=>(float)$tr->rate_pct,'tax_base_description'=>$tr->tax_base_description,'effective_from'=>$tr->effective_from?->format('Y-m-d'),'effective_until'=>$tr->effective_until?->format('Y-m-d') ?? '','regulatory_reference'=>$tr->regulatory_reference]) }}; open = false" class="action-menu-item">
                                        <i data-lucide="edit-3" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                        <span>Edit Tarif</span>
                                    </button>
                                    <form action="{{ route('finance.tax.rules.toggle', $tr->id) }}" method="POST">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="action-menu-item">
                                            <i data-lucide="{{ $tr->is_active ? 'pause-circle' : 'play-circle' }}" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i>
                                            <span>{{ $tr->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                        </button>
                                    </form>
                                    <div class="action-menu-divider"></div>
                                    <form action="{{ route('finance.tax.rules.destroy', $tr->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus aturan pajak {{ $tr->tax_type }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="action-menu-item-danger">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Hapus Aturan</span>
                                        </button>
                                    </form>
                                </x-action-menu>
                                @endcanany
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="py-8 text-center text-slate-500 dark:text-slate-400">Belum ada aturan tarif pajak.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 4: Kurs Pajak KMK (ceisa_exchange_rates CRUD) -->
    <div x-show="activeTab === 'exchange_rates'" x-cloak class="space-y-4">
        @canany(['tax.manage', 'finance.manage', 'accounting.manage'])
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 text-xs">
            <h3 class="font-bold text-slate-900 dark:text-white mb-3">Input / Koreksi Kurs Pajak KMK Manual</h3>
            <form action="{{ route('finance.tax.exchange-rates.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 items-end">
                @csrf
                <input type="text" name="kode_valuta" aria-label="Kode valuta" required placeholder="Valuta (USD/SGD/EUR) *" class="input-apple !h-9 !text-xs font-mono">
                <input type="number" step="any" min="1" name="nilai_kurs" aria-label="Nilai kurs IDR" required placeholder="Nilai Kurs (IDR) *" class="input-apple !h-9 !text-xs font-mono tabular-nums">
                <input type="date" name="tanggal_mulai" aria-label="Tanggal mulai berlaku" value="{{ now()->startOfWeek()->toDateString() }}" required class="input-apple !h-9 !text-xs">
                <input type="date" name="tanggal_selesai" aria-label="Tanggal selesai berlaku" value="{{ now()->endOfWeek()->toDateString() }}" required class="input-apple !h-9 !text-xs">
                <input type="text" name="nomor_kmk" aria-label="Nomor KMK" placeholder="Nomor KMK" class="input-apple !h-9 !text-xs font-mono">
                <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">+ Simpan Kurs</button>
            </form>
        </div>
        @endcanany

        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden text-xs">
            <div class="table-responsive">
                <table class="w-full text-left">
                    <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="py-3 px-4">Valuta</th>
                            <th class="py-3 px-4 text-right">Nilai Kurs (IDR)</th>
                            <th class="py-3 px-4">Periode Berlaku</th>
                            <th class="py-3 px-4">No. KMK / Sumber</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @forelse($exchangeRates ?? [] as $er)
                        <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02]">
                            <td class="py-3 px-4 font-mono font-bold text-slate-900 dark:text-white">{{ $er->kode_valuta }}</td>
                            <td class="py-3 px-4 text-right font-mono font-bold tabular-nums text-slate-900 dark:text-white">Rp {{ number_format((float)$er->nilai_kurs, 2, ',', '.') }}</td>
                            <td class="py-3 px-4 font-mono text-[11px] text-slate-600 dark:text-slate-300 tabular-nums">{{ $er->tanggal_mulai?->format('d/m/Y') }} s/d {{ $er->tanggal_selesai?->format('d/m/Y') }}</td>
                            <td class="py-3 px-4 text-[11px] text-slate-600 dark:text-slate-300">{{ $er->nomor_kmk ?: '-' }} ({{ $er->sumber ?? 'CEISA' }})</td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                @canany(['tax.manage', 'finance.manage', 'accounting.manage'])
                                <x-action-menu :width="180" :title="'Opsi Kurs ' . $er->kode_valuta">
                                    <button type="button" @click="editExRate = {{ \Illuminate\Support\Js::from(['id'=>$er->id,'kode_valuta'=>$er->kode_valuta,'nilai_kurs'=>(float)$er->nilai_kurs,'tanggal_mulai'=>$er->tanggal_mulai?->format('Y-m-d'),'tanggal_selesai'=>$er->tanggal_selesai?->format('Y-m-d'),'nomor_kmk'=>$er->nomor_kmk ?? '']) }}; open = false" class="action-menu-item">
                                        <i data-lucide="edit-3" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                        <span>Edit Kurs</span>
                                    </button>
                                    <div class="action-menu-divider"></div>
                                    <form action="{{ route('finance.tax.exchange-rates.destroy', $er->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus kurs {{ $er->kode_valuta }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="action-menu-item-danger">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Hapus Kurs</span>
                                        </button>
                                    </form>
                                </x-action-menu>
                                @endcanany
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-8 text-center text-slate-500 dark:text-slate-400">Belum ada data kurs pajak KMK tersimpan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <template x-if="editTaxRule">
        <div class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="edit-tax-rule-title">
            <div class="fixed inset-0 bg-black/60 dark:bg-black/80" @click="editTaxRule = null"></div>
            <div class="relative z-10 w-full sm:max-w-2xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-3 text-xs shadow-2xl">
                <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/10">
                    <h3 id="edit-tax-rule-title" class="text-sm font-semibold text-black dark:text-white">Edit Aturan Tarif Pajak</h3>
                    <button type="button" @click="editTaxRule = null" aria-label="Tutup modal edit aturan pajak" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <form :action="'/finance/tax/rules/' + editTaxRule.id" method="POST" class="space-y-3">@csrf @method('PUT')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <label for="etr_type" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Pajak</label>
                            <input id="etr_type" type="text" name="tax_type" x-model="editTaxRule.tax_type" required class="input-apple !h-9 !text-xs font-mono w-full">
                        </div>
                        <div>
                            <label for="etr_rate" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tarif (%)</label>
                            <input id="etr_rate" type="number" step="any" name="rate_pct" x-model="editTaxRule.rate_pct" required class="input-apple !h-9 !text-xs font-mono w-full tabular-nums">
                        </div>
                    </div>
                    <div>
                        <label for="etr_desc" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Deskripsi DPP</label>
                        <input id="etr_desc" type="text" name="tax_base_description" x-model="editTaxRule.tax_base_description" required class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <label for="etr_from" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berlaku Dari</label>
                            <input id="etr_from" type="date" name="effective_from" x-model="editTaxRule.effective_from" required class="input-apple !h-9 !text-xs w-full">
                        </div>
                        <div>
                            <label for="etr_until" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berlaku Sampai</label>
                            <input id="etr_until" type="date" name="effective_until" x-model="editTaxRule.effective_until" class="input-apple !h-9 !text-xs w-full">
                        </div>
                    </div>
                    <div>
                        <label for="etr_reg" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Regulasi</label>
                        <input id="etr_reg" type="text" name="regulatory_reference" x-model="editTaxRule.regulatory_reference" required class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div class="flex justify-end gap-2 pt-2"><button type="button" @click="editTaxRule = null" class="btn-apple-gray">Batal</button><button type="submit" class="btn-apple-filled">Simpan</button></div>
                </form>
            </div>
        </div>
    </template>

    <template x-if="editExRate">
        <div class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="edit-ex-rate-title">
            <div class="fixed inset-0 bg-black/60 dark:bg-black/80" @click="editExRate = null"></div>
            <div class="relative z-10 w-full sm:max-w-2xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-3 text-xs shadow-2xl">
                <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/10">
                    <h3 id="edit-ex-rate-title" class="text-sm font-semibold text-black dark:text-white">Edit Kurs Pajak KMK</h3>
                    <button type="button" @click="editExRate = null" aria-label="Tutup modal edit kurs" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <form :action="'/finance/tax/exchange-rates/' + editExRate.id" method="POST" class="space-y-3">@csrf @method('PUT')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <label for="eer_val" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Valuta</label>
                            <input id="eer_val" type="text" name="kode_valuta" x-model="editExRate.kode_valuta" required class="input-apple !h-9 !text-xs font-mono w-full">
                        </div>
                        <div>
                            <label for="eer_kurs" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nilai Kurs (IDR)</label>
                            <input id="eer_kurs" type="number" step="any" name="nilai_kurs" x-model="editExRate.nilai_kurs" required class="input-apple !h-9 !text-xs font-mono w-full tabular-nums">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <label for="eer_start" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Mulai</label>
                            <input id="eer_start" type="date" name="tanggal_mulai" x-model="editExRate.tanggal_mulai" required class="input-apple !h-9 !text-xs w-full">
                        </div>
                        <div>
                            <label for="eer_end" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Selesai</label>
                            <input id="eer_end" type="date" name="tanggal_selesai" x-model="editExRate.tanggal_selesai" required class="input-apple !h-9 !text-xs w-full">
                        </div>
                    </div>
                    <div>
                        <label for="eer_kmk" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor KMK</label>
                        <input id="eer_kmk" type="text" name="nomor_kmk" x-model="editExRate.nomor_kmk" class="input-apple !h-9 !text-xs w-full font-mono">
                    </div>
                    <div class="flex justify-end gap-2 pt-2"><button type="button" @click="editExRate = null" class="btn-apple-gray">Batal</button><button type="submit" class="btn-apple-filled">Simpan</button></div>
                </form>
            </div>
        </div>
    </template>

    <!-- Modal Export XML Coretax DJP (TaxInvoiceBulk) -->
    <div x-show="showCoretaxExportModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="coretax-xml-modal-title"
         class="fixed inset-0 z-[200] flex items-center justify-center p-4">
        <div @click="showCoretaxExportModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full max-w-lg rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/15 p-5 shadow-2xl space-y-4 text-xs">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center shrink-0">
                        <i data-lucide="file-code-2" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <h3 id="coretax-xml-modal-title" class="text-sm font-bold text-slate-900 dark:text-white">Export XML Coretax DJP</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Skema resmi <code class="font-mono">TaxInvoiceBulk</code> siap diunggah ke menu Impor Data Coretax.</p>
                    </div>
                </div>
                <button type="button" @click="showCoretaxExportModal = false" class="p-1 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer" aria-label="Tutup">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form method="GET" action="{{ route('finance.tax.export-coretax-xml') }}" class="space-y-3" @submit="showCoretaxExportModal = false">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="cx_month" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Masa Pajak (Bulan)</label>
                        <select id="cx_month" name="month" class="input-apple !h-9 !text-xs w-full">
                            @for($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }}>
                                    {{ \Carbon\Carbon::create(2026, $m, 1)->translatedFormat('F') }}
                                </option>
                            @endfor
                        </select>
                    </div>
                    <div>
                        <label for="cx_year" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tahun Pajak</label>
                        <select id="cx_year" name="year" class="input-apple !h-9 !text-xs w-full">
                            @for($y = now()->year - 1; $y <= now()->year + 1; $y++)
                                <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                </div>

                <div>
                    <label for="cx_source" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Sumber Data Faktur Keluaran</label>
                    <select id="cx_source" name="source" class="input-apple !h-9 !text-xs w-full">
                        <option value="invoices">Invoice Klien Terbit (Jasa Kena PPN, Exclude Draft/Void/Talangan)</option>
                        <option value="project_faktur">Daftar Pelaporan Faktur Pajak Project (Arah KELUARAN)</option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="cx_trx" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Transaksi</label>
                        <select id="cx_trx" name="trx_code" class="input-apple !h-9 !text-xs w-full font-mono">
                            <option value="04" selected>04 - DPP Nilai Lain (PMK 71/2022)</option>
                            <option value="05">05 - Besaran Tertentu (PMK 11/2025)</option>
                            <option value="01">01 - Penyerahan Normal</option>
                        </select>
                    </div>
                    <div>
                        <label for="cx_rate" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tarif Referensi Coretax</label>
                        <select id="cx_rate" name="vat_rate" class="input-apple !h-9 !text-xs w-full font-mono">
                            <option value="12" selected>12% (PMK 11/2025 - Efektif 1.1%)</option>
                            <option value="11">11% (Legacy / Non-PMK 131)</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="cx_scode" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Jasa Coretax</label>
                        <input id="cx_scode" type="text" name="service_code" value="000000" class="input-apple !h-9 !text-xs w-full font-mono">
                    </div>
                    <div>
                        <label for="cx_unit" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Satuan (Unit)</label>
                        <input id="cx_unit" type="text" name="unit_code" value="UM.0033" class="input-apple !h-9 !text-xs w-full font-mono">
                    </div>
                </div>

                <div class="rounded-xl bg-slate-50 dark:bg-white/[0.04] border border-black/[0.06] dark:border-white/[0.08] p-3 text-[11px] text-slate-600 dark:text-slate-300 space-y-1">
                    <div class="font-semibold text-slate-800 dark:text-white">Catatan Otomatisasi XML:</div>
                    <ul class="list-disc pl-4 space-y-0.5">
                        <li>NPWP 15 digit dinormalisasi otomatis menjadi 16 digit + IDTKU 22 digit.</li>
                        <li>Nilai <code class="font-mono">OtherTaxBase</code> disesuaikan otomatis agar <code class="font-mono">OtherTaxBase × VATRate = PPN 1.1%</code> lolos validasi Coretax.</li>
                    </ul>
                </div>

                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" @click="showCoretaxExportModal = false" class="btn-apple-gray cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled cursor-pointer">
                        <i data-lucide="download" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Unduh File XML Coretax</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
